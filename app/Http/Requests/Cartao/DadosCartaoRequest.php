<?php

namespace App\Http\Requests\Cartao;

use App\DTOs\Cartao\{CartaoData, CartaoFinalData};
use App\Models\{Banco, Cartao, User};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\{Rule, Validator};

/**
 * Regras do cadastro de cartões, iguais às do formulário do front.
 * Criar (sem cartão gravado) ou atualizar (PATCH, com o cartão gravado).
 */
abstract class DadosCartaoRequest extends FormRequest
{
    /** O cartão que está sendo atualizado; null ao criar. */
    abstract protected function cartaoAtual(): ?Cartao;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $atual    = $this->cartaoAtual();
        $presenca = $atual === null ? 'required' : 'sometimes';

        $regras = [
            'nome' => [
                $presenca, 'string', 'min:1', 'max:60',
                Rule::unique('cartoes', 'nome')
                    ->where('user_id', $this->usuario()->id)
                    ->where('banco_id', $this->bancoId())
                    ->ignore($atual?->id),
            ],
            'limite'         => [$presenca, 'integer', 'min:0'],
            'dia_fechamento' => [$presenca, 'integer', 'min:1', 'max:31'],
            'dia_vencimento' => [$presenca, 'integer', 'min:1', 'max:31'],
        ];

        if ($atual !== null) {
            return [...$regras, ...$this->doBanco($atual), 'banco' => ['prohibited'], 'finais' => ['prohibited']];
        }

        return [
            ...$regras,
            'banco'            => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'exists:bancos,slug'],
            'finais'           => ['sometimes', 'array', 'max:20'],
            'finais.*'         => ['array:final,virtual,apelido'],
            'finais.*.final'   => ['required', 'string', 'regex:/^\d{4}$/', 'distinct'],
            'finais.*.virtual' => ['sometimes', 'boolean'],
            'finais.*.apelido' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nome.unique'               => 'Você já tem um cartão com este nome neste banco.',
            'banco.prohibited'          => 'O banco do cartão não muda: para trocar, cadastre outro cartão.',
            'finais.prohibited'         => 'Os números são cadastrados em /v1/cartoes/{id}/finais.',
            'finais.max'                => 'Um cartão pode ter até 20 números.',
            'finais.*.final.regex'      => 'O número do cartão precisa ter 4 dígitos.',
            'finais.*.final.distinct'   => 'Este número está repetido na lista.',
            'limite.prohibited'         => 'O limite vem do banco: atualize pela conexão.',
            'dia_fechamento.prohibited' => 'O dia de fechamento vem do banco: atualize pela conexão.',
            'dia_vencimento.prohibited' => 'O dia de vencimento vem do banco: atualize pela conexão.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['dia_fechamento', 'dia_vencimento'])) {
                return;
            }

            $atual      = $this->cartaoAtual();
            $fechamento = $this->filled('dia_fechamento') ? $this->integer('dia_fechamento') : $atual?->dia_fechamento;
            $vencimento = $this->filled('dia_vencimento') ? $this->integer('dia_vencimento') : $atual?->dia_vencimento;

            if ($fechamento !== null && $fechamento === $vencimento) {
                $validator->errors()->add('dia_vencimento', 'O dia de vencimento não pode ser igual ao dia de fechamento.');
            }
        }];
    }

    /**
     * Cartão da Pluggy (12.2): o limite vem sempre do banco; cada dia, só quando o banco mandou
     * (Open Finance não manda o fechamento, então ele continua editável).
     *
     * @return array<string, list<string>>
     */
    private function doBanco(Cartao $cartao): array
    {
        if (!$cartao->daPluggy()) {
            return [];
        }

        return array_filter([
            'limite'         => ['prohibited'],
            'dia_fechamento' => $cartao->fechamento_do_banco ? ['prohibited'] : null,
            'dia_vencimento' => $cartao->vencimento_do_banco ? ['prohibited'] : null,
        ]);
    }

    /** Os dados validados, com o banco já convertido em id. */
    public function dados(): CartaoData
    {
        $inteiro = fn (string $campo): ?int => $this->has($campo) ? $this->integer($campo) : null;

        return new CartaoData(
            bancoId: $this->cartaoAtual() === null ? $this->bancoId() : null,
            nome: $this->has('nome') ? $this->string('nome')->toString() : null,
            limite: $inteiro('limite'),
            diaFechamento: $inteiro('dia_fechamento'),
            diaVencimento: $inteiro('dia_vencimento'),
            finais: $this->finais(),
        );
    }

    /** @return list<CartaoFinalData> */
    private function finais(): array
    {
        return array_map(fn (int|string $i): CartaoFinalData => new CartaoFinalData(
            final: $this->string("finais.{$i}.final")->toString(),
            virtual: $this->boolean("finais.{$i}.virtual"),
            apelido: $this->filled("finais.{$i}.apelido") ? $this->string("finais.{$i}.apelido")->toString() : null,
            apelidoEnviado: true,
        ), array_keys($this->array('finais')));
    }

    /** Banco do cartão: o gravado (PATCH) ou o do slug enviado (POST). */
    protected function bancoId(): ?int
    {
        $atual = $this->cartaoAtual();

        if ($atual !== null) {
            return $atual->banco_id;
        }

        $id = Banco::query()->where('slug', (string) $this->input('banco'))->value('id');

        return $id === null ? null : (int) $id;
    }

    protected function usuario(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
