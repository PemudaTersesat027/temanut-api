<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('temanut:course {code} {name} {--enroll= : Username to enroll}')]
#[Description('Create or update a backend-managed course and optionally enroll a user')]
class ProvisionCourse extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $code = trim((string) $this->argument('code'));
        $name = trim((string) $this->argument('name'));
        $username = $this->option('enroll');
        if ($code === '' || mb_strlen($code) > 50 || $name === '' || mb_strlen($name) > 200) {
            $this->error('Invalid course code or name.');

            return self::FAILURE;
        }
        $user = $username ? User::query()->where('username', $username)
            ->whereIn('account_type', ['student', 'developer', 'official'])->first() : null;
        if ($username && ! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($code, $name, $user): void {
            $course = Course::query()->firstOrCreate(['code' => $code], ['name' => $name]);
            $course->update(['name' => $name]);
            if ($user) {
                DB::table('course_enrollments')->upsert([[
                    'course_id' => $course->id,
                    'user_id' => $user->id,
                    'progress_percent' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], ['course_id', 'user_id'], ['updated_at']);
            }
        });
        $this->info('Course provisioned.');

        return self::SUCCESS;
    }
}
