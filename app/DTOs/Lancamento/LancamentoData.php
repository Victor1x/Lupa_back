<?php

namespace App\DTOs\Lancamento;

use App\Enums\{Meio, Natureza};

/**
 * Um lançamento já resolvido pelo request: banco vindo do cartão, cartão vindo do número,
 * slugs convertidos em ids. Nunca traz `user_id` nem `competencia` (calculada ao salvar).
 */
final readonly class LancamentoData
{
    public function __construct(
        public string $data,
        public ?string $hora,
        public string $descricao,
        public int $valor,
        public Natureza $natureza,
        public Meio $meio,
        public int $bancoId,
        public ?int $cartaoId,
        public ?int $finalId,
        public ?int $categoriaId,
        public ?int $faturaCartaoId,
        public ?string $faturaCompetencia,
        public ?int $parcelas = null,
    ) {
    }

    /**
     * Colunas da tabela `lancamentos`.
     *
     * @return array{data: string, hora: ?string, descricao: string, valor: int, natureza: Natureza, meio: Meio, banco_id: int, cartao_id: ?int, cartao_final_id: ?int, categoria_id: ?int, fatura_cartao_id: ?int, fatura_competencia: ?string}
     */
    public function colunas(): array
    {
        return [
            'data'               => $this->data,
            'hora'               => $this->hora,
            'descricao'          => $this->descricao,
            'valor'              => $this->valor,
            'natureza'           => $this->natureza,
            'meio'               => $this->meio,
            'banco_id'           => $this->bancoId,
            'cartao_id'          => $this->cartaoId,
            'cartao_final_id'    => $this->finalId,
            'categoria_id'       => $this->categoriaId,
            'fatura_cartao_id'   => $this->faturaCartaoId,
            'fatura_competencia' => $this->faturaCompetencia,
        ];
    }
}
