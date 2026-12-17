<?php

namespace App\Http\Controllers\Api\V1\Investimento;

use App\Http\Controllers\Controller;
use App\Http\Requests\Investimento\FiltroInvestimentoRequest;
use App\Http\Resources\InvestimentoResource;
use App\Models\{Investimento, User};
use App\Services\InvestimentoService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /**
     * Os investimentos do usuário, maior saldo primeiro, com os totais calculados no back.
     * Sem nenhum: 200 com `data: []` e totais zerados. Banco que não existe: 404.
     */
    public function __invoke(FiltroInvestimentoRequest $request, InvestimentoService $investimentos): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $tipo = $request->tipo();

        $lista = Investimento::query()
            ->doUsuario($user)
            ->doBanco($request->bancoId())
            ->when($tipo !== null, fn ($query) => $query->where('tipo', $tipo))
            ->whereIn('situacao', $request->situacoes())
            ->with('banco')
            ->orderByDesc('saldo')
            ->orderBy('id')
            ->get();

        return InvestimentoResource::collection($lista)->additional(['totais' => $investimentos->totais($lista)]);
    }
}
