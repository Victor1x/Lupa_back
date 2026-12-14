<?php

namespace App\DTOs\Auth;

use App\Models\User;
use Carbon\CarbonInterface;

final readonly class TokenData
{
    public function __construct(
        public User $usuario,
        public string $token,
        public CarbonInterface $expiraEm,
    ) {
    }
}
