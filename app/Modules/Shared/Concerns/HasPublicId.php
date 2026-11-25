<?php

namespace App\Modules\Shared\Concerns;

use Illuminate\Support\Str;

/**
 * Gives a model a random ULID `public_id` used in every URL and form.
 * Sequential primary keys never leave the server.
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function ($model) {
            if (empty($model->public_id)) {
                $model->public_id = (string) Str::ulid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
