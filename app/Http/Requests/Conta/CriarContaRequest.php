<?php

namespace App\Http\Requests\Conta;

use App\DTOs\Conta\ContaData;
use App\Enums\TipoConta;
use App\Models\{Banco, Conta, User};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CriarContaRequest extends FormRequest
{
    /** Saldo entre −R$ 10 milhões e R$ 10 milhões, em centavos (decisão 6). */
    public const int LIMITE_SALDO = Conta::LIMITE_SALDO;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'banco' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'exists:bancos,slug'],
            'tipo'  => [
                'required', Rule::enum(TipoConta::class),
                Rule::unique('contas', 'tipo')
                    ->where('user_id', $user->id)
                    ->where('banco_id', $this->bancoId())
                    ->whereNull('deleted_at'),
            ],
            'saldo' => ['required', 'integer', 'min:-' . self::LIMITE_SALDO, 'max:' . self::LIMITE_SALDO],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $tipo = TipoConta::tryFrom((string) $this->input('tipo'));

        return [
            'tipo.unique' => $tipo === TipoConta::Poupanca
                ? 'Você já tem uma poupança neste banco.'
                : 'Você já tem uma conta corrente neste banco.',
        ];
    }

    public function dados(): ContaData
    {
        return new ContaData(
            bancoId: $this->bancoId(),
            tipo: $this->enum('tipo', TipoConta::class),
            saldo: $this->integer('saldo'),
        );
    }

    private function bancoId(): ?int
    {
        $id = Banco::query()->where('slug', (string) $this->input('banco'))->value('id');

        return $id === null ? null : (int) $id;
    }
}
