<?php

namespace App\Http\Controllers\Api\V1\Conta;

use App\Enums\TipoConta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Painel\FiltroBancoRequest;
use App\Http\Resources\ContaResource;
use App\Models\{Conta, User};
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class IndexController extends Controller
{
    /**
     * As contas do usuário, pelo nome do banco e depois pelo tipo (corrente antes de poupança).
     * Sem nenhuma: 200 com `data: []`. Filtro `banco` inexistente: 404.
     */
    public function __invoke(FiltroBancoRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user  = $request->user();
        $ordem = array_map(fn (TipoConta $tipo): string => $tipo->value, TipoConta::cases());

        $contas = Conta::query()
            ->doUsuario($user)
            ->doBanco($request->bancoId())
            ->with('banco')
            ->get()
            ->sortBy([
                fn (Conta $a, Conta $b): int => strcmp($a->banco->nome, $b->banco->nome),
                fn (Conta $a, Conta $b): int => array_search($a->tipo->value, $ordem, true) <=> array_search($b->tipo->value, $ordem, true),
            ])
            ->values();

        return ContaResource::collection($contas);
    }
}
