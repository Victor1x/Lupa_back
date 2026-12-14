<?php

use App\Enums\Papel;
use App\Models\User;
use Database\Seeders\AdminSeeder;

it('cria o admin com a config preenchida', function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);

    $this->seed(AdminSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();

    expect($admin->papel)->toBe(Papel::Admin);
});

it('não duplica ao rodar duas vezes', function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);

    $this->seed(AdminSeeder::class);
    $this->seed(AdminSeeder::class);

    expect(User::query()->where('username', 'chefe')->count())->toBe(1);
});

it('não cria nada sem config', function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => null, 'password' => null]]);

    $this->seed(AdminSeeder::class);

    expect(User::query()->count())->toBe(0);
});

it('guarda o username em minúsculo', function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => ' Chefe ', 'password' => senhaValida()]]);

    $this->seed(AdminSeeder::class);

    expect(User::query()->where('username', 'chefe')->exists())->toBeTrue();
});
