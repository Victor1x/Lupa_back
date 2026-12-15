<?php

namespace App\Services;

use App\Exceptions\Domain\{LancamentoNaoEncontradoException, ParcelamentoNaoEncontradoException};
use App\Models\{Lancamento, User};
use Illuminate\Database\Eloquent\Collection;

/**
 * Busca de lançamentos e de compras parceladas com a regra de acesso (LancamentoPolicy).
 */
final class LancamentoService
{
    /** Relações que o LancamentoResource mostra. */
    public const array RELACOES = ['banco', 'cartao', 'cartaoFinal', 'categoria'];

    /**
     * O lançamento do id, se o usuário puder (`view`, `update` ou `delete`).
     * Não existe, foi apagado ou é de outro usuário: 404, sem revelar qual dos casos.
     *
     * @throws LancamentoNaoEncontradoException
     */
    public function doUsuario(User $user, int $id, string $habilidade): Lancamento
    {
        $lancamento = Lancamento::query()->with(self::RELACOES)->find($id);

        if ($lancamento === null || $user->cannot($habilidade, $lancamento)) {
            throw new LancamentoNaoEncontradoException();
        }

        return $lancamento;
    }

    /**
     * As parcelas (não apagadas) de uma compra do usuário, em ordem.
     *
     * @return Collection<int, Lancamento>
     *
     * @throws ParcelamentoNaoEncontradoException
     */
    public function parcelasDoUsuario(User $user, string $parcelamento): Collection
    {
        $parcelas = Lancamento::query()
            ->with(self::RELACOES)
            ->where('parcelamento', $parcelamento)
            ->orderBy('parcela')
            ->get();

        if ($parcelas->isEmpty() || $parcelas->contains(fn (Lancamento $parcela): bool => $user->cannot('update', $parcela))) {
            throw new ParcelamentoNaoEncontradoException();
        }

        return $parcelas;
    }
}
