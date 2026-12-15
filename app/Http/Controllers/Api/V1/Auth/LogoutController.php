<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\RealizarLogoutAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\{Request, Response};

final class LogoutController extends Controller
{
    public function __invoke(Request $request, RealizarLogoutAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($user->currentAccessToken());

        return response()->noContent();
    }
}
