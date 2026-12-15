<?php

use App\Models\{Cartao, CartaoFinal, Categoria, Conta, Lancamento, User};
use Database\Seeders\{AdminSeeder, DemoSeeder};

beforeEach(function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
});

it('cria as contas de demonstração do admin', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();

    expect($admin->contas()->count())->toBe(count(DemoSeeder::CONTAS))
        ->and((int) $admin->contas()->sum('saldo'))->toBe(2094557);
});

it('cria os cartões e os lançamentos de demonstração do admin', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();

    expect($admin->cartoes()->count())->toBe(count(DemoSeeder::CARTOES))
        ->and($admin->lancamentos()->count())->toBe(count(DemoSeeder::LANCAMENTOS))
        ->and($admin->lancamentos()->where('descricao', 'Presente')->value('competencia'))->toBe('2027-01')
        ->and($admin->lancamentos()->where('descricao', 'Jantar')->value('competencia'))->toBe('2026-12');
});

it('grava a categoria só nos gastos de demonstração', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();

    expect($admin->lancamentos()->where('descricao', 'Supermercado')->firstOrFail()->categoria?->slug)->toBe('mercado')
        ->and($admin->lancamentos()->whereNotNull('categoria_id')->count())->toBe(7)
        ->and($admin->lancamentos()->where('natureza', '!=', 'gasto')->whereNotNull('categoria_id')->count())->toBe(0)
        ->and(Categoria::query()->count())->toBe(10);
});

it('grava os números dos cartões e liga as compras a eles', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();
    $uber  = $admin->lancamentos()->where('descricao', 'Uber')->firstOrFail();

    expect(CartaoFinal::query()->count())->toBe(count(DemoSeeder::FINAIS))
        ->and($uber->cartaoFinal?->final)->toBe('5678')
        ->and($uber->cartaoFinal?->virtual)->toBeTrue()
        ->and($admin->lancamentos()->whereNotNull('cartao_final_id')->count())->toBe(5);
});

it('não duplica ao rodar duas vezes', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Conta::query()->count())->toBe(count(DemoSeeder::CONTAS))
        ->and(Cartao::query()->count())->toBe(count(DemoSeeder::CARTOES))
        ->and(Lancamento::query()->count())->toBe(count(DemoSeeder::LANCAMENTOS))
        ->and(CartaoFinal::query()->count())->toBe(count(DemoSeeder::FINAIS));
});

it('não cria contas quando o admin não existe', function () {
    $this->seed(DemoSeeder::class);

    expect(Conta::query()->count())->toBe(0);
});
