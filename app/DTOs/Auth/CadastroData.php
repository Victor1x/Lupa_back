<?php

namespace App\DTOs\Auth;

use App\Enums\Papel;
use Illuminate\Http\Request;

final readonly class CadastroData
{
    public function __construct(
        public string $name,
        public string $username,
        public string $password,
        public Papel $papel = Papel::Usuario,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            name: $request->string('name')->trim()->toString(),
            username: $request->string('username')->lower()->trim()->toString(),
            password: $request->string('password')->toString(),
            papel: $request->enum('papel', Papel::class) ?? Papel::Usuario,
        );
    }

    /** @return array{name: string, username: string, password: string, papel: Papel} */
    public function toArray(): array
    {
        return [
            'name'     => $this->name,
            'username' => $this->username,
            'password' => $this->password,
            'papel'    => $this->papel,
        ];
    }
}
