<?php

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Notifications\ResetPasswordNotification;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Shared\Concerns\HasPublicId;
use App\Modules\Shared\Tenancy\RoleCache;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicId, Notifiable, TwoFactorAuthenticatable;

    public const ROLE_PLATFORM_ADMIN = 'admin';

    /** Address of an erased account kept without anything personal. */
    public const ERASED_PREFIX = 'erased-';

    /** Session flag read (and cleared) by the "check your inbox" screen. */
    public const VERIFICATION_MAIL_FAILED = 'verification_mail_failed';

    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
        'theme',
        'planning_view',
        'monthly_recap',
        'monthly_recap_pdf',
    ];

    protected $hidden = [
        'id',
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'last_workspace_id',
        'deletion_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_active_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'deletion_snapshot' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'monthly_recap' => 'boolean',
            'monthly_recap_pdf' => 'boolean',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_members')
            ->using(WorkspaceMember::class)
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function lastWorkspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'last_workspace_id');
    }

    public function isPlatformAdmin(): bool
    {
        return $this->platform_role === self::ROLE_PLATFORM_ADMIN;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Deleted by its owner, can still be restored for 30 days. */
    public function isPendingDeletion(): bool
    {
        return $this->deletion_requested_at !== null;
    }

    public function preferredLocale(): string
    {
        return in_array($this->locale, config('app.available_locales'), true) ? $this->locale : config('app.locale');
    }

    public function roleIn(Workspace $workspace): ?string
    {
        return $this->roleInId($workspace->id);
    }

    public function roleInId(int $workspaceId): ?string
    {
        return app(RoleCache::class)->role($this->id, $workspaceId);
    }

    public function isMemberOf(Workspace $workspace): bool
    {
        return $this->roleIn($workspace) !== null;
    }

    /**
     * A mail server that refuses the message must not turn sign-up or
     * "send a new link" into a 500: the account exists either way. The
     * failure is logged and the verification screen says so.
     */
    public function sendEmailVerificationNotification(): void
    {
        if (! $this->notifySafely(new VerifyEmailNotification, 'verification')) {
            if (request()->hasSession()) {
                request()->session()->put(self::VERIFICATION_MAIL_FAILED, true);
            }
        }
    }

    /**
     * Logged only: the reset screen keeps its neutral message so it never
     * reveals whether an address has an account.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notifySafely(new ResetPasswordNotification($token), 'password_reset');
    }

    private function notifySafely(Notification $notification, string $kind): bool
    {
        try {
            $this->notify($notification);

            return true;
        } catch (\Throwable $e) {
            Log::error("Mail could not be sent ({$kind}). Check the MAIL_* settings in .env.", [
                'user_id' => $this->id,
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'scheme' => config('mail.mailers.smtp.scheme'),
                'username' => config('mail.mailers.smtp.username'),
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Initials for the avatar chip.
     */
    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials ?: '?';
    }
}
