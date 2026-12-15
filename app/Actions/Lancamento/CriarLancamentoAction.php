<?php

namespace App\Actions\Lancamento;

use App\DTOs\Lancamento\LancamentoData;
use App\Models\{Lancamento, User};
use App\Services\{LancamentoService, ParcelamentoService};

final class CriarLancamentoAction
{
    public function __construct(private ParcelamentoService $parcelamentos)
    {
    }

    /**
     * Cria um lançamento ou, com `parcelas`, as parcelas da compra (numa transação).
     * O dono é sempre o usuário do token.
     *
     * @return list<Lancamento>
     */
    public function execute(User $user, LancamentoData $dados): array
    {
        $colunas = [...$dados->colunas(), 'user_id' => $user->id];

        $criados = $dados->parcelas === null
            ? [Lancamento::query()->create($colunas)]
            : $this->parcelamentos->parcelar([
                'user_id'         => $user->id,
                'banco_id'        => $dados->bancoId,
                'cartao_id'       => $dados->cartaoId,
                'cartao_final_id' => $dados->finalId,
                'categoria_id'    => $dados->categoriaId,
                'descricao'       => $dados->descricao,
                'valor'           => $dados->valor,
                'data'            => $dados->data,
                'hora'            => $dados->hora,
            ], $dados->parcelas);

        return array_map(fn (Lancamento $lancamento): Lancamento => $lancamento->load(LancamentoService::RELACOES), $criados);
    }
}
