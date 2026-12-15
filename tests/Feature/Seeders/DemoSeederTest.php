<?php

use App\Models\{Conta, User};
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

it('não duplica ao rodar duas vezes', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Conta::query()->count())->toBe(count(DemoSeeder::CONTAS));
});

it('não cria contas quando o admin não existe', function () {
    $this->seed(DemoSeeder::class);

    expect(Conta::query()->count())->toBe(0);
});
