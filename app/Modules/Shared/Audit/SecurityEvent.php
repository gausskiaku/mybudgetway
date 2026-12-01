<?php

namespace App\Modules\Shared\Audit;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    public const LOGIN_SUCCESS = 'login_success';

    public const LOGIN_FAILED = 'login_failed';

    public const LOCKOUT = 'lockout';

    public const LOGOUT = 'logout';

    public const PASSWORD_RESET = 'password_reset';

    public const ROLE_CHANGED = 'role_changed';

    public const INVITATION_ACCEPTED = 'invitation_accepted';

    public const OWNERSHIP_TRANSFERRED = 'ownership_transferred';

    public const SUSPENDED = 'suspended';

    public const ACTIVATED = 'activated';

    public const SUSPENDED_LOGIN_BLOCKED = 'suspended_login_blocked';

    public const ACCOUNT_DELETED = 'account_deleted';

    public const ACCOUNT_RESTORED = 'account_restored';

    public const TWO_FACTOR_ENABLED = 'two_factor_enabled';

    public const TWO_FACTOR_DISABLED = 'two_factor_disabled';

    public const REGISTRATION_BLOCKED = 'registration_blocked';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
