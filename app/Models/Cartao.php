<?php

namespace App\Models;

use Database\Factories\CartaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Uma fatura (conta de crédito): limite, fechamento e vencimento únicos,
 * compartilhados por todos os números (físico e virtuais) do cartão.
 *
 * @property int $id
 * @property int $user_id
 * @property int $banco_id
 * @property int|null $conexao_id
 * @property string|null $pluggy_account_id
 * @property string $nome
 * @property int $limite
 * @property int $dia_fechamento
 * @property int $dia_vencimento
 * @property bool $fechamento_do_banco
 * @property bool $vencimento_do_banco
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Banco $banco
 * @property-read \App\Models\Conexao|null $conexao
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Fatura> $faturas
 * @property-read int|null $faturas_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\CartaoFinal> $finais
 * @property-read int|null $finais_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Lancamento> $lancamentos
 * @property-read int|null $lancamentos_count
 * @property-read \App\Models\User $user
 * @method static \Database\Factories\CartaoFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereBancoId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereConexaoId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereDiaFechamento($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereDiaVencimento($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereFechamentoDoBanco($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereLimite($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereNome($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao wherePluggyAccountId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cartao whereVencimentoDoBanco($value)
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id', 'banco_id', 'conexao_id', 'pluggy_account_id', 'nome', 'limite',
    'dia_fechamento', 'dia_vencimento', 'fechamento_do_banco', 'vencimento_do_banco',
])]
class Cartao extends Model
{
    /** @use HasFactory<CartaoFactory> */
    use HasFactory;

    protected $table = 'cartoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'limite'              => 'integer',
            'dia_fechamento'      => 'integer',
            'dia_vencimento'      => 'integer',
            'fechamento_do_banco' => 'boolean',
            'vencimento_do_banco' => 'boolean',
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

    /** @return HasMany<CartaoFinal, $this> */
    public function finais(): HasMany
    {
        return $this->hasMany(CartaoFinal::class);
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    /**
     * Faturas fechadas que o banco informou (12.4).
     *
     * @return HasMany<Fatura, $this>
     */
    public function faturas(): HasMany
    {
        return $this->hasMany(Fatura::class);
    }
}
