<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['body', 'kind', 'category', 'visibility'];

    protected $attributes = [
        'moderation_state' => 'visible',
        'shares_count' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (Post $post): void {
            $post->public_id = 'pst_'.Str::ulid();
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_likes');
    }

    public function bookmarks(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_bookmarks');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function poll(): HasOne
    {
        return $this->hasOne(Poll::class);
    }

    public function discussion(): HasOne
    {
        return $this->hasOne(Discussion::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Comment::class)->whereNotNull('discussion_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function aiProcessing(): HasOne
    {
        return $this->hasOne(AiProcessing::class);
    }
}
