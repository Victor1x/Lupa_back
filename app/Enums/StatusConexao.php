<?php

namespace App\Enums;

/** Status do item na Pluggy. */
enum StatusConexao: string
{
    case Atualizando       = 'UPDATING';
    case Atualizada        = 'UPDATED';
    case ErroDeLogin       = 'LOGIN_ERROR';
    case Desatualizada     = 'OUTDATED';
    case AguardandoUsuario = 'WAITING_USER_INPUT';

    public function label(): string
    {
        return match ($this) {
            self::Atualizando       => 'Atualizando',
            self::Atualizada        => 'Atualizada',
            self::ErroDeLogin       => 'Erro de login',
            self::Desatualizada     => 'Desatualizada',
            self::AguardandoUsuario => 'Aguardando você',
        };
    }

    /** Só a pessoa resolve (reconectando): não adianta pedir sincronização. */
    public function precisaReconectar(): bool
    {
        return $this === self::ErroDeLogin || $this === self::AguardandoUsuario;
    }

    /** Status desconhecido vindo da Pluggy vira "Desatualizada". */
    public static function daPluggy(?string $status): self
    {
        return self::tryFrom((string) $status) ?? self::Desatualizada;
    }
}
