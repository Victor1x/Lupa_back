<?php

namespace App\Http\Controllers\Api\V1\Divida;

use App\Http\Controllers\Controller;
use App\Http\Resources\DividaResource;
use App\Models\User;
use App\Services\DividaService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $divida, DividaService $dividas): DividaResource
    {
        /** @var User $user */
        $user = $request->user();

        return new DividaResource($dividas->doUsuario($user, $divida, 'view'));
    }
}
