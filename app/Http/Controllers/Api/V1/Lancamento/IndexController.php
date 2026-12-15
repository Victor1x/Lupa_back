<?php

namespace App\Http\Controllers\Api\V1\Lancamento;

use App\Actions\Lancamento\ListarLancamentosAction;
use App\DTOs\Lancamento\FiltroLancamentosData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lancamento\FiltroLancamentosRequest;
use App\Http\Resources\LancamentoResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /** Lista paginada dos lançamentos do usuário. Sem nenhum: 200 com `data: []`. */
    public function __invoke(FiltroLancamentosRequest $request, ListarLancamentosAction $action): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return LancamentoResource::collection($action->execute($user, new FiltroLancamentosData(
            mes: $request->mes(),
            bancoId: $request->bancoId(),
            natureza: $request->natureza(),
            cartaoId: $request->cartaoId(),
            categoria: $request->categoria(),
            busca: $request->busca(),
            porPagina: $request->porPagina(),
        )));
    }
}
