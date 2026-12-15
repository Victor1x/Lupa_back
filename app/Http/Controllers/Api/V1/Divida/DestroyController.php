<?php

namespace App\Http\Controllers\Api\V1\Divida;

use App\Actions\Divida\ExcluirDividaAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DividaService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, int $divida, DividaService $dividas, ExcluirDividaAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($dividas->doUsuario($user, $divida, 'delete'));

        return response()->noContent();
    }
}
