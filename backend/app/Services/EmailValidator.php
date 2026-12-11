<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class EmailValidator
{
    public function assertDeliverable(string $email): void
    {
        $email = trim(strtolower($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'email' => ['Please enter a valid email address.'],
            ]);
        }
        // No DNS lookup here: slow or failing DNS would lose genuine prayer and Mass requests.
    }
}
