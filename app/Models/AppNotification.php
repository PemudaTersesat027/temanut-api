<?php

namespace App\Models;

use Database\Factories\AppNotificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AppNotification extends Model
{
    /** @use HasFactory<AppNotificationFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'actor_id', 'type', 'subject_type', 'subject_id', 'subject_label'];

    protected static function booted(): void
    {
        static::creating(function (AppNotification $notification): void {
            $notification->public_id = 'ntf_'.Str::ulid();
        });
    }

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
