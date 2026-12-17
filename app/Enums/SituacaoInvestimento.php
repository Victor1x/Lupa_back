<?php

namespace App\Enums;

/** Situação do investimento, a partir do `status` da Pluggy (12.6). */
enum SituacaoInvestimento: string
{
    case Ativo     = 'ativo';
    case Pendente  = 'pendente';
    case Resgatado = 'resgatado';

    /** `ACTIVE` → ativo, `PENDING` → pendente, `TOTAL_WITHDRAWAL` → resgatado; vazio → ativo. */
    public static function daPluggy(?string $status): self
    {
        return match ($status) {
            'PENDING'          => self::Pendente,
            'TOTAL_WITHDRAWAL' => self::Resgatado,
            default            => self::Ativo,
        };
    }
}
