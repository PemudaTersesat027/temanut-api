<?php

namespace Tests\Feature\Api\V1\Uploads;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GroupMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_avatar_requires_owned_upload_and_follows_group_visibility(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $memberToken = $member->createToken('member')->plainTextToken;
        $group = $this->withToken($ownerToken)->postJson('/api/v1/groups', [
            'name' => 'Private', 'category' => 'general', 'privacy' => 'private',
        ])->assertCreated()->json('data.group.id');
        $file = UploadedFile::fake()->createWithContent('avatar.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aG5kAAAAASUVORK5CYII=',
        ));
        $attachment = $this->withToken($ownerToken)->postJson('/api/v1/uploads', ['file' => $file])
            ->assertCreated()->json('data.attachment.id');
        $this->withToken($ownerToken)->patchJson("/api/v1/groups/$group", ['avatar_attachment_id' => $attachment])
            ->assertOk()->assertJsonPath('data.group.avatar_url', route('uploads.file', ['attachmentId' => $attachment]));
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->get("/api/v1/uploads/$attachment/file")->assertNotFound();
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")->assertStatus(202);
        app('auth')->forgetGuards();
        $this->withToken($ownerToken)->putJson("/api/v1/groups/$group/requests/{$member->public_id}")->assertOk();
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->get("/api/v1/uploads/$attachment/file")->assertOk();
        $this->withToken($memberToken)->deleteJson("/api/v1/groups/$group/membership")->assertOk();
        $this->withToken($memberToken)->get("/api/v1/uploads/$attachment/file")->assertNotFound();
    }
}
