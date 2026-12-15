<?php

use App\Exceptions\Domain\DividaInvalidaException;
use App\Models\{Banco, Divida, User};

it('grava uma dívida válida e liga ao usuário e ao banco', function () {
    $usuario = User::factory()->create();
    $banco   = Banco::factory()->create();
    $divida  = Divida::factory()->for($usuario)->doBanco($banco)->create();

    expect($usuario->dividas()->pluck('id')->all())->toBe([$divida->id])
        ->and($banco->dividas()->pluck('id')->all())->toBe([$divida->id])
        ->and($divida->restante)->toBe(700000);
});

it('grava a dívida quitada', function () {
    expect(Divida::factory()->quitada()->create()->restante)->toBe(0);
});

it('recusa dívida com dados que não batem', function (array $dados, string $mensagem) {
    expect(fn () => Divida::factory()->create($dados))
        ->toThrow(DividaInvalidaException::class, $mensagem);
})->with([
    'total zero'                 => [['total' => 0, 'restante' => 0, 'parcelas_restantes' => 0], 'O total e a parcela da dívida devem ser maiores que zero.'],
    'parcela zero'               => [['parcela' => 0], 'O total e a parcela da dívida devem ser maiores que zero.'],
    'restante maior que o total' => [['restante' => 1300000], 'O restante da dívida deve ficar entre zero e o total.'],
    'dia 32'                     => [['dia_vencimento' => 32], 'O dia de vencimento deve ser de 1 a 31.'],
    'dia 0'                      => [['dia_vencimento' => 0], 'O dia de vencimento deve ser de 1 a 31.'],
    'restante sem parcelas'      => [['parcelas_restantes' => 0], 'O restante e as parcelas restantes da dívida não batem.'],
    'parcelas sem restante'      => [['restante' => 0, 'parcelas_restantes' => 3], 'O restante e as parcelas restantes da dívida não batem.'],
]);

it('não grava a dívida recusada', function () {
    try {
        Divida::factory()->create(['dia_vencimento' => 40]);
    } catch (DividaInvalidaException) {
    }

    expect(Divida::query()->count())->toBe(0);
});

it('responde 422 com o código do erro', function () {
    $resposta = (new DividaInvalidaException('O dia de vencimento deve ser de 1 a 31.'))->render();

    expect($resposta->getStatusCode())->toBe(422)
        ->and($resposta->getData(true))->toBe(['message' => 'O dia de vencimento deve ser de 1 a 31.', 'code' => 'DIVIDA_INVALIDA']);
});
