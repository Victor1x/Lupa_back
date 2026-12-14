<?php

use App\Models\Banco;
use Database\Seeders\BancoSeeder;

it('cria os bancos iniciais', function () {
    $this->seed(BancoSeeder::class);

    expect(Banco::query()->orderBy('slug')->pluck('slug')->all())
        ->toBe(['c6', 'mercadopago', 'nubank']);
});

it('não duplica ao rodar duas vezes', function () {
    $this->seed(BancoSeeder::class);
    $this->seed(BancoSeeder::class);

    expect(Banco::query()->count())->toBe(count(BancoSeeder::BANCOS));
});

it('atualiza nome e cor de um banco que já existe', function () {
    Banco::factory()->create(['slug' => 'nubank', 'nome' => 'Antigo', 'cor' => '#000000']);

    $this->seed(BancoSeeder::class);

    $nubank = Banco::query()->where('slug', 'nubank')->firstOrFail();

    expect($nubank->nome)->toBe('Nubank')
        ->and($nubank->cor)->toBe('#820ad1');
});

it('usa cores em hexadecimal #rrggbb', function () {
    foreach (BancoSeeder::BANCOS as $banco) {
        expect($banco['cor'])->toMatch('/^#[0-9a-f]{6}$/i');
    }
});

it('usa slugs só com letras minúsculas, números e hífen', function () {
    foreach (BancoSeeder::BANCOS as $banco) {
        expect($banco['slug'])->toMatch('/^[a-z0-9-]+$/')
            ->and(strlen($banco['slug']))->toBeLessThanOrEqual(40);
    }
});
