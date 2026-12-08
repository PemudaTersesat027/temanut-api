<?php

namespace App\Models;

use Database\Factories\AiProcessingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiProcessing extends Model
{
    /** @use HasFactory<AiProcessingFactory> */
    use HasFactory;

    protected $fillable = ['status', 'failure_reason', 'counts_toward_quota'];

    protected static function booted(): void
    {
        static::creating(function (AiProcessing $processing): void {
            $processing->public_id = 'aij_'.Str::ulid();
        });
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class);
    }
}
