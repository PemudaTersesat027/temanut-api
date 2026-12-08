<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class CourseAccess
{
    public function query(User $user): Builder
    {
        return Course::query()->whereHas('students', fn (Builder $query) => $query->where('users.id', $user->id))
            ->with(['students' => fn ($query) => $query->where('users.id', $user->id)]);
    }

    public function forAssociation(User $user, ?string $id): ?Course
    {
        if ($id === null) {
            return null;
        }
        $course = $this->query($user)->where('courses.public_id', $id)->first();
        if (! $course) {
            throw ValidationException::withMessages(['course_id' => 'Course tidak tersedia.']);
        }

        return $course;
    }
}
