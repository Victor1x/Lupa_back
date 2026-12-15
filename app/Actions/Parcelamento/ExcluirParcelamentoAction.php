<?php

namespace App\Actions\Parcelamento;

use App\Models\Lancamento;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ExcluirParcelamentoAction
{
    /**
     * Soft delete de todas as parcelas da compra, numa transação.
     *
     * @param Collection<int, Lancamento> $parcelas
     */
    public function execute(Collection $parcelas): void
    {
        DB::transaction(fn () => $parcelas->each(fn (Lancamento $parcela) => $parcela->delete()));
    }
}
