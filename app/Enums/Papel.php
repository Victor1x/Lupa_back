<?php

namespace App\Enums;

enum Papel: string
{
    case Admin   = 'admin';
    case Usuario = 'usuario';

    public function label(): string
    {
        return match ($this) {
            self::Admin   => 'Administrador',
            self::Usuario => 'Usuário',
        };
    }
}
