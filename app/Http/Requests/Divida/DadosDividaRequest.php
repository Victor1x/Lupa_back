<?php

namespace App\Http\Requests\Divida;

use App\DTOs\Divida\DividaData;
use App\Models\{Banco, User};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\{Rule, Validator};

/**
 * Regras de uma dívida, iguais às do front. Criar exige todos os campos; atualizar (PATCH),
 * só os enviados. As regras entre campos valem sobre o resultado final (enviado + gravado).
 */
abstract class DadosDividaRequest extends FormRequest
{
    /** `required` ao criar; `sometimes` ao atualizar. */
    abstract protected function presenca(): string;

    /** Id da dívida que está sendo atualizada (não conta como descrição repetida). */
    abstract protected function idAtual(): ?int;

    /**
     * Valores gravados, que valem quando o campo não vem no PATCH.
     *
     * @return array{total?: int, restante?: int, parcelas_restantes?: int}
     */
    abstract protected function valoresGravados(): array;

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
     * Campos que vêm do banco numa dívida da Pluggy (12.4): não são editados à mão. A
     * descrição continua editável.
     */
    public const array DO_BANCO = ['banco', 'total', 'restante', 'parcela', 'parcelas_restantes', 'dia_vencimento'];

    /** A dívida editada veio da Pluggy? Ao criar, nunca. */
    protected function daPluggy(): bool
    {
        return false;
    }

    /** @return array<string, list<mixed>> */
    private function regras(): array
    {
        $presenca = $this->presenca();

        return [
            'banco'     => [$presenca, 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'exists:bancos,slug'],
            'descricao' => [
                $presenca, 'string', 'min:1', 'max:80',
                Rule::unique('dividas', 'descricao')
                    ->where('user_id', $this->usuario()->id)
                    ->whereNull('deleted_at')
                    ->ignore($this->idAtual()),
            ],
            'total'              => [$presenca, 'integer', 'min:1'],
            'restante'           => [$presenca, 'integer', 'min:0'],
            'parcela'            => [$presenca, 'integer', 'min:1'],
            'parcelas_restantes' => [$presenca, 'integer', 'min:0', 'max:600'],
            'dia_vencimento'     => [$presenca, 'integer', 'min:1', 'max:31'],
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
            'descricao.unique' => 'Você já tem uma dívida com esta descrição.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $enviados = array_map(intval(...), $this->only(['total', 'restante', 'parcelas_restantes']));
            $final    = [...$this->valoresGravados(), ...$enviados];

            if (isset($final['restante'], $final['total']) && $final['restante'] > $final['total']) {
                $validator->errors()->add('restante', 'O restante não pode ser maior que o total.');

                return;
            }

            if (isset($final['restante'], $final['parcelas_restantes']) && ($final['restante'] > 0) !== ($final['parcelas_restantes'] > 0)) {
                $validator->errors()->add('parcelas_restantes', 'O restante e as parcelas restantes não batem: com restante, precisa de parcelas; sem restante, nenhuma parcela.');
            }
        }];
    }

    /** Os dados validados, com o banco já convertido em id. */
    public function dados(): DividaData
    {
        $inteiro = fn (string $campo): ?int => $this->has($campo) ? $this->integer($campo) : null;

        return new DividaData(
            bancoId: $this->has('banco') ? (int) Banco::query()->where('slug', $this->string('banco')->toString())->value('id') : null,
            descricao: $this->has('descricao') ? $this->string('descricao')->trim()->toString() : null,
            total: $inteiro('total'),
            restante: $inteiro('restante'),
            parcela: $inteiro('parcela'),
            parcelasRestantes: $inteiro('parcelas_restantes'),
            diaVencimento: $inteiro('dia_vencimento'),
        );
    }

    protected function usuario(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
