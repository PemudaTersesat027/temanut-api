<?php

namespace Tests\Feature\Api\V1\Uploads;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    private function png(string $name = 'image.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aG5kAAAAASUVORK5CYII=',
        ));
    }

    public function test_upload_checks_file_contents_and_restricts_private_file_access(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $id = $this->withToken($ownerToken)->postJson('/api/v1/uploads', ['file' => $this->png()])
            ->assertCreated()->assertJsonPath('data.attachment.mime_type', 'image/png')->json('data.attachment.id');
        $this->withToken($ownerToken)->get("/api/v1/uploads/$id/file")->assertOk();
        app('auth')->forgetGuards();
        $this->withToken($other->createToken('other')->plainTextToken)->get("/api/v1/uploads/$id/file")->assertNotFound();
        $this->withToken($other->createToken('other-2')->plainTextToken)->postJson('/api/v1/posts', [
            'body' => 'Not mine', 'kind' => 'general', 'category' => 'general', 'visibility' => 'public',
            'attachment_ids' => [$id],
        ])->assertUnprocessable();
    }

    public function test_attached_file_access_follows_post_visibility_and_deletion(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $viewerToken = $viewer->createToken('viewer')->plainTextToken;
        $id = $this->withToken($ownerToken)->postJson('/api/v1/uploads', ['file' => $this->png()])->assertCreated()->json('data.attachment.id');
        $post = $this->withToken($ownerToken)->postJson('/api/v1/posts', [
            'body' => 'Private image', 'kind' => 'general', 'category' => 'general', 'visibility' => 'followers',
            'attachment_ids' => [$id],
        ])->assertCreated()->assertJsonPath('data.post.attachments.0.id', $id)->json('data.post.id');
        app('auth')->forgetGuards();
        $this->withToken($viewerToken)->get("/api/v1/uploads/$id/file")->assertNotFound();
        $viewer->following()->attach($owner);
        $this->withToken($viewerToken)->get("/api/v1/uploads/$id/file")->assertOk();
        app('auth')->forgetGuards();
        $this->withToken($ownerToken)->deleteJson("/api/v1/posts/$post")->assertOk();
        app('auth')->forgetGuards();
        $this->withToken($viewerToken)->get("/api/v1/uploads/$id/file")->assertNotFound();
    }

    public function test_invalid_mime_extension_and_size_are_rejected(): void
    {
        Storage::fake('local');
        config(['services.uploads.max_kb' => 1]);
        $token = User::factory()->create()->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/uploads', [
            'file' => UploadedFile::fake()->createWithContent('fake.png', 'not an image'),
        ])->assertStatus(415);
        $this->withToken($token)->postJson('/api/v1/uploads', ['file' => $this->png('wrong.pdf')])->assertStatus(415);
        $this->withToken($token)->postJson('/api/v1/uploads', [
            'file' => UploadedFile::fake()->create('huge.pdf', 2, 'application/pdf'),
        ])->assertStatus(413);
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_attachment_must_be_owned_and_can_only_be_attached_once(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $token = $owner->createToken('owner')->plainTextToken;
        $id = $this->withToken($token)->postJson('/api/v1/uploads', ['file' => $this->png()])
            ->assertCreated()->json('data.attachment.id');
        $body = [
            'body' => 'Picture', 'kind' => 'general', 'category' => 'general', 'visibility' => 'public',
            'attachment_ids' => [$id],
        ];
        $this->withToken($token)->postJson('/api/v1/posts', $body)->assertCreated();
        $this->withToken($token)->postJson('/api/v1/posts', $body)->assertUnprocessable();
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_user_quota_prevents_upload_without_leaving_a_database_record(): void
    {
        Storage::fake('local');
        config(['services.uploads.quota_bytes' => 1]);
        $token = User::factory()->create()->createToken('owner')->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/uploads', ['file' => $this->png()])->assertUnprocessable();
        $this->assertDatabaseCount('attachments', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
}
