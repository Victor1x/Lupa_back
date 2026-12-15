<?php

use App\Models\{Cartao, CartaoFinal, Categoria, Conta, Divida, Lancamento, User};
use Database\Seeders\{AdminSeeder, DemoSeeder};

beforeEach(function () {
    config(['auth.admin' => ['name' => 'Admin', 'username' => 'chefe', 'password' => senhaValida()]]);
});

/** Lançamentos avulsos mais uma linha por parcela das compras parceladas. */
function lancamentosDoDemo(): int
{
    return count(DemoSeeder::LANCAMENTOS) + array_sum(array_column(DemoSeeder::PARCELADOS, 'parcelas'));
}

it('cria a compra parcelada com uma linha por parcela', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $parcelas = User::query()->where('username', 'chefe')->firstOrFail()
        ->lancamentos()->where('descricao', 'Notebook')->orderBy('parcela')->get();

    expect($parcelas)->toHaveCount(3)
        ->and($parcelas->pluck('parcelamento')->unique())->toHaveCount(1)
        ->and($parcelas->pluck('competencia')->all())->toBe(['2027-02', '2027-03', '2027-04'])
        ->and($parcelas->pluck('valor')->all())->toBe([100000, 100000, 100000])
        ->and($parcelas->pluck('parcelas')->unique()->all())->toBe([3]);
});

it('cria as dívidas de demonstração, uma quitada', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();

    expect($admin->dividas()->count())->toBe(2)
        ->and($admin->dividas()->where('restante', '>', 0)->pluck('descricao')->all())->toBe(['Empréstimo pessoal'])
        ->and($admin->dividas()->where('descricao', 'Empréstimo pessoal')->firstOrFail()->banco->slug)->toBe('c6');
});

it('liga o pagamento de fatura de demonstração à fatura que ele paga', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin     = User::query()->where('username', 'chefe')->firstOrFail();
    $pagamento = $admin->lancamentos()->where('descricao', 'Fatura Nubank')->firstOrFail();

    expect($pagamento->faturaCartao?->nome)->toBe('Nubank Ultravioleta')
        ->and($pagamento->fatura_competencia)->toBe('2026-11')
        ->and($pagamento->cartao_id)->toBeNull()
        ->and($pagamento->competencia)->toBe('2026-12');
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
        ->and($admin->lancamentos()->count())->toBe(lancamentosDoDemo())
        ->and($admin->lancamentos()->where('descricao', 'Presente')->value('competencia'))->toBe('2027-01')
        ->and($admin->lancamentos()->where('descricao', 'Jantar')->value('competencia'))->toBe('2026-12');
});

it('grava a categoria só nos gastos de demonstração', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('username', 'chefe')->firstOrFail();

    expect($admin->lancamentos()->where('descricao', 'Supermercado')->firstOrFail()->categoria?->slug)->toBe('mercado')
        ->and($admin->lancamentos()->whereNotNull('categoria_id')->count())->toBe(10)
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
        ->and($admin->lancamentos()->whereNotNull('cartao_final_id')->count())->toBe(8);
});

it('não duplica ao rodar duas vezes', function () {
    $this->seed(AdminSeeder::class);
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Conta::query()->count())->toBe(count(DemoSeeder::CONTAS))
        ->and(Cartao::query()->count())->toBe(count(DemoSeeder::CARTOES))
        ->and(Lancamento::query()->count())->toBe(lancamentosDoDemo())
        ->and(CartaoFinal::query()->count())->toBe(count(DemoSeeder::FINAIS))
        ->and(Divida::query()->count())->toBe(count(DemoSeeder::DIVIDAS));
});

it('não cria contas quando o admin não existe', function () {
    $this->seed(DemoSeeder::class);

    expect(Conta::query()->count())->toBe(0);
});
