<?php

namespace App\Models;

use App\Exceptions\Domain\DividaInvalidaException;
use Database\Factories\DividaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Empréstimo ou financiamento. O `restante` é o saldo devedor informado (com juros),
 * não calculado: só o banco sabe o valor real. Apagar é soft delete (`deleted_at`).
 *
 * @property int $id
 * @property int $user_id
 * @property int $banco_id
 * @property int|null $conexao_id
 * @property string|null $pluggy_loan_id
 * @property string $descricao
 * @property int $total
 * @property int $restante
 * @property int $parcela
 * @property int $parcelas_restantes
 * @property int $dia_vencimento
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Banco $banco
 * @property-read \App\Models\Conexao|null $conexao
 * @property-read \App\Models\User $user
 * @method static Builder<static>|Divida doBanco(?int $bancoId)
 * @method static Builder<static>|Divida doUsuario(\App\Models\User $user)
 * @method static \Database\Factories\DividaFactory factory($count = null, $state = [])
 * @method static Builder<static>|Divida newModelQuery()
 * @method static Builder<static>|Divida newQuery()
 * @method static Builder<static>|Divida onlyTrashed()
 * @method static Builder<static>|Divida query()
 * @method static Builder<static>|Divida whereBancoId($value)
 * @method static Builder<static>|Divida whereConexaoId($value)
 * @method static Builder<static>|Divida whereCreatedAt($value)
 * @method static Builder<static>|Divida whereDeletedAt($value)
 * @method static Builder<static>|Divida whereDescricao($value)
 * @method static Builder<static>|Divida whereDiaVencimento($value)
 * @method static Builder<static>|Divida whereId($value)
 * @method static Builder<static>|Divida whereParcela($value)
 * @method static Builder<static>|Divida whereParcelasRestantes($value)
 * @method static Builder<static>|Divida wherePluggyLoanId($value)
 * @method static Builder<static>|Divida whereRestante($value)
 * @method static Builder<static>|Divida whereTotal($value)
 * @method static Builder<static>|Divida whereUpdatedAt($value)
 * @method static Builder<static>|Divida whereUserId($value)
 * @method static Builder<static>|Divida withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Divida withoutTrashed()
 * @mixin \Eloquent
 */
#[Fillable(['user_id', 'banco_id', 'conexao_id', 'pluggy_loan_id', 'descricao', 'total', 'restante', 'parcela', 'parcelas_restantes', 'dia_vencimento'])]
class Divida extends Model
{
    /** @use HasFactory<DividaFactory> */
    use HasFactory;
    use SoftDeletes;

    protected $table = 'dividas';

    protected static function booted(): void
    {
        static::saving(fn (Divida $divida) => $divida->conferir());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total'              => 'integer',
            'restante'           => 'integer',
            'parcela'            => 'integer',
            'parcelas_restantes' => 'integer',
            'dia_vencimento'     => 'integer',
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

    /** Veio da Pluggy (12.4)? Então total, restante, parcela, parcelas e dia não são editados à mão. */
    public function daPluggy(): bool
    {
        return $this->pluggy_loan_id !== null;
    }

    /**
     * Só as dívidas do usuário informado (isolamento entre usuários).
     *
     * @param Builder<Divida> $query
     */
    public function scopeDoUsuario(Builder $query, User $user): void
    {
        $query->where('dividas.user_id', $user->id);
    }

    /**
     * Só as dívidas do banco informado; sem banco (null), não filtra.
     *
     * @param Builder<Divida> $query
     */
    public function scopeDoBanco(Builder $query, ?int $bancoId): void
    {
        $query->when($bancoId !== null, fn (Builder $query) => $query->where('dividas.banco_id', $bancoId));
    }

    /**
     * Dados que não batem não são gravados.
     *
     * @throws DividaInvalidaException
     */
    private function conferir(): void
    {
        if ($this->total <= 0 || $this->parcela <= 0) {
            throw new DividaInvalidaException('O total e a parcela da dívida devem ser maiores que zero.');
        }

        if ($this->restante < 0 || $this->restante > $this->total) {
            throw new DividaInvalidaException('O restante da dívida deve ficar entre zero e o total.');
        }

        if ($this->dia_vencimento < 1 || $this->dia_vencimento > 31) {
            throw new DividaInvalidaException('O dia de vencimento deve ser de 1 a 31.');
        }

        if (($this->restante > 0) !== ($this->parcelas_restantes > 0)) {
            throw new DividaInvalidaException('O restante e as parcelas restantes da dívida não batem.');
        }
    }
}
