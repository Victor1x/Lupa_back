<?php

namespace App\Http\Requests\Conta;

use App\DTOs\Conta\ContaData;
use App\Models\{Conta, User};
use App\Services\ContaService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O PATCH só muda o saldo: banco e tipo não mudam (decisão 2). Conta da Pluggy: o saldo vem
 * do banco e também é recusado (12.2).
 */
final class AtualizarContaRequest extends FormRequest
{
    private ?Conta $conta = null;

    public function authorize(): bool
    {
        return true;
    }

    /** Busca a conta antes de validar: de outro usuário, apagada ou inexistente → 404. */
    protected function prepareForValidation(): void
    {
        /** @var User $user */
        $user        = $this->user();
        $this->conta = app(ContaService::class)->doUsuario($user, (int) $this->route('conta'), 'update');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'banco' => ['prohibited'],
            'tipo'  => ['prohibited'],
            'saldo' => $this->conta?->daPluggy()
                ? ['prohibited']
                : ['required', 'integer', 'min:-' . CriarContaRequest::LIMITE_SALDO, 'max:' . CriarContaRequest::LIMITE_SALDO],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'banco.prohibited' => 'O banco da conta não muda: para trocar, apague e cadastre outra.',
            'tipo.prohibited'  => 'O tipo da conta não muda: para trocar, apague e cadastre outra.',
            'saldo.prohibited' => 'O saldo vem do banco: atualize pela conexão.',
        ];
    }

    public function conta(): Conta
    {
        return $this->conta ?? throw new \LogicException('A conta só existe depois da validação.');
    }

    public function dados(): ContaData
    {
        return new ContaData(bancoId: null, tipo: null, saldo: $this->integer('saldo'));
    }
}
