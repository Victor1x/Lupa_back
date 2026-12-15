<?php

namespace App\Actions\Parcelamento;

use App\DTOs\Lancamento\LancamentoData;
use App\Models\{Lancamento, User};
use App\Services\{LancamentoService, ParcelamentoService};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class AtualizarParcelamentoAction
{
    public function __construct(
        private ParcelamentoService $parcelamentos,
        private LancamentoService $lancamentos,
    ) {
    }

    /**
     * Valor, parcelas, data ou cartão mudaram → refaz o plano (mesmo uuid, parcelas novas).
     * Senão, muda descrição, categoria, hora e número em todas as parcelas.
     *
     * @param  Collection<int, Lancamento> $parcelas
     * @return Collection<int, Lancamento>
     */
    public function execute(User $user, Collection $parcelas, LancamentoData $dados, int $quantidade, bool $refazOPlano): Collection
    {
        $parcelamento = (string) $parcelas->firstOrFail()->parcelamento;

        if ($refazOPlano) {
            $this->parcelamentos->replanejar($parcelamento, [
                'user_id'         => $user->id,
                'banco_id'        => $dados->bancoId,
                'cartao_id'       => $dados->cartaoId,
                'cartao_final_id' => $dados->finalId,
                'categoria_id'    => $dados->categoriaId,
                'descricao'       => $dados->descricao,
                'valor'           => $dados->valor,
                'data'            => $dados->data,
                'hora'            => $dados->hora,
            ], $quantidade);
        } else {
            DB::transaction(fn () => $parcelas->each(fn (Lancamento $parcela) => $parcela->fill([
                'descricao'       => $dados->descricao,
                'categoria_id'    => $dados->categoriaId,
                'hora'            => $dados->hora,
                'cartao_final_id' => $dados->finalId,
            ])->save()));
        }

        return $this->lancamentos->parcelasDoUsuario($user, $parcelamento);
    }
}
