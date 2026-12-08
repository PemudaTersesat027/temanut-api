<?php

namespace Tests\Feature\Api\V1\Learning;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use RefreshDatabase;

    public function test_notes_are_private_and_only_owner_can_modify_them(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $token = $owner->createToken('owner')->plainTextToken;
        $note = $this->withToken($token)->postJson('/api/v1/notes', ['title' => 'Notes', 'body' => 'Material'])
            ->assertCreated()->json('data.note.id');
        $this->withToken($token)->patchJson("/api/v1/notes/$note", ['body' => 'Updated'])
            ->assertOk()->assertJsonPath('data.note.body', 'Updated');
        app('auth')->forgetGuards();
        $this->withToken($other->createToken('other')->plainTextToken)->patchJson("/api/v1/notes/$note", ['title' => 'Hijack'])->assertNotFound();
        $this->withToken($other->createToken('other-2')->plainTextToken)->getJson('/api/v1/notes')
            ->assertOk()->assertJsonCount(0, 'data');
        app('auth')->forgetGuards();
        $this->withToken($token)->deleteJson("/api/v1/notes/$note")->assertOk();
        $this->assertDatabaseCount('notes', 0);
    }

    public function test_agenda_range_and_owner_authorization(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $token = $owner->createToken('owner')->plainTextToken;
        $agenda = $this->withToken($token)->postJson('/api/v1/agenda', [
            'title' => 'Study', 'type' => 'study', 'starts_at' => '2027-01-10T10:00:00Z',
        ])->assertCreated()->json('data.agenda.id');
        $this->withToken($token)->getJson('/api/v1/agenda?from=2027-01-01T00%3A00%3A00Z&to=2027-02-01T00%3A00%3A00Z')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/v1/agenda?from=2027-02-01T00%3A00%3A00Z&to=2027-03-01T00%3A00%3A00Z')
            ->assertOk()->assertJsonCount(0, 'data');
        app('auth')->forgetGuards();
        $this->withToken($other->createToken('other')->plainTextToken)->deleteJson("/api/v1/agenda/$agenda")->assertNotFound();
    }

    public function test_courses_and_course_linked_notes_require_enrollment(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create();
        $token = $user->createToken('user')->plainTextToken;
        $this->withToken($token)->getJson("/api/v1/courses/{$course->public_id}")->assertNotFound();
        $this->withToken($token)->postJson('/api/v1/notes', [
            'title' => 'A', 'body' => 'B', 'course_id' => $course->public_id,
        ])->assertUnprocessable();
        DB::table('course_enrollments')->insert([
            'course_id' => $course->id, 'user_id' => $user->id, 'progress_percent' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withToken($token)->getJson('/api/v1/courses?scope=enrolled')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/v1/courses/{$course->public_id}")->assertOk();
        $this->withToken($token)->postJson('/api/v1/notes', [
            'title' => 'A', 'body' => 'B', 'course_id' => $course->public_id,
        ])->assertCreated()->assertJsonPath('data.note.course_id', $course->public_id);
        DB::table('course_materials')->insert([
            ['public_id' => 'mat_first', 'course_id' => $course->id, 'title' => 'First', 'body' => 'A', 'created_at' => now(), 'updated_at' => now()],
            ['public_id' => 'mat_second', 'course_id' => $course->id, 'title' => 'Second', 'body' => 'B', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $first = $this->withToken($token)->getJson("/api/v1/courses/{$course->public_id}/materials?limit=1")
            ->assertOk()->assertJsonPath('data.0.id', 'mat_first')->assertJsonPath('meta.has_more', true);
        $this->withToken($token)->getJson("/api/v1/courses/{$course->public_id}/materials?limit=1&cursor=".$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.id', 'mat_second')->assertJsonPath('meta.has_more', false);
        DB::table('course_modules')->insert([
            ['public_id' => 'mod_first', 'course_id' => $course->id, 'title' => 'First', 'position' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['public_id' => 'mod_second', 'course_id' => $course->id, 'title' => 'Second', 'position' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $modules = $this->withToken($token)->getJson("/api/v1/courses/{$course->public_id}?limit=1")
            ->assertOk()->assertJsonPath('data.modules.0.id', 'mod_first')->assertJsonPath('meta.has_more', true);
        $this->withToken($token)->getJson("/api/v1/courses/{$course->public_id}?limit=1&cursor=".$modules->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.modules.0.id', 'mod_second')->assertJsonPath('meta.has_more', false);
    }
}
