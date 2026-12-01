<?php

namespace App\Modules\Platform\Models;

use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * A message from the public contact form. Kept in the database so nothing is
 * lost if the email cannot be sent; the message text is encrypted.
 */
class ContactMessage extends Model
{
    use HasPublicId;

    protected $fillable = ['name', 'email', 'subject', 'message', 'locale', 'origin', 'ip_hash', 'mailed', 'mail_error', 'handled_at'];

    protected $hidden = ['id', 'ip_hash'];

    protected function casts(): array
    {
        return ['message' => 'encrypted', 'reply' => 'encrypted', 'replied_at' => 'datetime', 'mailed' => 'boolean', 'handled_at' => 'datetime'];
    }
}
