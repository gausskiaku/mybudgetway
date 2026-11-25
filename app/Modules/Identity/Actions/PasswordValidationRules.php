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
        return ['required', 'string', Password::min(max(8, min(64, (int) settings('access.password_min'))))->letters()->numbers(), 'confirmed', 'max:255'];
    }
}
