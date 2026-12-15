<?php

use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Services\PluggyService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Cache, Http};

beforeEach(fn () => Cache::flush());

it('pede a API key uma vez e reusa (cache)', function () {
    pluggyFalsa(['api.pluggy.ai/connect_token' => Http::response(['accessToken' => 'tok'])]);
    $pluggy = app(PluggyService::class);

    $pluggy->connectToken(1);
    $pluggy->connectToken(1);

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.pluggy.ai/auth'
        && $r['clientId'] === 'client-id-de-teste' && $r['clientSecret'] === 'client-secret-de-teste');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/connect_token') && $r->hasHeader('X-API-KEY', 'api-key-de-teste'));
});

it('manda o clientUserId dentro de options e o itemId para reconectar', function () {
    pluggyFalsa(['api.pluggy.ai/connect_token' => Http::response(['accessToken' => 'tok'])]);

    expect(app(PluggyService::class)->connectToken(7, 'item-1'))->toBe('tok');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/connect_token')
        && $r['options'] === ['clientUserId' => '7'] && $r['itemId'] === 'item-1');
});

it('com 401 renova a API key uma vez e tenta de novo', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::sequence()->push([], 401)->push(['id' => 'x'])]);
    Cache::put('pluggy:api_key', 'vencida', now()->addHour());

    expect(app(PluggyService::class)->item('x'))->toBe(['id' => 'x']);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.pluggy.ai/auth');
    expect(Cache::get('pluggy:api_key'))->toBe('api-key-de-teste');
});

it('item que não existe devolve null', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(['message' => 'not found'], 404)]);

    expect(app(PluggyService::class)->item('x'))->toBeNull();
});

it('erro da Pluggy vira PluggyIndisponivelException, sem o secret na mensagem', function (array $resposta) {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response(...$resposta)]);

    try {
        app(PluggyService::class)->sincronizar('x');
        $this->fail('devia lançar');
    } catch (PluggyIndisponivelException $e) {
        expect($e->getMessage())->not->toContain('client-secret-de-teste')->not->toContain('api-key-de-teste');
    }
})->with([
    '500' => [[['message' => 'erro'], 500]],
    '400' => [[['message' => 'erro'], 400]],
]);

it('sem credenciais no .env não chama a Pluggy', function () {
    pluggyFalsa();
    config(['services.pluggy.client_secret' => null]);

    expect(fn () => app(PluggyService::class)->item('x'))->toThrow(PluggyIndisponivelException::class);
    Http::assertNothingSent();
});

it('auth recusada vira PluggyIndisponivelException', function () {
    pluggyFalsa(['api.pluggy.ai/auth' => Http::response(['code' => 'CLIENT_KEYS_UNAUTHORIZED'], 401)]);

    expect(fn () => app(PluggyService::class)->item('x'))->toThrow(PluggyIndisponivelException::class);
});

it('apagar item que já não existe conta como sucesso', function () {
    pluggyFalsa(['api.pluggy.ai/items/*' => Http::response([], 404)]);

    app(PluggyService::class)->apagar('x');

    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/items/x'));
});
