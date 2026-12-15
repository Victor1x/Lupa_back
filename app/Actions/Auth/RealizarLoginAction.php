<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\{CredenciaisData, TokenData};
use App\Exceptions\Domain\CredenciaisInvalidasException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

final class RealizarLoginAction
{
    public function execute(CredenciaisData $data): TokenData
    {
        $usuario = User::query()->where('username', $data->username)->first();

        if (!$usuario || !Hash::check($data->password, $usuario->password) || !$usuario->estaAtivo()) {
            throw new CredenciaisInvalidasException();
        }

        $expiraEm = now()->addMinutes((int) config('sanctum.expiration'));
        $token    = $usuario->createToken($data->deviceName, ['*'], $expiraEm);

        return new TokenData($usuario, $token->plainTextToken, $expiraEm);
    }
}
