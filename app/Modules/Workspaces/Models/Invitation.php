<?php

namespace App\Modules\Workspaces\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invitation extends Model
{
    use HasPublicId;

    public const TTL_DAYS = 7;

    protected $guarded = [];

    protected $hidden = ['id', 'token_hash', 'workspace_id', 'invited_by'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** Pending invitations sent to this person's verified address. */
    public function scopePendingFor(Builder $q, User $user): Builder
    {
        return $q->where('email', mb_strtolower($user->email))->whereNull('accepted_at')->where('expires_at', '>', now())
            ->when(! $user->hasVerifiedEmail(), fn ($q) => $q->whereRaw('1 = 0'));
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }
}
