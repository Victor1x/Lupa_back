<?php

use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\{Exceptions, Middleware};
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [ForceJsonResponse::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Projeto API-only: todo erro (inclusive 404 de rota inexistente) sai em JSON.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);

        // Estas duas mensagens o Laravel escreve direto no código (não vêm de lang/): traduzidas aqui.
        $exceptions->render(fn (AuthenticationException $e): JsonResponse => response()->json(
            ['message' => 'Não autenticado.'],
            401,
        ));

        $exceptions->render(fn (ThrottleRequestsException $e): JsonResponse => response()->json(
            ['message' => 'Muitas requisições. Tente de novo em instantes.'],
            429,
            $e->getHeaders(),
        ));
    })->create();
