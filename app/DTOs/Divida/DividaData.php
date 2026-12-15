<?php

namespace App\DTOs\Divida;

/**
 * Dados de uma dívida vindos do cadastro. No PATCH, `null` = campo não enviado (não muda).
 */
final readonly class DividaData
{
    public function __construct(
        public ?int $bancoId = null,
        public ?string $descricao = null,
        public ?int $total = null,
        public ?int $restante = null,
        public ?int $parcela = null,
        public ?int $parcelasRestantes = null,
        public ?int $diaVencimento = null,
    ) {
    }

    /**
     * Só os campos enviados, com os nomes das colunas.
     *
     * @return array<string, int|string>
     */
    public function preenchidos(): array
    {
        return array_filter([
            'banco_id'           => $this->bancoId,
            'descricao'          => $this->descricao,
            'total'              => $this->total,
            'restante'           => $this->restante,
            'parcela'            => $this->parcela,
            'parcelas_restantes' => $this->parcelasRestantes,
            'dia_vencimento'     => $this->diaVencimento,
        ], fn (int|string|null $valor): bool => $valor !== null);
    }
}
