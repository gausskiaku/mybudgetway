<?php

namespace App\Modules\Identity\Actions;

use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /**
     * @return array<int, mixed>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', Password::min(10)->letters()->numbers(), 'confirmed', 'max:255'];
    }
}
