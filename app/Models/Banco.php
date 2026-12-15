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
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Conta> $contas
 * @property-read int|null $contas_count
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
}
