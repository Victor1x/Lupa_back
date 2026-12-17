<?php

namespace App\Http\Controllers\Api\V1\Investimento;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvestimentoResource;
use App\Models\User;
use App\Services\InvestimentoService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, int $investimento, InvestimentoService $investimentos): InvestimentoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new InvestimentoResource($investimentos->doUsuario($user, $investimento));
    }
}
