<?php

namespace Tests\Feature\Api\V1\Provisioning;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_trusted_cli_can_provision_account_type_but_not_the_ai_type(): void
    {
        $user = User::factory()->create();
        $this->artisan('temanut:account-type', ['username' => $user->username, 'type' => 'official'])->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'account_type' => 'official']);
        $this->artisan('temanut:account-type', ['username' => $user->username, 'type' => 'ai'])->assertFailed();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'account_type' => 'official']);
    }

    public function test_trusted_cli_can_provision_course_and_enroll_a_user(): void
    {
        $user = User::factory()->create();
        $this->artisan('temanut:course', ['code' => 'COURSE1', 'name' => 'Study', '--enroll' => $user->username])->assertSuccessful();
        $this->artisan('temanut:course', ['code' => 'COURSE1', 'name' => 'Study', '--enroll' => $user->username])->assertSuccessful();
        $this->assertDatabaseCount('courses', 1);
        $this->assertDatabaseCount('course_enrollments', 1);
        $this->artisan('temanut:course-item', [
            'code' => 'COURSE1', 'type' => 'material', 'title' => 'Chapter', '--body' => 'Content',
        ])->assertSuccessful();
        $this->assertDatabaseHas('course_materials', ['title' => 'Chapter', 'body' => 'Content']);
    }

    public function test_trusted_cli_can_quarantine_a_post_without_allowing_arbitrary_state(): void
    {
        $post = Post::factory()->create();
        $this->artisan('temanut:moderate-post', ['post_id' => $post->public_id, 'state' => 'quarantined'])->assertSuccessful();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'moderation_state' => 'quarantined']);
        $this->artisan('temanut:moderate-post', ['post_id' => $post->public_id, 'state' => 'invalid'])->assertFailed();
    }
}
