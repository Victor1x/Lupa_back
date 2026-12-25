<?php

namespace App\Models;

use App\Enums\{Meio, Natureza};
use App\Exceptions\Domain\{FinalDeOutroCartaoException, PagamentoDeFaturaInvalidoException};
use App\Services\CompetenciaService;
use Database\Factories\LancamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A competência não é preenchida por quem cria o lançamento: ela é sempre
 * calculada pelo CompetenciaService ao salvar (criar ou atualizar).
 *
 * @property int $id
 * @property int $user_id
 * @property int $banco_id
 * @property int|null $conexao_id
 * @property string|null $pluggy_transaction_id
 * @property int|null $cartao_id
 * @property int|null $cartao_final_id
 * @property int|null $categoria_id
 * @property string|null $parcelamento
 * @property int|null $parcela
 * @property int|null $parcelas
 * @property int|null $fatura_cartao_id
 * @property string|null $fatura_competencia
 * @property string|null $fatura_prevista
 * @property bool $removido_no_banco
 * @property Natureza $natureza
 * @property Meio $meio
 * @property string $descricao
 * @property int $valor
 * @property \Illuminate\Support\Carbon $data
 * @property string|null $hora
 * @property string $competencia
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Banco $banco
 * @property-read \App\Models\Cartao|null $cartao
 * @property-read \App\Models\CartaoFinal|null $cartaoFinal
 * @property-read \App\Models\Categoria|null $categoria
 * @property-read \App\Models\Conexao|null $conexao
 * @property-read \App\Models\Cartao|null $faturaCartao
 * @property-read \App\Models\User $user
 * @method static Builder<static>|Lancamento doBanco(?int $bancoId)
 * @method static Builder<static>|Lancamento doUsuario(\App\Models\User $user)
 * @method static \Database\Factories\LancamentoFactory factory($count = null, $state = [])
 * @method static Builder<static>|Lancamento newModelQuery()
 * @method static Builder<static>|Lancamento newQuery()
 * @method static Builder<static>|Lancamento onlyTrashed()
 * @method static Builder<static>|Lancamento query()
 * @method static Builder<static>|Lancamento whereBancoId($value)
 * @method static Builder<static>|Lancamento whereCartaoFinalId($value)
 * @method static Builder<static>|Lancamento whereCartaoId($value)
 * @method static Builder<static>|Lancamento whereCategoriaId($value)
 * @method static Builder<static>|Lancamento whereCompetencia($value)
 * @method static Builder<static>|Lancamento whereConexaoId($value)
 * @method static Builder<static>|Lancamento whereCreatedAt($value)
 * @method static Builder<static>|Lancamento whereData($value)
 * @method static Builder<static>|Lancamento whereDeletedAt($value)
 * @method static Builder<static>|Lancamento whereDescricao($value)
 * @method static Builder<static>|Lancamento whereFaturaCartaoId($value)
 * @method static Builder<static>|Lancamento whereFaturaCompetencia($value)
 * @method static Builder<static>|Lancamento whereFaturaPrevista($value)
 * @method static Builder<static>|Lancamento whereHora($value)
 * @method static Builder<static>|Lancamento whereId($value)
 * @method static Builder<static>|Lancamento whereMeio($value)
 * @method static Builder<static>|Lancamento whereNatureza($value)
 * @method static Builder<static>|Lancamento whereParcela($value)
 * @method static Builder<static>|Lancamento whereParcelamento($value)
 * @method static Builder<static>|Lancamento whereParcelas($value)
 * @method static Builder<static>|Lancamento wherePluggyTransactionId($value)
 * @method static Builder<static>|Lancamento whereRemovidoNoBanco($value)
 * @method static Builder<static>|Lancamento whereUpdatedAt($value)
 * @method static Builder<static>|Lancamento whereUserId($value)
 * @method static Builder<static>|Lancamento whereValor($value)
 * @method static Builder<static>|Lancamento withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Lancamento withoutTrashed()
 * @mixin \Eloquent
 */
#[Fillable(['user_id', 'banco_id', 'cartao_id', 'cartao_final_id', 'categoria_id', 'parcelamento', 'parcela', 'parcelas', 'fatura_cartao_id', 'fatura_competencia', 'natureza', 'meio', 'descricao', 'valor', 'data', 'hora', 'conexao_id', 'pluggy_transaction_id', 'fatura_prevista', 'removido_no_banco'])]
class Lancamento extends Model
{
    /** @use HasFactory<LancamentoFactory> */
    use HasFactory;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (Lancamento $lancamento): void {
            $lancamento->conferirNumeroDoCartao();
            $lancamento->conferirFaturaPaga();

            if ($lancamento->isDirty('cartao_id')) {
                $lancamento->unsetRelation('cartao');
            }

            // Pelas faturas importadas do banco (correção 19). O mês que o banco prevê
            // (`fatura_prevista`) fica gravado, mas não define: cada banco o usa de um jeito.
            $lancamento->competencia = app(CompetenciaService::class)->doLancamento($lancamento);
        });

        // A regra das parcelas (correção 22) depende das seguintes: refaz as anteriores da compra.
        static::saved(function (Lancamento $lancamento): void {
            if ($lancamento->wasRecentlyCreated || $lancamento->wasChanged(['competencia', 'data', 'parcela'])) {
                app(CompetenciaService::class)->ajustarParcelasAnteriores($lancamento);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'natureza' => Natureza::class,
            'meio'     => Meio::class,
            'valor'    => 'integer',
            'data'     => 'date',
            'parcela'  => 'integer',
            'parcelas' => 'integer',

            'removido_no_banco' => 'boolean',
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

    /** @return BelongsTo<Cartao, $this> */
    public function cartao(): BelongsTo
    {
        return $this->belongsTo(Cartao::class);
    }

    /** @return BelongsTo<Conexao, $this> */
    public function conexao(): BelongsTo
    {
        return $this->belongsTo(Conexao::class);
    }

    /** Veio da Pluggy (12.3)? Então valor, data, banco, cartão e parcelas não são editados à mão. */
    public function daPluggy(): bool
    {
        return $this->pluggy_transaction_id !== null;
    }

    /** @return BelongsTo<CartaoFinal, $this> */
    public function cartaoFinal(): BelongsTo
    {
        return $this->belongsTo(CartaoFinal::class);
    }

    /**
     * Cartão da fatura que este pagamento paga.
     *
     * @return BelongsTo<Cartao, $this>
     */
    public function faturaCartao(): BelongsTo
    {
        return $this->belongsTo(Cartao::class, 'fatura_cartao_id');
    }

    /** @return BelongsTo<Categoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * O número do cartão tem que ser do cartão da compra.
     * Só o número → o cartão vem dele; cartão e número que não combinam → erro.
     *
     * @throws FinalDeOutroCartaoException
     */
    private function conferirNumeroDoCartao(): void
    {
        if ($this->cartao_final_id === null || !$this->isDirty(['cartao_id', 'cartao_final_id'])) {
            return;
        }

        $cartaoDoNumero = CartaoFinal::query()->whereKey($this->cartao_final_id)->value('cartao_id');

        if ($this->cartao_id === null) {
            $this->cartao_id = $cartaoDoNumero;

            return;
        }

        if ($this->cartao_id !== $cartaoDoNumero) {
            throw new FinalDeOutroCartaoException();
        }
    }

    /**
     * Pagamento ligado a uma fatura: cartão e mês juntos, só em pagamento de fatura,
     * mês no formato AAAA-MM e cartão do mesmo usuário. Sem os dois campos, é aceito.
     *
     * @throws PagamentoDeFaturaInvalidoException
     */
    private function conferirFaturaPaga(): void
    {
        if (!$this->isDirty(['fatura_cartao_id', 'fatura_competencia', 'natureza', 'user_id'])) {
            return;
        }

        $temCartao = $this->fatura_cartao_id !== null;
        $temMes    = $this->fatura_competencia !== null;

        if (!$temCartao && !$temMes) {
            return;
        }

        if ($temCartao !== $temMes) {
            throw new PagamentoDeFaturaInvalidoException('Informe o cartão e o mês da fatura paga.');
        }

        if ($this->natureza !== Natureza::PagamentoFatura) {
            throw new PagamentoDeFaturaInvalidoException('Só pagamento de fatura pode indicar a fatura paga.');
        }

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $this->fatura_competencia) !== 1) {
            throw new PagamentoDeFaturaInvalidoException('O mês da fatura paga deve estar no formato AAAA-MM.');
        }

        $donoDoCartao = Cartao::query()->whereKey($this->fatura_cartao_id)->value('user_id');

        if ($donoDoCartao === null || (int) $donoDoCartao !== $this->user_id) {
            throw new PagamentoDeFaturaInvalidoException('Este cartão não é seu.');
        }
    }

    /**
     * Só os lançamentos do usuário informado (isolamento entre usuários).
     *
     * @param Builder<Lancamento> $query
     */
    public function scopeDoUsuario(Builder $query, User $user): void
    {
        $query->where('lancamentos.user_id', $user->id);
    }

    /**
     * Só os lançamentos do banco informado; sem banco (null), não filtra.
     *
     * @param Builder<Lancamento> $query
     */
    public function scopeDoBanco(Builder $query, ?int $bancoId): void
    {
        $query->when($bancoId !== null, fn (Builder $query) => $query->where('lancamentos.banco_id', $bancoId));
    }
}
