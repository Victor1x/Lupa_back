<?php

namespace App\DTOs\Conta;

use App\Enums\TipoConta;

/** Dados de uma conta. No PATCH só o saldo vem preenchido. */
final readonly class ContaData
{
    public function __construct(
        public ?int $bancoId,
        public ?TipoConta $tipo,
        public int $saldo,
    ) {
    }

    /** @return array{banco_id?: int, tipo?: TipoConta, saldo: int} */
    public function preenchidos(): array
    {
        $colunas = ['saldo' => $this->saldo];

        if ($this->bancoId !== null) {
            $colunas['banco_id'] = $this->bancoId;
        }

        if ($this->tipo !== null) {
            $colunas['tipo'] = $this->tipo;
        }

        return $colunas;
    }
}
