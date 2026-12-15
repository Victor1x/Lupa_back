<?php

namespace App\Enums;

/**
 * O que é o lançamento. Decide em qual KPI do painel ele entra.
 */
enum Natureza: string
{
    case Gasto                  = 'gasto';
    case Receita                = 'receita';
    case TransferenciaTerceiros = 'transferencia_terceiros';
    case EntreContas            = 'entre_contas';
    case Aplicacao              = 'aplicacao';
    case PagamentoFatura        = 'pagamento_fatura';
    case Resgate                = 'resgate';

    /** Dinheiro que continua seu: entre as próprias contas ou aplicado. */
    public function ehGuardado(): bool
    {
        return match ($this) {
            self::EntreContas, self::Aplicacao => true,
            default                            => false,
        };
    }
}
