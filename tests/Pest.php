<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function tokenDeUsuario(?User $user = null): string
{
    return ($user ?? User::factory()->create())->createToken('teste')->plainTextToken;
}

function senhaValida(): string
{
    return 'Senha-Forte-De-Teste-2026!Abcdef';
}

/**
 * Pluggy falsa para os testes: credenciais de mentira no config e `Http::fake()` com a API key.
 * Nenhum teste fala com a Pluggy de verdade.
 *
 * @param  array<string, mixed>  $respostas  rotas extras (`api.pluggy.ai/...` => resposta)
 */
function pluggyFalsa(array $respostas = []): void
{
    config([
        'services.pluggy.url'            => 'https://api.pluggy.ai',
        'services.pluggy.client_id'      => 'client-id-de-teste',
        'services.pluggy.client_secret'  => 'client-secret-de-teste',
        'services.pluggy.webhook_secret' => 'segredo-do-webhook-de-teste',
    ]);

    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Http::fake([
        'api.pluggy.ai/auth' => Illuminate\Support\Facades\Http::response(['apiKey' => 'api-key-de-teste']),
        ...$respostas,
    ]);
}

/**
 * Um item da Pluggy como a API devolve (só os campos que o Lupa usa).
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function itemDaPluggy(string $id, int $userId, array $extra = []): array
{
    return array_replace_recursive([
        'id'              => $id,
        'connector'       => ['id' => 2, 'name' => 'Pluggy Bank'],
        'status'          => 'UPDATED',
        'executionStatus' => 'SUCCESS',
        'error'           => null,
        'clientUserId'    => (string) $userId,
        'lastUpdatedAt'   => '2026-12-15T12:00:00.000Z',
        'nextAutoSyncAt'  => '2026-12-16T12:00:00.000Z',
    ], $extra);
}

/**
 * Uma conta da Pluggy como `GET /accounts` devolve (valores em reais, como no sandbox).
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function contaDaPluggy(string $subtipo, array $extra = []): array
{
    $cartao = $subtipo === 'CREDIT_CARD';

    return array_replace_recursive([
        'id'            => (string) Illuminate\Support\Str::uuid(),
        'type'          => $cartao ? 'CREDIT' : 'BANK',
        'subtype'       => $subtipo,
        'name'          => $cartao ? 'Mastercard Black' : 'Conta Corrente',
        'marketingName' => $cartao ? 'Cartão Black' : 'GOLD Conta Corrente',
        'number'        => $cartao ? 'xxxx8670' : '0001/12345-0',
        'balance'       => $cartao ? 1500.25 : 21544.6,
        'currencyCode'  => 'BRL',
        'creditData'    => $cartao ? [
            'creditLimit'      => 3000.0,
            'balanceCloseDate' => '2026-12-03',
            'balanceDueDate'   => '2026-12-12',
        ] : null,
    ], $extra);
}

/**
 * `GET /accounts` falso, numa página só.
 *
 * @param  list<array<string, mixed>>  $contas
 */
function contasFalsas(array $contas): Illuminate\Http\Client\Response|GuzzleHttp\Promise\PromiseInterface
{
    return Illuminate\Support\Facades\Http::response(['results' => $contas, 'page' => 1, 'total' => count($contas), 'totalPages' => 1]);
}

/**
 * Uma transação da Pluggy como o `/v2/transactions` devolve (12.3).
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function transacaoDaPluggy(array $extra = []): array
{
    return array_replace_recursive([
        'id'                 => (string) Illuminate\Support\Str::uuid(),
        'description'        => 'Supermercado Bom Preço',
        'currencyCode'       => 'BRL',
        'amount'             => 75.5,
        'date'               => '2026-12-10T00:00:00.000Z',
        'type'               => 'DEBIT',
        'status'             => 'POSTED',
        'category'           => 'Groceries',
        'operationType'      => null,
        'paymentData'        => null,
        'creditCardMetadata' => null,
    ], $extra);
}

/**
 * Resposta do `/v2/transactions`: uma página, com o cursor da próxima (ou null).
 *
 * @param list<array<string, mixed>> $transacoes
 */
function transacoesFalsas(array $transacoes, ?string $proxima = null): Illuminate\Http\Client\Response|GuzzleHttp\Promise\PromiseInterface
{
    return Illuminate\Support\Facades\Http::response(['results' => $transacoes, 'next' => $proxima]);
}
