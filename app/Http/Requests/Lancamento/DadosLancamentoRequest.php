<?php

namespace App\Http\Requests\Lancamento;

use App\DTOs\Lancamento\LancamentoData;
use App\Enums\{Meio, Natureza};
use App\Models\{Banco, Cartao, CartaoFinal, Categoria, User};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\{Rule, Validator};

/**
 * Regras de um lançamento, iguais às do front. Criar exige os campos; atualizar (PATCH), só os
 * enviados. As combinações V1–V8 valem sobre o resultado final (enviado + gravado).

 */
abstract class DadosLancamentoRequest extends FormRequest
{
    /** Estado final depois das regras (preenchido na validação). */
    private ?LancamentoData $resolvido = null;

    /** `required` ao criar; `sometimes` ao atualizar. */
    abstract protected function presenca(): string;

    /**
     * Valores gravados, que valem quando o campo não vem no PATCH (vazio ao criar).
     *
     * @return array<string, int|string|null>
     */
    abstract protected function gravados(): array;

    /** `parcelas`: opcional ao criar, proibido no PATCH do lançamento, opcional na compra. */
    abstract protected function regraParcelas(): string;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->regras(), ...$this->daPluggy() ? array_fill_keys(self::DO_BANCO, ['prohibited']) : []];
    }

    /**
     * Campos que vêm do banco num lançamento da Pluggy (decisão 6 da 12.3): não são editados
     * à mão. Descrição, categoria, natureza, meio e fatura paga continuam editáveis.
     */
    public const array DO_BANCO = ['valor', 'data', 'hora', 'banco', 'cartao', 'final', 'parcelas'];

    /** O lançamento (ou a compra parcelada) editado veio da Pluggy? Ao criar, nunca. */
    protected function daPluggy(): bool
    {
        return false;
    }

    /** @return array<string, list<mixed>> */
    private function regras(): array
    {
        $presenca = $this->presenca();
        $cartoes  = Cartao::query()->where('user_id', $this->usuario()->id)->select('id');
        $limite   = CarbonImmutable::now((string) config('app.timezone_negocio'))->addYear()->toDateString();

        return [
            'data'      => [$presenca, 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:' . $limite],
            'hora'      => ['nullable', 'date_format:H:i'],
            'descricao' => [$presenca, 'string', 'min:1', 'max:150'],
            'valor'     => [$presenca, 'integer', 'not_in:0'],
            'natureza'  => [$presenca, Rule::enum(Natureza::class)],
            'meio'      => [$presenca, Rule::enum(Meio::class)],
            'banco'     => [
                $presenca === 'required' ? 'required_without_all:cartao,final' : 'sometimes',
                'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'exists:bancos,slug',
            ],
            'cartao'                  => ['nullable', 'integer', Rule::exists('cartoes', 'id')->where('user_id', $this->usuario()->id)],
            'final'                   => ['nullable', 'integer', Rule::exists('cartao_finais', 'id')->where(fn ($query) => $query->whereIn('cartao_id', $cartoes))],
            'categoria'               => ['nullable', 'string', 'exists:categorias,slug'],
            'parcelas'                => [$this->regraParcelas(), 'integer', 'min:2', 'max:48'],
            'fatura_paga'             => ['nullable', 'array:cartao,competencia'],
            'fatura_paga.cartao'      => ['required_with:fatura_paga', 'integer', Rule::exists('cartoes', 'id')->where('user_id', $this->usuario()->id)],
            'fatura_paga.competencia' => ['required_with:fatura_paga', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $doBanco = [];

        foreach ($this->daPluggy() ? self::DO_BANCO : [] as $campo) {
            $doBanco[$campo . '.prohibited'] = 'Vem do banco: atualize pela conexão.';
        }

        return [...$this->mensagens(), ...$doBanco];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return [
            'valor.not_in'               => 'O valor não pode ser zero.',
            'banco.required_without_all' => 'Informe o banco (ou o cartão, que já diz o banco).',
            'parcelas.prohibited'        => 'Esta rota não muda as parcelas: use /v1/parcelamentos/{id}.',
            'data.before_or_equal'       => 'A data pode ser no máximo 1 ano à frente.',
            'data.after_or_equal'        => 'A data deve ser a partir de 01/01/2000.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->resolver($validator);
            }
        }];
    }

    /** O lançamento final, já resolvido e conferido. */
    public function dados(): LancamentoData
    {
        return $this->resolvido ?? throw new \LogicException('Os dados só existem depois da validação.');
    }

    protected function usuario(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }

    /**
     * Junta o enviado com o gravado, completa cartão e banco, e confere V1–V8.
     * O primeiro erro encontrado é registrado no campo certo e a resolução para.
     */
    private function resolver(Validator $validator): void
    {
        $gravado = $this->gravados();
        $valor   = fn (string $campo, string $coluna) => $this->exists($campo) ? $this->input($campo) : ($gravado[$coluna] ?? null);
        $erro    = function (string $campo, string $mensagem) use ($validator): void {
            $validator->errors()->add($campo, $mensagem);
        };

        $natureza = Natureza::from((string) $valor('natureza', 'natureza'));
        $meio     = Meio::from((string) $valor('meio', 'meio'));
        $quantia  = (int) $valor('valor', 'valor');
        $parcelas = $this->parcelasParaConferir();

        // Trocar o cartão sem mandar o número descarta o número gravado (era do cartão antigo).
        $finalId = $this->exists('final')
            ? $this->idOuNulo($this->input('final'))
            : ($this->exists('cartao') ? null : $this->idOuNulo($gravado['cartao_final_id'] ?? null));
        $cartaoId = $this->idOuNulo($valor('cartao', 'cartao_id'));

        // V2: o número diz o cartão; número de outro cartão é erro.
        if ($finalId !== null) {
            $cartaoDoNumero = (int) CartaoFinal::query()->whereKey($finalId)->value('cartao_id');

            if ($cartaoId === null || !$this->exists('cartao')) {
                $cartaoId = $cartaoDoNumero;
            } elseif ($cartaoId !== $cartaoDoNumero) {
                $erro('final', 'Este número não é do cartão informado.');

                return;
            }
        }

        // V1: meio cartão ⇔ tem cartão.
        if ($meio === Meio::Cartao && $cartaoId === null) {
            $erro('cartao', 'Compra no cartão precisa do cartão (ou do número do cartão).');

            return;
        }

        if ($meio !== Meio::Cartao && $cartaoId !== null) {
            $erro('cartao', 'Só compra no cartão pode ter cartão ou número do cartão.');

            return;
        }

        // V3: o cartão diz o banco; banco enviado diferente do banco do cartão é erro.
        $bancoId = $this->exists('banco')
            ? (int) Banco::query()->where('slug', (string) $this->input('banco'))->value('id')
            : $this->idOuNulo($gravado['banco_id'] ?? null);

        if ($cartaoId !== null) {
            $bancoDoCartao = (int) Cartao::query()->whereKey($cartaoId)->value('banco_id');

            if (!$this->exists('banco')) {
                $bancoId = $bancoDoCartao;
            } elseif ($bancoId !== $bancoDoCartao) {
                $erro('banco', 'O cartão informado não é deste banco.');

                return;
            }
        }

        // V4: categoria só em gasto.
        $categoriaId = $this->exists('categoria')
            ? $this->idOuNulo($this->input('categoria') === null ? null : Categoria::query()->where('slug', (string) $this->input('categoria'))->value('id'))
            : $this->idOuNulo($gravado['categoria_id'] ?? null);

        if ($categoriaId !== null && $natureza !== Natureza::Gasto) {
            $erro('categoria', 'Só gasto tem categoria.');

            return;
        }

        // V5: negativo só em gasto (estorno).
        if ($quantia < 0 && $natureza !== Natureza::Gasto) {
            $erro('valor', 'Valor negativo só em gasto (estorno).');

            return;
        }

        // V6: pagamento de fatura ⇔ fatura paga.
        $faturaCartao = $this->exists('fatura_paga')
            ? $this->idOuNulo($this->input('fatura_paga.cartao'))
            : $this->idOuNulo($gravado['fatura_cartao_id'] ?? null);
        $faturaMes = $this->exists('fatura_paga')
            ? ($this->input('fatura_paga.competencia') === null ? null : (string) $this->input('fatura_paga.competencia'))
            : (isset($gravado['fatura_competencia']) ? (string) $gravado['fatura_competencia'] : null);

        // Exceção da Pluggy (12.3): pagamento da fatura de um cartão de outro banco vem sem a fatura.
        if ($natureza === Natureza::PagamentoFatura && $faturaCartao === null && !$this->daPluggy()) {
            $erro('fatura_paga', 'Pagamento de fatura precisa dizer qual fatura paga (cartão e mês).');

            return;
        }

        if ($natureza !== Natureza::PagamentoFatura && $faturaCartao !== null) {
            $erro('fatura_paga', 'Só pagamento de fatura pode indicar a fatura paga.');

            return;
        }

        if ($parcelas !== null) {
            // V7: parcelado só em gasto no cartão, com valor positivo.
            if ($meio !== Meio::Cartao || $natureza !== Natureza::Gasto || $quantia <= 0) {
                $erro('parcelas', 'Só compra (gasto) no cartão, com valor positivo, pode ser parcelada.');

                return;
            }

            // V8: nenhuma parcela de zero centavo.
            if ($quantia < $parcelas) {
                $erro('valor', 'O valor total precisa dar pelo menos 1 centavo por parcela.');

                return;
            }
        }

        $hora = $this->exists('hora') ? $this->input('hora') : ($gravado['hora'] ?? null);

        $this->resolvido = new LancamentoData(
            data: (string) $valor('data', 'data'),
            hora: $hora === null ? null : substr((string) $hora, 0, 5),
            descricao: trim((string) $valor('descricao', 'descricao')),
            valor: $quantia,
            natureza: $natureza,
            meio: $meio,
            bancoId: (int) $bancoId,
            cartaoId: $cartaoId,
            finalId: $finalId,
            categoriaId: $categoriaId,
            faturaCartaoId: $faturaCartao,
            faturaCompetencia: $faturaCartao === null ? null : $faturaMes,
            parcelas: $parcelas,
        );
    }

    /** Número de parcelas usado em V7 e V8 (null = não é parcelado). */
    protected function parcelasParaConferir(): ?int
    {
        return $this->filled('parcelas') ? $this->integer('parcelas') : null;
    }

    private function idOuNulo(mixed $valor): ?int
    {
        return $valor === null || $valor === '' ? null : (int) $valor;
    }
}
