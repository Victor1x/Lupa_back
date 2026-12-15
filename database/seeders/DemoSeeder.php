<?php

namespace Database\Seeders;

use App\Enums\{Meio, Natureza, TipoConta};
use App\Models\{Banco, Cartao, CartaoFinal, Categoria, Conta, Lancamento, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dados de demonstração para desenvolvimento (iguais ao mock do front).
 * Não é chamado pelo DatabaseSeeder: rode com `sail artisan db:seed --class=DemoSeeder`.
 */
final class DemoSeeder extends Seeder
{
    /** @var list<array{banco: string, tipo: TipoConta, saldo: int}> */
    public const array CONTAS = [
        ['banco' => 'nubank',      'tipo' => TipoConta::Corrente, 'saldo' => 412390],
        ['banco' => 'nubank',      'tipo' => TipoConta::Poupanca, 'saldo' => 1250000],
        ['banco' => 'c6',          'tipo' => TipoConta::Corrente, 'saldo' => 98712],
        ['banco' => 'mercadopago', 'tipo' => TipoConta::Corrente, 'saldo' => 23455],
        ['banco' => 'mercadopago', 'tipo' => TipoConta::Poupanca, 'saldo' => 310000],
    ];

    /** @var list<array{banco: string, nome: string, limite: int, dia_fechamento: int, dia_vencimento: int}> */
    public const array CARTOES = [
        ['banco' => 'nubank',      'nome' => 'Nubank Ultravioleta', 'limite' => 900000,  'dia_fechamento' => 28, 'dia_vencimento' => 6],
        ['banco' => 'c6',          'nome' => 'C6 Carbon',           'limite' => 1200000, 'dia_fechamento' => 15, 'dia_vencimento' => 20],
        ['banco' => 'mercadopago', 'nome' => 'Mercado Pago',        'limite' => 500000,  'dia_fechamento' => 3,  'dia_vencimento' => 10],
    ];

    /**
     * Números de cada cartão (`cartao` é o banco do cartão). Todos dividem a fatura e o limite do cartão.
     *
     * @var list<array{cartao: string, final: string, virtual: bool, apelido: ?string}>
     */
    public const array FINAIS = [
        ['cartao' => 'nubank',      'final' => '4821', 'virtual' => false, 'apelido' => null],
        ['cartao' => 'nubank',      'final' => '1234', 'virtual' => true,  'apelido' => 'Compras online'],
        ['cartao' => 'nubank',      'final' => '5678', 'virtual' => true,  'apelido' => 'Uber'],
        ['cartao' => 'c6',          'final' => '7310', 'virtual' => false, 'apelido' => null],
        ['cartao' => 'mercadopago', 'final' => '0954', 'virtual' => false, 'apelido' => null],
    ];

    /**
     * Datas fixas para a verificação dar sempre o mesmo resultado.
     * `cartao` é o banco do cartão usado (só quando meio = cartao).
     *
     * @var list<array{data: string, banco: string, cartao: ?string, meio: Meio, natureza: Natureza, descricao: string, valor: int, categoria?: string, final?: string}>
     */
    public const array LANCAMENTOS = [
        ['data' => '2026-12-05', 'banco' => 'nubank',      'cartao' => 'nubank', 'meio' => Meio::Cartao, 'natureza' => Natureza::Gasto,                  'descricao' => 'Supermercado',     'valor' => 45230, 'categoria' => 'mercado', 'final' => '4821'],
        ['data' => '2026-12-10', 'banco' => 'nubank',      'cartao' => 'nubank', 'meio' => Meio::Cartao, 'natureza' => Natureza::Gasto,                  'descricao' => 'Uber',             'valor' => 3890, 'categoria' => 'transporte', 'final' => '5678'],
        ['data' => '2026-12-12', 'banco' => 'nubank',      'cartao' => 'nubank', 'meio' => Meio::Cartao, 'natureza' => Natureza::Gasto,                  'descricao' => 'Estorno loja',     'valor' => -5000, 'categoria' => 'compras', 'final' => '1234'],
        ['data' => '2026-12-28', 'banco' => 'nubank',      'cartao' => 'nubank', 'meio' => Meio::Cartao, 'natureza' => Natureza::Gasto,                  'descricao' => 'Presente',         'valor' => 15000, 'categoria' => 'compras', 'final' => '1234'],
        ['data' => '2026-11-20', 'banco' => 'c6',          'cartao' => 'c6',     'meio' => Meio::Cartao, 'natureza' => Natureza::Gasto,                  'descricao' => 'Jantar',           'valor' => 12000, 'categoria' => 'restaurantes', 'final' => '7310'],
        ['data' => '2026-12-08', 'banco' => 'c6',          'cartao' => null,     'meio' => Meio::Debito, 'natureza' => Natureza::Gasto,                  'descricao' => 'Farmácia',         'valor' => 8750, 'categoria' => 'saude'],
        ['data' => '2026-12-03', 'banco' => 'mercadopago', 'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::Gasto,                  'descricao' => 'Feira',            'valor' => 6400, 'categoria' => 'mercado'],
        ['data' => '2026-12-05', 'banco' => 'nubank',      'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::Receita,                'descricao' => 'Salário',          'valor' => 905000],
        ['data' => '2026-12-15', 'banco' => 'nubank',      'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::TransferenciaTerceiros, 'descricao' => 'Aluguel',          'valor' => 180000],
        ['data' => '2026-12-20', 'banco' => 'c6',          'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::TransferenciaTerceiros, 'descricao' => 'Pix para mãe',     'valor' => 20000],
        ['data' => '2026-12-06', 'banco' => 'nubank',      'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::EntreContas,            'descricao' => 'Nubank → C6',      'valor' => 50000],
        ['data' => '2026-12-07', 'banco' => 'nubank',      'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::Aplicacao,              'descricao' => 'Caixinha',         'valor' => 100000],
        ['data' => '2026-12-06', 'banco' => 'nubank',      'cartao' => null,     'meio' => Meio::Debito, 'natureza' => Natureza::PagamentoFatura,        'descricao' => 'Fatura Nubank',    'valor' => 60000],
        ['data' => '2026-12-18', 'banco' => 'mercadopago', 'cartao' => null,     'meio' => Meio::Pix,    'natureza' => Natureza::Resgate,                'descricao' => 'Resgate caixinha', 'valor' => 30000],
    ];

    public function run(): void
    {
        $this->call([BancoSeeder::class, CategoriaSeeder::class]);

        $username = Str::lower(trim((string) config('auth.admin.username')));
        $admin    = User::query()->where('username', $username)->first();

        if ($admin === null) {
            $this->command?->warn('Admin não encontrado: rode o AdminSeeder antes. Nenhum dado criado.');

            return;
        }

        $bancos     = Banco::query()->pluck('id', 'slug');
        $categorias = Categoria::query()->pluck('id', 'slug');

        foreach (self::CONTAS as $conta) {
            Conta::query()->updateOrCreate(
                ['user_id' => $admin->id, 'banco_id' => $bancos[$conta['banco']], 'tipo' => $conta['tipo']],
                ['saldo' => $conta['saldo']],
            );
        }

        $cartoes = [];

        foreach (self::CARTOES as $cartao) {
            $cartoes[$cartao['banco']] = Cartao::query()->updateOrCreate(
                ['user_id' => $admin->id, 'banco_id' => $bancos[$cartao['banco']], 'nome' => $cartao['nome']],
                [
                    'limite'         => $cartao['limite'],
                    'dia_fechamento' => $cartao['dia_fechamento'],
                    'dia_vencimento' => $cartao['dia_vencimento'],
                ],
            );
        }

        $finais = [];

        foreach (self::FINAIS as $final) {
            $finais[$final['cartao']][$final['final']] = CartaoFinal::query()->updateOrCreate(
                ['cartao_id' => $cartoes[$final['cartao']]->id, 'final' => $final['final']],
                ['virtual' => $final['virtual'], 'apelido' => $final['apelido']],
            )->id;
        }

        foreach (self::LANCAMENTOS as $lancamento) {
            Lancamento::query()->updateOrCreate(
                ['user_id' => $admin->id, 'descricao' => $lancamento['descricao']],
                [
                    'data'            => $lancamento['data'],
                    'banco_id'        => $bancos[$lancamento['banco']],
                    'cartao_id'       => $lancamento['cartao'] === null ? null : $cartoes[$lancamento['cartao']]->id,
                    'cartao_final_id' => isset($lancamento['final'], $lancamento['cartao'])
                        ? $finais[$lancamento['cartao']][$lancamento['final']] ?? throw new \LogicException("Número {$lancamento['final']} não está em FINAIS.")
                        : null,
                    'categoria_id' => isset($lancamento['categoria']) ? $categorias[$lancamento['categoria']] : null,
                    'meio'         => $lancamento['meio'],
                    'natureza'     => $lancamento['natureza'],
                    'valor'        => $lancamento['valor'],
                ],
            );
        }
    }
}
