<?php

namespace App\Http\Controllers\Api\V1\Conexao;

use App\Http\Controllers\Controller;
use App\Http\Requests\Conexao\TokenConexaoRequest;
use App\Models\User;
use App\Services\PluggyService;
use Illuminate\Http\JsonResponse;

final class TokenController extends Controller
{
    /** Connect token para o Pluggy Connect (vale 30 minutos). */
    public function __invoke(TokenConexaoRequest $request, PluggyService $pluggy): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $token = $pluggy->connectToken($user->id, $request->conexao()?->pluggy_item_id);

        return response()->json(['data' => [
            'token'     => $token,
            'expira_em' => now()->addMinutes(30)->setTimezone((string) config('app.timezone_negocio'))->toIso8601String(),
        ]]);
    }
}
