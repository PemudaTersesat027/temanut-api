<?php

namespace Tests\Feature\Api\V1\Moderation;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_require_access_and_duplicate_reports_conflict(): void
    {
        $user = User::factory()->create();
        $public = Post::factory()->create();
        $private = Post::factory()->create(['visibility' => 'followers']);
        $token = $user->createToken('test')->plainTextToken;
        $payload = ['target_type' => 'post', 'target_id' => $public->public_id, 'reason' => 'spam', 'status' => 'resolved'];
        $this->withToken($token)->postJson('/api/v1/reports', $payload)->assertCreated()
            ->assertJsonMissingPath('data.report.status');
        $this->withToken($token)->postJson('/api/v1/reports', $payload)->assertStatus(409);
        $this->withToken($token)->postJson('/api/v1/reports', array_replace($payload, ['target_id' => $private->public_id]))->assertNotFound();
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseHas('reports', ['reporter_id' => $user->id, 'status' => 'pending']);
    }
}
