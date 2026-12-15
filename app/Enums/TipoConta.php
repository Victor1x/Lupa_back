<?php

namespace App\Enums;

/**
 * Tipos de conta bancária. A ordem dos cases é a ordem em que aparecem nas respostas da API.
 */
enum TipoConta: string
{
    case Corrente = 'corrente';
    case Poupanca = 'poupanca';

    public function label(): string
    {
        return match ($this) {
            self::Corrente => 'Conta corrente',
            self::Poupanca => 'Poupança',
        };
    }
}
