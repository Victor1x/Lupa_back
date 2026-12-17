<?php

namespace App\Http\Requests\Investimento;

use App\Enums\{SituacaoInvestimento, TipoInvestimento};
use App\Http\Requests\Painel\FiltroBancoRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros da lista de investimentos (12.6): banco (slug que não existe → 404, como no painel),
 * tipo e situação. Sem situação: ativos e pendentes (os resgatados ficam escondidos).
 */
final class FiltroInvestimentoRequest extends FiltroBancoRequest
{
    public const string TODAS = 'todas';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tipo'     => ['nullable', 'string', Rule::enum(TipoInvestimento::class)],
            'situacao' => ['nullable', 'string', Rule::in([...array_column(SituacaoInvestimento::cases(), 'value'), self::TODAS])],
        ];
    }

    public function tipo(): ?TipoInvestimento
    {
        $tipo = $this->validated('tipo');

        return is_string($tipo) ? TipoInvestimento::from($tipo) : null;
    }

    /** @return list<SituacaoInvestimento> */
    public function situacoes(): array
    {
        $situacao = $this->validated('situacao');

        return match (true) {
            $situacao === self::TODAS => SituacaoInvestimento::cases(),
            is_string($situacao)      => [SituacaoInvestimento::from($situacao)],
            default                   => [SituacaoInvestimento::Ativo, SituacaoInvestimento::Pendente],
        };
    }
}
