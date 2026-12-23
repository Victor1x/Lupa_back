<?php

namespace App\Actions\Pluggy;

use App\Enums\Natureza;
use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\{Cartao, CartaoFinal, Categoria, Conexao, Conta, Fatura, Lancamento};
use App\Services\{ClassificarTransacaoService, FaturaService, PluggyService};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * Importa as transações da Pluggy como lançamentos (12.3), conta por conta e cartão por
 * cartão ligados à conexão (12.2). Idempotente pelo `pluggy_transaction_id`.
 *
 * - 1ª importação: 12 meses; as seguintes relêem os últimos 60 dias.
 * - Lançamento manual igual (mesmo banco/cartão, valor, data ±1 dia) é ligado, não duplicado.
 * - Na atualização, só o que vem do banco muda (valor, data, hora, fatura prevista); descrição,
 *   categoria, natureza e meio ficam como estão (você pode ter corrigido).
 * - Sumiu da janela relida → soft delete marcado `removido_no_banco` (se voltar, é restaurado).
 *   Apagado por você não volta.
 */
final class ImportarLancamentosDaPluggyAction
{
    /** Namespace dos uuids das compras parceladas importadas (uuid v5, determinístico). */
    private const string NAMESPACE_PARCELAMENTO = '6f1c9a52-3b0e-4d7e-9f1a-7c2b8e5d4a10';

    /**
     * Quantos caracteres da descrição entram no uuid da compra parcelada. A Pluggy corta em 17
     * a descrição das parcelas futuras (`PENDING`) e manda completa nas que já caíram (correção 18).
     */
    private const int TAMANHO_DESCRICAO_PARCELAMENTO = 17;

    /** @var array<string, int> slug → id */
    private array $categorias = [];

    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly ClassificarTransacaoService $classificar,
        private readonly FaturaService $faturas,
    ) {
    }

    /**
     * @return array{importados: int, ligados: int, atualizados: int, removidos: int}
     *
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): array
    {
        $this->categorias = Categoria::query()->pluck('id', 'slug')->map(fn ($id): int => (int) $id)->all();
        $inicio           = $this->inicio($conexao);
        $total            = ['importados' => 0, 'ligados' => 0, 'atualizados' => 0, 'removidos' => 0];

        $origens = [
            ...Conta::query()->where('conexao_id', $conexao->id)->whereNotNull('pluggy_account_id')->get()->all(),
            ...Cartao::query()->where('conexao_id', $conexao->id)->whereNotNull('pluggy_account_id')->get()->all(),
        ];

        $vistas = [];

        foreach ($origens as $origem) {
            /** @var Conta|Cartao $origem */
            $transacoes = $this->pluggy->transacoes((string) $origem->pluggy_account_id, $inicio->toDateString());

            $parcial = DB::transaction(fn (): array => $this->importarDaOrigem($conexao, $origem, $transacoes));

            foreach ($parcial['contagem'] as $chave => $quantos) {
                $total[$chave] += $quantos;
            }

            $vistas = [...$vistas, ...$parcial['vistas']];
        }

        // Só depois de ler todas as contas e cartões: uma leitura que falhou no meio lança
        // exceção antes daqui, e nada é apagado por engano.
        $total['removidos'] = DB::transaction(fn (): int => $this->removerOsQueSumiram($conexao, $vistas, $inicio));

        $conexao->update(['lancamentos_importados_em' => now()]);

        return $total;
    }

    /**
     * @param  list<array<string, mixed>>  $transacoes
     * @return array{contagem: array{importados: int, ligados: int, atualizados: int}, vistas: list<string>}
     */
    private function importarDaOrigem(Conexao $conexao, Conta|Cartao $origem, array $transacoes): array
    {
        $cartao   = $origem instanceof Cartao ? $origem : null;
        $vistas   = [];
        $contagem = ['importados' => 0, 'ligados' => 0, 'atualizados' => 0];

        foreach ($transacoes as $transacao) {
            $id           = Str::lower($this->texto($transacao['id'] ?? null));
            $classificada = $this->classificar->classificar($transacao, $cartao !== null);

            if ($id === '' || $classificada === null) {
                continue;
            }

            $vistas[]  = $id;
            $resultado = $this->gravar($conexao, $origem, $cartao, $id, $transacao, $classificada);

            if ($resultado !== null) {
                $contagem[$resultado]++;
            }
        }

        return ['contagem' => $contagem, 'vistas' => $vistas];
    }

    /**
     * @param  array<string, mixed>  $transacao
     * @param  array{natureza: Natureza, meio: \App\Enums\Meio, valor: int, categoria: ?string}  $classificada
     * @return 'importados'|'ligados'|'atualizados'|null
     */
    private function gravar(Conexao $conexao, Conta|Cartao $origem, ?Cartao $cartao, string $id, array $transacao, array $classificada): ?string
    {
        $data    = $this->data($transacao);
        $credito = is_array($transacao['creditCardMetadata'] ?? null) ? $transacao['creditCardMetadata'] : [];
        $doBanco = [
            'valor'           => $classificada['valor'],
            'data'            => $data->toDateString(),
            'hora'            => $this->hora($credito['transactionDateTime'] ?? null),
            'fatura_prevista' => $cartao === null ? null : $this->mes($credito['billForecastDate'] ?? null),
        ];

        $lancamento = Lancamento::withTrashed()->where('pluggy_transaction_id', $id)->first();

        if ($lancamento !== null) {
            if ($lancamento->trashed() && !$lancamento->removido_no_banco) {
                return null;
            }

            if ($lancamento->trashed()) {
                $lancamento->restore();
            }

            // A compra parcelada também é recalculada (correção 18): a releitura junta as parcelas
            // que tinham ficado em outro uuid. A descrição não muda (pode ter sido editada à mão).
            $lancamento->fill([...$doBanco, ...$this->parcelas($cartao, $transacao, $credito), 'removido_no_banco' => false])->save();

            return 'atualizados';
        }

        $manual = $this->manualIgual($conexao, $origem, $cartao, $classificada['valor'], $data);

        if ($manual !== null) {
            $manual->fill([...$doBanco, 'conexao_id' => $conexao->id, 'pluggy_transaction_id' => $id])->save();

            return 'ligados';
        }

        $numero    = $cartao === null ? null : $this->numeroDoCartao($cartao, $credito['cardNumber'] ?? null);
        $categoria = $classificada['categoria'] === null ? null : ($this->categorias[$classificada['categoria']] ?? null);

        // Gasto de um número com categoria entra nela (20); os outros, na que a Pluggy indicou.
        if ($classificada['natureza'] === Natureza::Gasto && $numero?->categoria_id !== null) {
            $categoria = $numero->categoria_id;
        }

        $lancamento = new Lancamento([
            ...$doBanco,
            'user_id'               => $conexao->user_id,
            'banco_id'              => $origem->banco_id,
            'conexao_id'            => $conexao->id,
            'pluggy_transaction_id' => $id,
            'natureza'              => $classificada['natureza'],
            'meio'                  => $classificada['meio'],
            'descricao'             => Str::limit(trim($this->texto($transacao['description'] ?? null)) ?: 'Lançamento do banco', 150, ''),
            'categoria_id'          => $categoria,
            'cartao_id'             => $cartao?->id,
            'cartao_final_id'       => $numero?->id,
            ...$this->parcelas($cartao, $transacao, $credito),
            ...$classificada['natureza'] === Natureza::PagamentoFatura ? $this->faturaPaga($conexao, $data) : [],
        ]);

        $lancamento->save();

        return 'importados';
    }

    /**
     * Lançamento digitado à mão que é o mesmo da transação: mesmo banco (ou cartão), mesmo
     * valor, data com ±1 dia e ainda sem `pluggy_transaction_id`. O mais próximo da data.
     */
    private function manualIgual(Conexao $conexao, Conta|Cartao $origem, ?Cartao $cartao, int $valor, CarbonImmutable $data): ?Lancamento
    {
        return Lancamento::query()
            ->where('user_id', $conexao->user_id)
            ->whereNull('pluggy_transaction_id')
            ->where('valor', $valor)
            ->whereBetween('data', [$data->subDay()->toDateString(), $data->addDay()->toDateString()])
            ->when(
                $cartao !== null,
                fn (Builder $query) => $query->where('cartao_id', $cartao?->id),
                fn (Builder $query) => $query->where('banco_id', $origem->banco_id)->whereNull('cartao_id'),
            )
            ->get()
            ->sortBy(fn (Lancamento $lancamento): int => (int) abs($lancamento->data->diffInDays($data)))
            ->first();
    }

    /**
     * Compra parcelada: parcela N de M, e o mesmo uuid para todas as parcelas da compra
     * (cartão + data da compra + os 17 primeiros caracteres da descrição sem o "N/M" + total de parcelas).
     *
     * @param  array<string, mixed>  $transacao
     * @param  array<array-key, mixed>  $credito
     * @return array{parcelamento?: string, parcela?: int, parcelas?: int}
     */
    private function parcelas(?Cartao $cartao, array $transacao, array $credito): array
    {
        $total   = (int) ($credito['totalInstallments'] ?? 0);
        $parcela = (int) ($credito['installmentNumber'] ?? 0);

        if ($cartao === null || $total < 2 || $parcela < 1) {
            return [];
        }

        $compra    = $this->texto($credito['purchaseDate'] ?? null) ?: $this->data($transacao)->toDateString();
        $descricao = mb_strtolower(trim((string) preg_replace('/\s*\d{1,2}\s*\/\s*\d{1,2}\s*$/', '', $this->texto($transacao['description'] ?? null))));
        $descricao = trim(mb_substr($descricao, 0, self::TAMANHO_DESCRICAO_PARCELAMENTO));
        $nome      = implode('|', [$cartao->id, substr($compra, 0, 10), $descricao, $total]);

        return [
            'parcelamento' => Uuid::uuid5(self::NAMESPACE_PARCELAMENTO, $nome)->toString(),
            'parcela'      => $parcela,
            'parcelas'     => $total,
        ];
    }

    /** Número do cartão usado (4 últimos dígitos); número novo vira número virtual do cartão. */
    private function numeroDoCartao(Cartao $cartao, mixed $numero): ?CartaoFinal
    {
        $digitos = (string) preg_replace('/\D/', '', $this->texto($numero));

        if (strlen($digitos) < 4) {
            return null;
        }

        return $cartao->finais()->firstOrCreate(['final' => substr($digitos, -4)], ['virtual' => true]);
    }

    /**
     * Pagamento de fatura pela conta corrente: a fatura do cartão desta conexão cujo vencimento
     * é o mais próximo da data. O vencimento é o real quando o banco informou a fatura (12.4);
     * senão, o calculado. Sem cartão na conexão (cartão de outro banco): sem fatura ligada.
     *
     * @return array{fatura_cartao_id?: int, fatura_competencia?: string}
     */
    private function faturaPaga(Conexao $conexao, CarbonImmutable $data): array
    {
        $melhor = null;

        foreach (Cartao::query()->where('conexao_id', $conexao->id)->with('faturas')->get() as $cartao) {
            $reais = $cartao->faturas->mapWithKeys(fn (Fatura $fatura): array => [
                $fatura->competencia => CarbonImmutable::parse($fatura->vencimento->toDateString(), (string) config('app.timezone_negocio')),
            ]);

            foreach ([-2, -1, 0, 1] as $deslocamento) {
                $competencia = $data->startOfMonth()->addMonthsNoOverflow($deslocamento)->format('Y-m');
                $vencimento  = $reais->get($competencia) ?? $this->faturas->vencimento($cartao, $competencia);
                $distancia   = abs($vencimento->startOfDay()->diffInDays($data->startOfDay()));

                if ($melhor === null || $distancia < $melhor['distancia']) {
                    $melhor = ['cartao' => $cartao->id, 'competencia' => $competencia, 'distancia' => $distancia];
                }
            }
        }

        return $melhor === null ? [] : ['fatura_cartao_id' => $melhor['cartao'], 'fatura_competencia' => $melhor['competencia']];
    }

    /**
     * Lançamentos da Pluggy desta conexão, dentro da janela relida, que não vieram mais em
     * nenhuma conta ou cartão: o banco apagou. Soft delete marcado `removido_no_banco`.
     *
     * @param list<string> $vistas
     */
    private function removerOsQueSumiram(Conexao $conexao, array $vistas, CarbonImmutable $inicio): int
    {
        $lancamentos = Lancamento::query()
            ->where('conexao_id', $conexao->id)
            ->whereNotNull('pluggy_transaction_id')
            ->where('data', '>=', $inicio->toDateString())
            ->whereNotIn('pluggy_transaction_id', $vistas)
            ->get();

        $lancamentos->each(function (Model $lancamento): void {
            $lancamento->forceFill(['removido_no_banco' => true])->save();
            $lancamento->delete();
        });

        return $lancamentos->count();
    }

    /** 12 meses na 1ª importação; depois, os últimos 60 dias. */
    private function inicio(Conexao $conexao): CarbonImmutable
    {
        $hoje = CarbonImmutable::now((string) config('app.timezone_negocio'))->startOfDay();

        return $conexao->lancamentos_importados_em === null
            ? $hoje->subMonthsNoOverflow((int) config('pluggy.meses_na_primeira_importacao', 12))
            : $hoje->subDays((int) config('pluggy.dias_relidos', 60));
    }

    /**
     * Data da transação no fuso do negócio. A Pluggy manda em UTC; quando vem só a data
     * (meia-noite UTC), ela é o próprio dia: converter jogaria para o dia anterior.
     *
     * @param array<string, mixed> $transacao
     */
    private function data(array $transacao): CarbonImmutable
    {
        $texto = $this->texto($transacao['date'] ?? null);
        $fuso  = (string) config('app.timezone_negocio');

        if (preg_match('/^\d{4}-\d{2}-\d{2}(T00:00:00(\.0+)?Z)?$/', $texto) === 1) {
            return CarbonImmutable::parse(substr($texto, 0, 10), $fuso);
        }

        return CarbonImmutable::parse($texto)->setTimezone($fuso);
    }

    /** Hora da compra (`transactionDateTime`, só Open Finance) no fuso do negócio. */
    private function hora(mixed $dataHora): ?string
    {
        if (!is_string($dataHora) || $dataHora === '') {
            return null;
        }

        return CarbonImmutable::parse($dataHora)->setTimezone((string) config('app.timezone_negocio'))->format('H:i:s');
    }

    /** `YYYY-MM` válido ou null. */
    private function mes(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $texto) === 1 ? $texto : null;
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
