<?php

namespace App\Models;

use Database\Factories\FaturaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fatura fechada de um cartão, como o banco informou pela Pluggy (12.4). Quando existe, o
 * painel usa o total, o pago e o vencimento dela em vez de calcular pelos lançamentos.
 *
 * @property int $id
 * @property int $cartao_id
 * @property string $pluggy_bill_id
 * @property string $competencia
 * @property \Illuminate\Support\Carbon|null $fechamento
 * @property \Illuminate\Support\Carbon $vencimento
 * @property int $total
 * @property int $minimo
 * @property int $encargos
 * @property int $pago
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Cartao $cartao
 * @method static \Database\Factories\FaturaFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereCartaoId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereCompetencia($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereEncargos($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereFechamento($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereMinimo($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura wherePago($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura wherePluggyBillId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereTotal($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Fatura whereVencimento($value)
 * @mixin \Eloquent
 */
#[Fillable(['cartao_id', 'pluggy_bill_id', 'competencia', 'fechamento', 'vencimento', 'total', 'minimo', 'encargos', 'pago'])]
class Fatura extends Model
{
    /** @use HasFactory<FaturaFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fechamento' => 'date',
            'vencimento' => 'date',
            'total'      => 'integer',
            'minimo'     => 'integer',
            'encargos'   => 'integer',
            'pago'       => 'integer',
        ];
    }

    /** @return BelongsTo<Cartao, $this> */
    public function cartao(): BelongsTo
    {
        return $this->belongsTo(Cartao::class);
    }
}
