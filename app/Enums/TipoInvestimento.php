<?php

namespace App\Enums;

/** Classe do investimento no Lupa, traduzida do `type` da Pluggy (12.6). */
enum TipoInvestimento: string
{
    case RendaFixa   = 'renda_fixa';
    case Fundo       = 'fundo';
    case Acao        = 'acao';
    case Etf         = 'etf';
    case Coe         = 'coe';
    case Previdencia = 'previdencia';
    case Outro       = 'outro';

    /** Tipo do Lupa a partir do `type` da Pluggy; desconhecido → outro. */
    public static function daPluggy(string $tipo): self
    {
        return match ($tipo) {
            'FIXED_INCOME' => self::RendaFixa,
            'MUTUAL_FUND'  => self::Fundo,
            'EQUITY'       => self::Acao,
            'ETF'          => self::Etf,
            'COE'          => self::Coe,
            'SECURITY'     => self::Previdencia,
            default        => self::Outro,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::RendaFixa   => 'Renda fixa',
            self::Fundo       => 'Fundos',
            self::Acao        => 'Ações',
            self::Etf         => 'ETF',
            self::Coe         => 'COE',
            self::Previdencia => 'Previdência',
            self::Outro       => 'Outros',
        };
    }
}
