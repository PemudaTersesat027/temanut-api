<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name'];

    protected static function booted(): void
    {
        static::creating(function (Course $course): void {
            $course->public_id = 'crs_'.Str::ulid();
        });
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_enrollments')->withPivot(['progress_percent', 'next_item'])->withTimestamps();
    }
}
