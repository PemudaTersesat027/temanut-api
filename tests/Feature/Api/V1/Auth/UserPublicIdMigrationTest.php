<?php

namespace Tests\Feature\Api\V1\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserPublicIdMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_assigns_stable_public_ids_without_altering_existing_users(): void
    {
        $id = DB::table('users')->insertGetId([
            'full_name' => 'Existing User',
            'username' => 'existing',
            'email' => 'existing@example.test',
            'password' => 'hash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_08_023847_backfill_user_public_ids.php');
        $migration->up();
        $publicId = DB::table('users')->where('id', $id)->value('public_id');
        $migration->up();

        $this->assertStringStartsWith('usr_', $publicId);
        $this->assertDatabaseHas('users', [
            'id' => $id,
            'public_id' => $publicId,
            'username' => 'existing',
            'account_type' => 'student',
        ]);
    }
}
