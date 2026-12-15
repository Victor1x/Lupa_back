<?php

namespace App\Models;

use App\Enums\TipoConta;
use Database\Factories\ContaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $user_id
 * @property int $banco_id
 * @property int|null $conexao_id
 * @property string|null $pluggy_account_id
 * @property TipoConta $tipo
 * @property int $saldo
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Banco $banco
 * @property-read \App\Models\Conexao|null $conexao
 * @property-read \App\Models\User $user
 * @method static Builder<static>|Conta doBanco(?int $bancoId)
 * @method static Builder<static>|Conta doUsuario(\App\Models\User $user)
 * @method static \Database\Factories\ContaFactory factory($count = null, $state = [])
 * @method static Builder<static>|Conta newModelQuery()
 * @method static Builder<static>|Conta newQuery()
 * @method static Builder<static>|Conta onlyTrashed()
 * @method static Builder<static>|Conta query()
 * @method static Builder<static>|Conta whereBancoId($value)
 * @method static Builder<static>|Conta whereConexaoId($value)
 * @method static Builder<static>|Conta whereCreatedAt($value)
 * @method static Builder<static>|Conta whereDeletedAt($value)
 * @method static Builder<static>|Conta whereId($value)
 * @method static Builder<static>|Conta wherePluggyAccountId($value)
 * @method static Builder<static>|Conta whereSaldo($value)
 * @method static Builder<static>|Conta whereTipo($value)
 * @method static Builder<static>|Conta whereUpdatedAt($value)
 * @method static Builder<static>|Conta whereUserId($value)
 * @method static Builder<static>|Conta withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Conta withoutTrashed()
 * @mixin \Eloquent
 */
#[Fillable(['user_id', 'banco_id', 'conexao_id', 'pluggy_account_id', 'tipo', 'saldo'])]
class Conta extends Model
{
    /** @use HasFactory<ContaFactory> */
    use HasFactory;
    use SoftDeletes;
    /** Limite do saldo, para cima e para baixo: R$ 10 milhões em centavos. */
    public const int LIMITE_SALDO = 1_000_000_000;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo'  => TipoConta::class,
            'saldo' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Banco, $this> */
    public function banco(): BelongsTo
    {
        return $this->belongsTo(Banco::class);
    }

    /** @return BelongsTo<Conexao, $this> */
    public function conexao(): BelongsTo
    {
        return $this->belongsTo(Conexao::class);
    }

    /** Veio da Pluggy? (o que vem do banco não é editado à mão) */
    public function daPluggy(): bool
    {
        return $this->pluggy_account_id !== null;
    }

    /**
     * Só as contas do usuário informado (isolamento entre usuários).
     *
     * @param Builder<Conta> $query
     */
    public function scopeDoUsuario(Builder $query, User $user): void
    {
        $query->where('contas.user_id', $user->id);
    }

    /**
     * Só as contas do banco informado; sem banco (null), não filtra.
     *
     * @param Builder<Conta> $query
     */
    public function scopeDoBanco(Builder $query, ?int $bancoId): void
    {
        $query->when($bancoId !== null, fn (Builder $query) => $query->where('contas.banco_id', $bancoId));
    }
}
