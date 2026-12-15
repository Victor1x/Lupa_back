<?php

use App\Http\Controllers\Api\V1\{Auth, Banco, Divida, Painel, User};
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
    });
    //======================================================================

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('user', User\ShowController::class)->name('user.show');
        //======================================================================
        Route::get('bancos', Banco\IndexController::class)->name('bancos.index');
        //======================================================================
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
                Route::get('categorias', Painel\CategoriasController::class)->name('categorias');
                Route::get('cartoes', Painel\CartoesController::class)->name('cartoes');
                Route::get('quanto-devo', Painel\QuantoDevoController::class)->name('quanto-devo');
            });
    });

    //======================================================================
});
