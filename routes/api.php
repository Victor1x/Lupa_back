<?php

use App\Http\Controllers\Api\V1\{Auth, Banco, Cartao, CartaoFinal, Categoria, Conexao, Conta, Divida, Investimento, Lancamento, Painel, Parcelamento, Perfil, Pluggy, Usuario};
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function () {
    //======================================================================
    Route::prefix('auth')->name('auth.')->group(function () {
        //======================================================================
        Route::post('login', Auth\LoginController::class)
            ->middleware('throttle:5,1')
            ->name('login');
        //======================================================================
        Route::post('cadastro', Auth\CadastroController::class)
            ->middleware(['auth:sanctum', 'throttle:api'])
            ->name('cadastro');
        //======================================================================
        Route::post('logout', Auth\LogoutController::class)
            ->middleware(['auth:sanctum', 'throttle:api'])
            ->name('logout');
    });
    //======================================================================

    // Pluggy: público, protegido pelo segredo no header (o controller confere).
    Route::post('pluggy/webhook', Pluggy\WebhookController::class)->name('pluggy.webhook');
    //======================================================================

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::prefix('perfil')->name('perfil.')->group(function () {
            Route::get('', Perfil\ShowController::class)->name('show');
            Route::patch('senha', Perfil\SenhaController::class)->middleware('throttle:senha')->name('senha');
        });
        //======================================================================
        Route::prefix('usuarios')->name('usuarios.')->group(function () {
            Route::get('', Usuario\IndexController::class)->name('index');
            Route::get('{usuario}', Usuario\ShowController::class)->whereNumber('usuario')->name('show');
            Route::patch('{usuario}', Usuario\UpdateController::class)->whereNumber('usuario')->name('update');
        });
        //======================================================================
        Route::get('bancos', Banco\IndexController::class)->name('bancos.index');
        //======================================================================
        Route::get('categorias', Categoria\IndexController::class)->name('categorias.index');
        Route::prefix('cartoes')->name('cartoes.')->group(function () {
            Route::get('', Cartao\IndexController::class)->name('index');
            Route::post('', Cartao\StoreController::class)->name('store');
            Route::get('{cartao}', Cartao\ShowController::class)->whereNumber('cartao')->name('show');
            Route::patch('{cartao}', Cartao\UpdateController::class)->whereNumber('cartao')->name('update');
            Route::delete('{cartao}', Cartao\DestroyController::class)->whereNumber('cartao')->name('destroy');
            Route::get('{cartao}/fatura', Cartao\FaturaController::class)->whereNumber('cartao')->name('fatura');
            Route::post('{cartao}/finais', CartaoFinal\StoreController::class)->whereNumber('cartao')->name('finais.store');
            Route::patch('{cartao}/finais/{final}', CartaoFinal\UpdateController::class)->whereNumber(['cartao', 'final'])->name('finais.update');
            Route::delete('{cartao}/finais/{final}', CartaoFinal\DestroyController::class)->whereNumber(['cartao', 'final'])->name('finais.destroy');
        });
        //======================================================================
        Route::prefix('lancamentos')->name('lancamentos.')->group(function () {
            Route::get('', Lancamento\IndexController::class)->name('index');
            Route::post('', Lancamento\StoreController::class)->name('store');
            Route::get('{lancamento}', Lancamento\ShowController::class)->whereNumber('lancamento')->name('show');
            Route::patch('{lancamento}', Lancamento\UpdateController::class)->whereNumber('lancamento')->name('update');
            Route::delete('{lancamento}', Lancamento\DestroyController::class)->whereNumber('lancamento')->name('destroy');
        });
        //======================================================================
        Route::prefix('parcelamentos')->name('parcelamentos.')->group(function () {
            Route::get('{parcelamento}', Parcelamento\ShowController::class)->whereUuid('parcelamento')->name('show');
            Route::patch('{parcelamento}', Parcelamento\UpdateController::class)->whereUuid('parcelamento')->name('update');
            Route::delete('{parcelamento}', Parcelamento\DestroyController::class)->whereUuid('parcelamento')->name('destroy');
        });
        //======================================================================
        Route::prefix('conexoes')->name('conexoes.')->group(function () {
            Route::post('token', Conexao\TokenController::class)->name('token');
            Route::get('', Conexao\IndexController::class)->name('index');
            Route::post('', Conexao\StoreController::class)->name('store');
            Route::get('{conexao}', Conexao\ShowController::class)->whereNumber('conexao')->name('show');
            Route::post('{conexao}/sincronizar', Conexao\SincronizarController::class)
                ->whereNumber('conexao')
                ->middleware('throttle:sincronizar')
                ->name('sincronizar');
            Route::patch('{conexao}', Conexao\UpdateController::class)->whereNumber('conexao')->name('update');
            Route::delete('{conexao}', Conexao\DestroyController::class)->whereNumber('conexao')->name('destroy');
        });
        //======================================================================
        Route::prefix('investimentos')->name('investimentos.')->group(function () {
            Route::get('', Investimento\IndexController::class)->name('index');
            Route::get('{investimento}', Investimento\ShowController::class)->whereNumber('investimento')->name('show');
        });
        //======================================================================
        Route::prefix('contas')->name('contas.')->group(function () {
            Route::get('', Conta\IndexController::class)->name('index');
            Route::post('', Conta\StoreController::class)->name('store');
            Route::get('{conta}', Conta\ShowController::class)->whereNumber('conta')->name('show');
            Route::patch('{conta}', Conta\UpdateController::class)->whereNumber('conta')->name('update');
            Route::delete('{conta}', Conta\DestroyController::class)->whereNumber('conta')->name('destroy');
        });
        Route::prefix('dividas')->name('dividas.')->group(function () {
            Route::get('', Divida\IndexController::class)->name('index');
            Route::post('', Divida\StoreController::class)->name('store');
            Route::get('{divida}', Divida\ShowController::class)->whereNumber('divida')->name('show');
            Route::patch('{divida}', Divida\UpdateController::class)->whereNumber('divida')->name('update');
            Route::delete('{divida}', Divida\DestroyController::class)->whereNumber('divida')->name('destroy');
        });
        //======================================================================
        Route::prefix('painel')->name('painel.')
            ->withoutMiddleware('throttle:api')
            ->middleware('throttle:painel')
            ->group(function () {
                Route::get('saldos', Painel\SaldosController::class)->name('saldos');
                Route::get('resumo', Painel\ResumoController::class)->name('resumo');
                Route::get('gastos-mensais', Painel\GastosMensaisController::class)->name('gastos-mensais');
                Route::get('gastos-diarios', Painel\GastosDiariosController::class)->name('gastos-diarios');
                Route::get('gastos-do-dia', Painel\GastosDoDiaController::class)->name('gastos-do-dia');
                Route::get('categorias', Painel\CategoriasController::class)->name('categorias');
                Route::get('cartoes', Painel\CartoesController::class)->name('cartoes');
                Route::get('quanto-devo', Painel\QuantoDevoController::class)->name('quanto-devo');
                Route::get('parcelamentos', Painel\ParcelamentosController::class)->name('parcelamentos');
            });
    });

    //======================================================================
});
