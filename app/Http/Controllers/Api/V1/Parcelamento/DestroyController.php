<?php

namespace App\Http\Controllers\Api\V1\Parcelamento;

use App\Actions\Parcelamento\ExcluirParcelamentoAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LancamentoService;
use Illuminate\Http\{Request, Response};

final class DestroyController extends Controller
{
    public function __invoke(Request $request, string $parcelamento, LancamentoService $lancamentos, ExcluirParcelamentoAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->execute($lancamentos->parcelasDoUsuario($user, $parcelamento));

        return response()->noContent();
    }
}
