<?php

namespace App\Console\Commands;

use App\Models\Course;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

#[Signature('temanut:course-item {code} {type} {title} {--body=} {--due-at=} {--position=0}')]
#[Description('Add a module, task, or material to a backend-managed course')]
class ProvisionCourseItem extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $course = Course::query()->where('code', $this->argument('code'))->first();
        $type = (string) $this->argument('type');
        $title = trim((string) $this->argument('title'));
        $body = $this->option('body');
        if (! $course || ! in_array($type, ['module', 'task', 'material'], true)
            || $title === '' || mb_strlen($title) > 200 || (is_string($body) && mb_strlen($body) > 10000)) {
            $this->error('Invalid course, type, title, or body.');

            return self::FAILURE;
        }
        $position = $this->option('position');
        if (! ctype_digit((string) $position)) {
            $this->error('Position must be a nonnegative integer.');

            return self::FAILURE;
        }
        try {
            $due = $this->option('due-at') ? Carbon::parse($this->option('due-at'))->utc() : null;
        } catch (Throwable $exception) {
            $this->error('Invalid due date.');

            return self::FAILURE;
        }
        $data = [
            'public_id' => match ($type) {
                'module' => 'mod_'.Str::ulid(),
                'task' => 'tsk_'.Str::ulid(),
                'material' => 'mat_'.Str::ulid(),
            },
            'course_id' => $course->id,
            'title' => $title,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if ($type === 'module') {
            $data['position'] = (int) $position;
        } elseif ($type === 'task') {
            $data['description'] = $body;
            $data['due_at'] = $due;
        } else {
            $data['body'] = $body;
        }
        DB::table('course_'.$type.'s')->insert($data);
        $this->info('Course item created.');

        return self::SUCCESS;
    }
}
