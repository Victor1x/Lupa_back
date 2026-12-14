<?php

namespace App\DTOs\Auth;

use Illuminate\Http\Request;

final readonly class CredenciaisData
{
    public function __construct(
        public string $username,
        public string $password,
        public string $deviceName = 'api',
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            username: $request->string('username')->lower()->trim()->toString(),
            password: $request->string('password')->toString(),
            deviceName: $request->string('device_name', 'api')->toString() ?: 'api',
        );
    }
}
