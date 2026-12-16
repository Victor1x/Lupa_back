<?php

namespace App\Models;

use App\Enums\StatusConexao;
use Database\Factories\ConexaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\{Model, SoftDeletes};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Conexão com um banco pela Pluggy. Desconectar faz soft delete; os dados importados ficam.
 *
 * @property int $id
 * @property int $user_id
 * @property string $pluggy_item_id
 * @property int $conector_id
 * @property string $conector_nome
 * @property int|null $banco_id
 * @property StatusConexao $status
 * @property string|null $status_execucao
 * @property string|null $erro
 * @property \Illuminate\Support\Carbon|null $sincronizado_em
 * @property \Illuminate\Support\Carbon|null $proxima_sincronizacao_em
 * @property \Illuminate\Support\Carbon|null $lancamentos_importados_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Banco|null $banco
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Cartao> $cartoes
 * @property-read int|null $cartoes_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Conta> $contas
 * @property-read int|null $contas_count
 * @property-read \App\Models\User $user
 * @method static \Database\Factories\ConexaoFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereBancoId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereConectorId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereConectorNome($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereErro($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereLancamentosImportadosEm($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao wherePluggyItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereProximaSincronizacaoEm($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereSincronizadoEm($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereStatusExecucao($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Conexao withoutTrashed()
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id', 'pluggy_item_id', 'conector_id', 'conector_nome', 'banco_id',
    'status', 'status_execucao', 'erro', 'sincronizado_em', 'proxima_sincronizacao_em',
    'lancamentos_importados_em',
])]
class Conexao extends Model
{
    /** @use HasFactory<ConexaoFactory> */
    use HasFactory;
    use SoftDeletes;

    protected $table = 'conexoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status'                   => StatusConexao::class,
            'sincronizado_em'          => 'datetime',
            'proxima_sincronizacao_em' => 'datetime',

            'lancamentos_importados_em' => 'datetime',
        ];
    }

    /**
     * O item se atualiza sozinho na Pluggy e não aceita sincronização manual (MeuPluggy, 12.7):
     * o Lupa só lê e importa.
     */
    public function atualizaSozinha(): bool
    {
        /** @var list<int> $conectores */
        $conectores = config('pluggy.conectores_que_atualizam_sozinhos', []);

        return in_array($this->conector_id, $conectores, true);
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
}
