<?php

namespace App\Http\Controllers\Api\V1\Parcelamento;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParcelamentoResource;
use App\Models\User;
use App\Services\LancamentoService;
use Illuminate\Http\Request;

final class ShowController extends Controller
{
    public function __invoke(Request $request, string $parcelamento, LancamentoService $lancamentos): ParcelamentoResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ParcelamentoResource($lancamentos->parcelasDoUsuario($user, $parcelamento));
    }
}
