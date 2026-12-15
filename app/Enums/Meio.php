<?php

namespace App\Enums;

/**
 * Como o lançamento foi pago. Só Cartao exige cartao_id.
 */
enum Meio: string
{
    case Cartao = 'cartao';
    case Debito = 'debito';
    case Pix    = 'pix';
    case Boleto = 'boleto';
    case Outro  = 'outro';
}
