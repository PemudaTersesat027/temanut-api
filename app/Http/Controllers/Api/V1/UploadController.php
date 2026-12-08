<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Models\User;
use App\Services\ConversationQuery;
use App\Services\GroupQuery;
use App\Services\PostQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);
        $file = $request->file('file');
        if ($file->getSize() > max(1, (int) config('services.uploads.max_kb')) * 1024) {
            abort(413, 'Ukuran file terlalu besar.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $extension = Str::lower($file->getClientOriginalExtension());
        $allowed = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
            'application/pdf' => ['pdf'],
        ];
        if (! isset($allowed[$mime]) || ! in_array($extension, $allowed[$mime], true)) {
            abort(415, 'Jenis file tidak didukung.');
        }
        $disk = (string) config('services.uploads.disk');
        if ($disk === 'public' || config("filesystems.disks.$disk.visibility") === 'public') {
            abort(503);
        }
        $name = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $file->getClientOriginalName()) ?: 'file', 200, '');
        $path = null;
        try {
            $attachment = DB::transaction(function () use ($request, $file, $disk, $name, $mime, &$path): Attachment {
                $owner = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $used = Attachment::query()->where('uploaded_by', $owner->id)->sum('size_bytes');
                if ($used + $file->getSize() > max(1, (int) config('services.uploads.quota_bytes'))) {
                    throw ValidationException::withMessages(['file' => 'Kuota penyimpanan terlampaui.']);
                }
                $path = Storage::disk($disk)->putFile('uploads', $file, 'private');
                if (! is_string($path)) {
                    throw new \RuntimeException('File storage failed.');
                }
                $attachment = new Attachment([
                    'disk' => $disk, 'path' => $path, 'name' => $name,
                    'mime_type' => $mime, 'size_bytes' => $file->getSize(),
                ]);
                $attachment->uploader()->associate($owner);
                $attachment->save();

                return $attachment;
            });
        } catch (\Throwable $exception) {
            if ($path && ! Storage::disk($disk)->delete($path)) {
                Log::warning('Could not clean up a failed upload.');
            }
            throw $exception;
        }
        $attachment->load('uploader');

        return response()->json(['data' => ['attachment' => new AttachmentResource($attachment)], 'meta' => (object) []], 201);
    }

    public function file(Request $request, string $attachmentId, PostQuery $posts, ConversationQuery $conversations, GroupQuery $groups): StreamedResponse
    {
        $attachment = Attachment::query()->where('public_id', $attachmentId)->firstOrFail();
        if ($attachment->post_id) {
            $posts->visibleTo($request->user())->where('posts.id', $attachment->post_id)->firstOrFail();
        } elseif ($attachment->message_id) {
            $message = $attachment->message()->firstOrFail();
            $conversations->visibleTo($request->user())->where('conversations.id', $message->conversation_id)->firstOrFail();
        } elseif ($attachment->group_id) {
            $groups->visibleTo($request->user())->where('groups.id', $attachment->group_id)->firstOrFail();
        } elseif ($attachment->uploaded_by !== $request->user()->id) {
            abort(404);
        }
        $storage = Storage::disk($attachment->disk);
        if (! $storage->exists($attachment->path)) {
            abort(404);
        }

        return $storage->download($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
