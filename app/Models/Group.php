<?php

namespace App\Models;

use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'description', 'category', 'privacy'];

    protected static function booted(): void
    {
        static::creating(function (Group $group): void {
            $group->public_id = 'grp_'.Str::ulid();
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class);
    }

    public function avatar(): HasOne
    {
        return $this->hasOne(Attachment::class)->where('group_slot', 'avatar');
    }

    public function cover(): HasOne
    {
        return $this->hasOne(Attachment::class)->where('group_slot', 'cover');
    }
}
