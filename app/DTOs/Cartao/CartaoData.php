<?php

namespace App\DTOs\Cartao;

/** Dados de um cartão. No PATCH, só os campos enviados vêm preenchidos. */
final readonly class CartaoData
{
    /** @param list<CartaoFinalData> $finais */
    public function __construct(
        public ?int $bancoId,
        public ?string $nome,
        public ?int $limite,
        public ?int $diaFechamento,
        public ?int $diaVencimento,
        public array $finais = [],
    ) {
    }

    /** @return array<string, int|string> */
    public function preenchidos(): array
    {
        return array_filter([
            'banco_id'       => $this->bancoId,
            'nome'           => $this->nome,
            'limite'         => $this->limite,
            'dia_fechamento' => $this->diaFechamento,
            'dia_vencimento' => $this->diaVencimento,
        ], fn (int|string|null $valor): bool => $valor !== null);
    }
}
