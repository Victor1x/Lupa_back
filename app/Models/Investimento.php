<?php

namespace App\Models;

use App\Enums\{SituacaoInvestimento, TipoInvestimento};
use Database\Factories\InvestimentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Investimento importado da Pluggy (12.6). Só leitura: não há cadastro manual.
 *
 * @property int $id
 * @property int $user_id
 * @property int $banco_id
 * @property int|null $conexao_id
 * @property string|null $pluggy_investment_id
 * @property string $nome
 * @property TipoInvestimento $tipo
 * @property string|null $subtipo
 * @property string|null $codigo
 * @property int $saldo
 * @property int|null $valor_aplicado
 * @property int|null $rendimento
 * @property int|null $disponivel_resgate
 * @property int|null $impostos
 * @property string|null $indexador
 * @property float|null $taxa
 * @property float|null $taxa_fixa_anual
 * @property float|null $rentabilidade_12m
 * @property \Illuminate\Support\Carbon|null $vencimento
 * @property \Illuminate\Support\Carbon|null $data_aplicacao
 * @property SituacaoInvestimento $situacao
 * @property string|null $instituicao
 * @property \Illuminate\Support\Carbon|null $cotado_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Banco $banco
 * @property-read \App\Models\Conexao|null $conexao
 * @property-read \App\Models\User $user
 * @method static Builder<static>|Investimento doBanco(?int $bancoId)
 * @method static Builder<static>|Investimento doUsuario(\App\Models\User $user)
 * @method static \Database\Factories\InvestimentoFactory factory($count = null, $state = [])
 * @method static Builder<static>|Investimento newModelQuery()
 * @method static Builder<static>|Investimento newQuery()
 * @method static Builder<static>|Investimento onlyTrashed()
 * @method static Builder<static>|Investimento query()
 * @method static Builder<static>|Investimento whereBancoId($value)
 * @method static Builder<static>|Investimento whereCodigo($value)
 * @method static Builder<static>|Investimento whereConexaoId($value)
 * @method static Builder<static>|Investimento whereCotadoEm($value)
 * @method static Builder<static>|Investimento whereCreatedAt($value)
 * @method static Builder<static>|Investimento whereDataAplicacao($value)
 * @method static Builder<static>|Investimento whereDeletedAt($value)
 * @method static Builder<static>|Investimento whereDisponivelResgate($value)
 * @method static Builder<static>|Investimento whereId($value)
 * @method static Builder<static>|Investimento whereImpostos($value)
 * @method static Builder<static>|Investimento whereIndexador($value)
 * @method static Builder<static>|Investimento whereInstituicao($value)
 * @method static Builder<static>|Investimento whereNome($value)
 * @method static Builder<static>|Investimento wherePluggyInvestmentId($value)
 * @method static Builder<static>|Investimento whereRendimento($value)
 * @method static Builder<static>|Investimento whereRentabilidade12m($value)
 * @method static Builder<static>|Investimento whereSaldo($value)
 * @method static Builder<static>|Investimento whereSituacao($value)
 * @method static Builder<static>|Investimento whereSubtipo($value)
 * @method static Builder<static>|Investimento whereTaxa($value)
 * @method static Builder<static>|Investimento whereTaxaFixaAnual($value)
 * @method static Builder<static>|Investimento whereTipo($value)
 * @method static Builder<static>|Investimento whereUpdatedAt($value)
 * @method static Builder<static>|Investimento whereUserId($value)
 * @method static Builder<static>|Investimento whereValorAplicado($value)
 * @method static Builder<static>|Investimento whereVencimento($value)
 * @method static Builder<static>|Investimento withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Investimento withoutTrashed()
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id', 'banco_id', 'conexao_id', 'pluggy_investment_id', 'nome', 'tipo', 'subtipo', 'codigo',
    'saldo', 'valor_aplicado', 'rendimento', 'disponivel_resgate', 'impostos', 'indexador', 'taxa',
    'taxa_fixa_anual', 'rentabilidade_12m', 'vencimento', 'data_aplicacao', 'situacao', 'instituicao', 'cotado_em',
])]
class Investimento extends Model
{
    /** @use HasFactory<InvestimentoFactory> */
    use HasFactory;
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'tipo'               => TipoInvestimento::class,
            'situacao'           => SituacaoInvestimento::class,
            'saldo'              => 'integer',
            'valor_aplicado'     => 'integer',
            'rendimento'         => 'integer',
            'disponivel_resgate' => 'integer',
            'impostos'           => 'integer',
            'taxa'               => 'float',
            'taxa_fixa_anual'    => 'float',
            'rentabilidade_12m'  => 'float',
            'vencimento'         => 'date',
            'data_aplicacao'     => 'date',
            'cotado_em'          => 'date',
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

    /** @param Builder<self> $query */
    public function scopeDoUsuario(Builder $query, User $user): void
    {
        $query->where('investimentos.user_id', $user->id);
    }

    /** @param Builder<self> $query */
    public function scopeDoBanco(Builder $query, ?int $bancoId): void
    {
        $query->when($bancoId !== null, fn (Builder $query) => $query->where('investimentos.banco_id', $bancoId));
    }
}
