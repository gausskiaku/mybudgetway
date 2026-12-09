<?php

namespace App\Modules\Offline;

use App\Modules\Identity\Models\User;

/**
 * What the device knows of the account its offline copy belongs to: a keyed
 * hash, never the id or the email. Another account on the same device has
 * another value, and the device then erases the previous person's copy.
 */
final class OfflineOwner
{
    public static function of(User $user): string
    {
        return substr(hash_hmac('sha256', 'offline-owner|'.$user->public_id, (string) config('app.key')), 0, 40);
    }
}
