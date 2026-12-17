<?php

namespace App\Services;

use App\Exceptions\Domain\PluggyIndisponivelException;
use Illuminate\Http\Client\{ConnectionException, PendingRequest, Response};
use Illuminate\Support\Facades\{Cache, Http, Log};
use JsonSerializable;
use stdClass;

/**
 * Cliente da API da Pluggy, com o Http do Laravel (sem SDK).
 * O client secret e a API key nunca saem daqui: não vão para log, exceção nem resposta.
 */
final class PluggyService
{
    /** A API key vale 2 horas; guardamos por 1h50. */
    private const int MINUTOS_DA_API_KEY = 110;

    private const string CHAVE_DO_CACHE = 'pluggy:api_key';

    /**
     * Token para o Pluggy Connect (vale 30 minutos). Com `itemId`, reconecta uma conexão existente.
     *
     * @throws PluggyIndisponivelException
     */
    public function connectToken(int $userId, ?string $itemId = null): string
    {
        $corpo = ['options' => ['clientUserId' => (string) $userId]];

        if ($itemId !== null) {
            $corpo['itemId'] = $itemId;
        }

        return (string) $this->enviar('post', '/connect_token', $corpo)->json('accessToken');
    }

    /**
     * O item (conexão) na Pluggy, ou null se ele não existe mais.
     *
     * @return array<string, mixed>|null
     *
     * @throws PluggyIndisponivelException
     */
    public function item(string $itemId): ?array
    {
        $resposta = $this->enviar('get', "/items/{$itemId}", aceitar404: true);

        if ($resposta->notFound()) {
            return null;
        }

        /** @var array<string, mixed> */
        return $resposta->json();
    }

    /**
     * Todas as contas do item (corrente, poupança e cartões), página a página (até 500 por página).
     *
     * @return list<array<string, mixed>>
     *
     * @throws PluggyIndisponivelException
     */
    public function contas(string $itemId): array
    {
        $contas = [];
        $pagina = 1;

        do {
            $resposta = $this->enviar('get', '/accounts?' . http_build_query(['itemId' => $itemId, 'page' => $pagina, 'pageSize' => 500]));
            $lista    = $resposta->json('results');

            foreach (is_array($lista) ? $lista : [] as $conta) {
                if (is_array($conta)) {
                    /** @var array<string, mixed> $conta */
                    $contas[] = $conta;
                }
            }

            $totalDePaginas = (int) $resposta->json('totalPages', 1);
            $pagina++;
        } while ($pagina <= $totalDePaginas);

        return $contas;
    }

    /**
     * As transações de uma conta (ou cartão) a partir de `dataInicial`, seguindo o cursor
     * (`next`) até o fim; 500 por página.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PluggyIndisponivelException
     */
    public function transacoes(string $accountId, string $dataInicial): array
    {
        $transacoes = [];
        $consulta   = '?' . http_build_query(['accountId' => $accountId, 'dateFrom' => $dataInicial]);

        do {
            $resposta = $this->enviar('get', '/v2/transactions' . $consulta);
            $lista    = $resposta->json('results');

            foreach (is_array($lista) ? $lista : [] as $transacao) {
                if (is_array($transacao)) {
                    /** @var array<string, mixed> $transacao */
                    $transacoes[] = $transacao;
                }
            }

            $proxima  = $resposta->json('next');
            $consulta = is_string($proxima) && $proxima !== '' ? $proxima : null;
        } while ($consulta !== null);

        return $transacoes;
    }

    /**
     * As faturas fechadas de um cartão (12.4), página a página.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PluggyIndisponivelException
     */
    public function faturas(string $accountId): array
    {
        return $this->paginado('/bills', ['accountId' => $accountId]);
    }

    /**
     * Os empréstimos e financiamentos da conexão (12.4), página a página.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PluggyIndisponivelException
     */
    public function emprestimos(string $itemId): array
    {
        return $this->paginado('/loans', ['itemId' => $itemId]);
    }

    /**
     * Todos os investimentos do item (`GET /investments`, 12.6), página a página.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PluggyIndisponivelException
     */
    public function investimentos(string $itemId): array
    {
        return $this->paginado('/investments', ['itemId' => $itemId]);
    }

    /**
     * Lê todas as páginas de uma lista da Pluggy (`results`, `totalPages`). 404 vira lista vazia.
     *
     * @param  array<string, string>  $filtros
     * @return list<array<string, mixed>>
     *
     * @throws PluggyIndisponivelException
     */
    private function paginado(string $caminho, array $filtros): array
    {
        $itens  = [];
        $pagina = 1;

        do {
            // 404: a conta ou o item não tem esse produto (ou não existe mais). Lista vazia, sem
            // derrubar a sincronização inteira.
            $resposta = $this->enviar('get', $caminho . '?' . http_build_query([...$filtros, 'page' => $pagina, 'pageSize' => 500]), aceitar404: true);

            if ($resposta->notFound()) {
                return [];
            }

            $lista = $resposta->json('results');

            foreach (is_array($lista) ? $lista : [] as $item) {
                if (is_array($item)) {
                    /** @var array<string, mixed> $item */
                    $itens[] = $item;
                }
            }

            $totalDePaginas = (int) $resposta->json('totalPages', 1);
            $pagina++;
        } while ($pagina <= $totalDePaginas);

        return $itens;
    }

    /**
     * Pede uma sincronização do item (a Pluggy aceita 20 por minuto, por IP).
     *
     * @throws PluggyIndisponivelException
     */
    public function sincronizar(string $itemId): void
    {
        // A Pluggy exige um objeto JSON (`{}`); um array PHP vazio sairia como lista (`[]`) e
        // seria recusado com 400 INVALID_PARAMETERS (12.7).
        $this->enviar('patch', "/items/{$itemId}", new class () implements JsonSerializable {
            public function jsonSerialize(): stdClass
            {
                return new stdClass();
            }
        });
    }

    /**
     * Apaga o item na Pluggy (revoga o acesso ao banco). Já apagado conta como sucesso.
     *
     * @throws PluggyIndisponivelException
     */
    public function apagar(string $itemId): void
    {
        $this->enviar('delete', "/items/{$itemId}", aceitar404: true);
    }

    /**
     * @param  array<string, mixed>|JsonSerializable|null  $corpo
     *
     * @throws PluggyIndisponivelException
     */
    private function enviar(string $metodo, string $caminho, array|JsonSerializable|null $corpo = null, bool $aceitar404 = false): Response
    {
        $resposta = $this->chamar($metodo, $caminho, $corpo, $this->apiKey());

        if ($resposta->unauthorized()) {
            Cache::forget(self::CHAVE_DO_CACHE);
            $resposta = $this->chamar($metodo, $caminho, $corpo, $this->apiKey());
        }

        if ($resposta->successful() || ($aceitar404 && $resposta->notFound())) {
            return $resposta;
        }

        $codigo = $resposta->json('codeDescription');
        $codigo = is_string($codigo) ? $codigo : null;

        // Só o caminho, o status e o que a Pluggy respondeu: nunca a chave nem as credenciais.
        Log::warning('A Pluggy recusou o pedido.', [
            'metodo'   => strtoupper($metodo),
            'caminho'  => strtok($caminho, '?'),
            'status'   => $resposta->status(),
            'codigo'   => $codigo,
            'mensagem' => is_string($resposta->json('message')) ? $resposta->json('message') : null,
        ]);

        throw new PluggyIndisponivelException($codigo);
    }

    /**
     * @param  array<string, mixed>|JsonSerializable|null  $corpo
     *
     * @throws PluggyIndisponivelException
     */
    private function chamar(string $metodo, string $caminho, array|JsonSerializable|null $corpo, string $apiKey): Response
    {
        try {
            $pedido = $this->http()->withHeaders(['X-API-KEY' => $apiKey]);

            return $corpo === null ? $pedido->{$metodo}($caminho) : $pedido->{$metodo}($caminho, $corpo);
        } catch (ConnectionException) {
            throw new PluggyIndisponivelException();
        }
    }

    /** @throws PluggyIndisponivelException */
    private function apiKey(): string
    {
        $apiKey = Cache::get(self::CHAVE_DO_CACHE);

        if (is_string($apiKey) && $apiKey !== '') {
            return $apiKey;
        }

        $clientId     = config('services.pluggy.client_id');
        $clientSecret = config('services.pluggy.client_secret');

        if (!is_string($clientId) || $clientId === '' || !is_string($clientSecret) || $clientSecret === '') {
            throw new PluggyIndisponivelException();
        }

        try {
            $resposta = $this->http()->post('/auth', ['clientId' => $clientId, 'clientSecret' => $clientSecret]);
        } catch (ConnectionException) {
            throw new PluggyIndisponivelException();
        }

        $apiKey = $resposta->json('apiKey');

        if (!$resposta->successful() || !is_string($apiKey) || $apiKey === '') {
            throw new PluggyIndisponivelException();
        }

        Cache::put(self::CHAVE_DO_CACHE, $apiKey, now()->addMinutes(self::MINUTOS_DA_API_KEY));

        return $apiKey;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) config('services.pluggy.url'))
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }
}
