<?php

namespace App\Http\Requests\Parcelamento;

use App\Http\Requests\Lancamento\DadosLancamentoRequest;
use App\Models\Lancamento;
use App\Services\LancamentoService;
use Illuminate\Database\Eloquent\Collection;

/**
 * PATCH da compra parcelada inteira. Natureza, meio e fatura paga não mudam (é sempre um
 * gasto no cartão). `valor` é o total da compra e `data` é a data da compra (1ª parcela).
 */
final class AtualizarParcelamentoRequest extends DadosLancamentoRequest
{
    /** Campos que, se enviados, refazem o plano de parcelas. */
    public const array REFAZEM_O_PLANO = ['valor', 'parcelas', 'data', 'cartao'];

    /** @var Collection<int, Lancamento>|null */
    private ?Collection $parcelas = null;

    protected function prepareForValidation(): void
    {
        $this->parcelas = app(LancamentoService::class)->parcelasDoUsuario($this->usuario(), (string) $this->route('parcelamento'));
    }

    /** @return Collection<int, Lancamento> */
    public function parcelas(): Collection
    {
        return $this->parcelas ?? throw new \LogicException('As parcelas só existem depois da validação.');
    }

    /** O pedido muda valor, parcelas, data ou cartão? Então o plano é refeito. */
    public function refazOPlano(): bool
    {
        return $this->hasAny(self::REFAZEM_O_PLANO);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'natureza'    => ['prohibited'],
            'meio'        => ['prohibited'],
            'fatura_paga' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'natureza.prohibited'    => 'A compra parcelada é sempre um gasto.',
            'meio.prohibited'        => 'A compra parcelada é sempre no cartão.',
            'fatura_paga.prohibited' => 'Compra parcelada não paga fatura.',
        ];
    }

    protected function daPluggy(): bool
    {
        return $this->parcelas()->contains(fn (Lancamento $parcela): bool => $parcela->daPluggy());
    }

    protected function presenca(): string
    {
        return 'sometimes';
    }

    protected function regraParcelas(): string
    {
        return 'sometimes';
    }

    protected function gravados(): array
    {
        $parcelas = $this->parcelas();
        $primeira = $parcelas->firstOrFail();

        return [
            'data'               => $primeira->data->toDateString(),
            'hora'               => $primeira->hora,
            'descricao'          => $primeira->descricao,
            'valor'              => (int) $parcelas->sum('valor'),
            'natureza'           => $primeira->natureza->value,
            'meio'               => $primeira->meio->value,
            'banco_id'           => $primeira->banco_id,
            'cartao_id'          => $primeira->cartao_id,
            'cartao_final_id'    => $primeira->cartao_final_id,
            'categoria_id'       => $primeira->categoria_id,
            'fatura_cartao_id'   => null,
            'fatura_competencia' => null,
        ];
    }

    /** Número de parcelas final: o enviado, ou o atual. */
    public function quantidadeDeParcelas(): int
    {
        return $this->filled('parcelas') ? $this->integer('parcelas') : $this->parcelas()->count();
    }

    /** Na compra, V7 e V8 sempre valem (com o número de parcelas final). */
    protected function parcelasParaConferir(): int
    {
        return $this->quantidadeDeParcelas();
    }
}
