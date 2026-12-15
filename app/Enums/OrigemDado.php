<?php

namespace App\Enums;

/** De onde veio uma conta ou um cartão. */
enum OrigemDado: string
{
    case Manual = 'manual';
    case Pluggy = 'pluggy';

    public static function do(?string $pluggyAccountId): self
    {
        return $pluggyAccountId === null ? self::Manual : self::Pluggy;
    }
}
