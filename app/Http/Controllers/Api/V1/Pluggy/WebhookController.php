<?php

namespace App\Http\Controllers\Api\V1\Pluggy;

use App\Http\Controllers\Controller;
use App\Jobs\SincronizarConexaoJob;
use App\Models\Conexao;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Cache;

/**
 * Recebe os eventos da Pluggy. Não confia no corpo: só usa o `itemId` para achar a conexão,
 * enfileira o job (que busca o item na API) e responde 202 na hora (a Pluggy espera até 10 s).
 */
final class WebhookController extends Controller
{
    /** Header que o painel da Pluggy envia com o segredo combinado. */
    public const string HEADER_DO_SEGREDO = 'X-Webhook-Secret';

    public function __invoke(Request $request): JsonResponse
    {
        if (!$this->segredoConfere($request->header(self::HEADER_DO_SEGREDO))) {
            return response()->json(['message' => 'Não autenticado.'], 401);
        }

        $eventId = $request->input('eventId');
        $itemId  = $request->input('itemId');

        if (is_string($eventId) && $eventId !== '' && !Cache::add("pluggy:evento:{$eventId}", true, now()->addDay())) {
            return response()->json(['message' => 'Evento já recebido.'], 202);
        }

        $conexao = is_string($itemId) ? Conexao::query()->where('pluggy_item_id', strtolower($itemId))->first() : null;

        if ($conexao !== null) {
            SincronizarConexaoJob::dispatch($conexao->id);
        }

        return response()->json(['message' => 'Recebido.'], 202);
    }

    private function segredoConfere(?string $recebido): bool
    {
        $segredo = config('services.pluggy.webhook_secret');

        return is_string($segredo) && $segredo !== '' && is_string($recebido) && hash_equals($segredo, $recebido);
    }
}
