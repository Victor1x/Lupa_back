<?php

namespace App\Enums;

/**
 * Situação de uma fatura olhando para "hoje".
 * Só `Paga` sai do "quanto devo"; as outras ainda têm algo a pagar.
 */
enum SituacaoFatura: string
{
    case Paga     = 'paga';
    case Atrasada = 'atrasada';
    case Fechada  = 'fechada';
    case Aberta   = 'aberta';
    case Futura   = 'futura';
}
