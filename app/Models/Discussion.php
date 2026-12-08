<?php

namespace App\Models;

use Database\Factories\DiscussionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Discussion extends Model
{
    /** @use HasFactory<DiscussionFactory> */
    use HasFactory;

    protected $fillable = ['title'];

    protected static function booted(): void
    {
        static::creating(function (Discussion $discussion): void {
            $discussion->public_id = 'dsc_'.Str::ulid();
        });
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function bestAnswer(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'best_answer_id');
    }
}
