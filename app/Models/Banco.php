<?php

namespace App\Models;

use Database\Factories\BancoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $nome
 * @property string $cor
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Cartao> $cartoes
 * @property-read int|null $cartoes_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Conta> $contas
 * @property-read int|null $contas_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Divida> $dividas
 * @property-read int|null $dividas_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Lancamento> $lancamentos
 * @property-read int|null $lancamentos_count
 * @method static \Database\Factories\BancoFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco whereCor($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco whereNome($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco whereSlug($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Banco whereUpdatedAt($value)
 * @mixin \Eloquent
 */
#[Fillable(['slug', 'nome', 'cor'])]
class Banco extends Model
{
    /** @use HasFactory<BancoFactory> */
    use HasFactory;

    /** @return HasMany<Conta, $this> */
    public function contas(): HasMany
    {
        return $this->hasMany(Conta::class);
    }

    /** @return HasMany<Cartao, $this> */
    public function cartoes(): HasMany
    {
        return $this->hasMany(Cartao::class);
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    /** @return HasMany<Divida, $this> */
    public function dividas(): HasMany
    {
        return $this->hasMany(Divida::class);
    }
}
