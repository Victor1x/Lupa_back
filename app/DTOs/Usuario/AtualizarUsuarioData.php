<?php

namespace App\DTOs\Usuario;

use App\Enums\Papel;

/** O que o admin muda num usuário (PATCH). Null = não mudar. */
final readonly class AtualizarUsuarioData
{
    public function __construct(
        public ?string $name,
        public ?Papel $papel,
        public ?bool $ativo,
        public ?string $password,
    ) {
    }
}
