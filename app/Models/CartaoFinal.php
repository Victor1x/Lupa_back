<?php

namespace App\Models;

use Database\Factories\CartaoFinalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Um número do cartão (físico ou virtual). A fatura, o limite e o fechamento são os do cartão.
 *
 * @property int $id
 * @property int $cartao_id
 * @property string $final
 * @property bool $virtual
 * @property string|null $apelido
 * @property int|null $categoria_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Cartao $cartao
 * @property-read \App\Models\Categoria|null $categoria
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Lancamento> $lancamentos
 * @property-read int|null $lancamentos_count
 * @method static \Database\Factories\CartaoFinalFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereApelido($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereCartaoId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereFinal($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CartaoFinal whereVirtual($value)
 * @mixin \Eloquent
 */
#[Fillable(['cartao_id', 'final', 'virtual', 'apelido', 'categoria_id'])]
class CartaoFinal extends Model
{
    /** @use HasFactory<CartaoFinalFactory> */
    use HasFactory;

    protected $table = 'cartao_finais';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'virtual' => 'boolean',
        ];
    }

    /** @return BelongsTo<Cartao, $this> */
    public function cartao(): BelongsTo
    {
        return $this->belongsTo(Cartao::class);
    }

    /**
     * Categoria dos gastos deste número (20); null = cada compra com a sua.
     *
     * @return BelongsTo<Categoria, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }
}
