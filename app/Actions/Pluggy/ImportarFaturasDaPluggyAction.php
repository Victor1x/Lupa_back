<?php

namespace App\Actions\Pluggy;

use App\Exceptions\Domain\PluggyIndisponivelException;
use App\Models\{Cartao, Conexao, Fatura};
use App\Services\{CompetenciaService, PluggyService};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importa as faturas fechadas dos cartões ligados à conexão (12.4).
 *
 * - Uma fatura por cartão e mês (`competencia` = mês do fechamento); idempotente pelo id.
 * - Duas no mesmo mês: fica a de vencimento mais recente.
 * - Os dias de fechamento e vencimento do cartão passam a ser os da fatura mais recente
 *   (decisão 3); mudou o fechamento → recalcula o mês das compras.
 * - Fatura que sumiu da Pluggy é mantida (decisão 4).
 */
final class ImportarFaturasDaPluggyAction
{
    public function __construct(
        private readonly PluggyService $pluggy,
        private readonly CompetenciaService $competencias,
    ) {
    }

    /**
     * @return array{faturas: int, recalculados: int}
     *
     * @throws PluggyIndisponivelException
     */
    public function execute(Conexao $conexao): array
    {
        $total = ['faturas' => 0, 'recalculados' => 0];

        $cartoes = Cartao::query()->where('conexao_id', $conexao->id)->whereNotNull('pluggy_account_id')->get();

        foreach ($cartoes as $cartao) {
            $faturas = $this->pluggy->faturas((string) $cartao->pluggy_account_id);

            $parcial = DB::transaction(fn (): array => $this->importarDoCartao($cartao, $faturas));

            $total['faturas'] += $parcial['faturas'];
            $total['recalculados'] += $parcial['recalculados'];
        }

        return $total;
    }

    /**
     * @param  list<array<string, mixed>>  $faturas
     * @return array{faturas: int, recalculados: int}
     */
    private function importarDoCartao(Cartao $cartao, array $faturas): array
    {
        $gravadas = 0;
        $desde    = null;

        foreach ($faturas as $fatura) {
            $id         = Str::lower($this->texto($fatura['id'] ?? null));
            $vencimento = $this->data($fatura['dueDate'] ?? null);

            if ($id === '' || $vencimento === null) {
                continue;
            }

            $fechamento  = $this->data($fatura['billClosingDate'] ?? null);
            $competencia = $fechamento?->format('Y-m') ?? $this->competenciaPeloVencimento($cartao, $vencimento);

            $outraDoMes = Fatura::query()
                ->where('cartao_id', $cartao->id)
                ->where('competencia', $competencia)
                ->where('pluggy_bill_id', '!=', $id)
                ->first();

            if ($outraDoMes !== null) {
                if ($outraDoMes->vencimento->greaterThanOrEqualTo($vencimento)) {
                    continue;
                }

                $desde = $this->menorInicio($desde, $outraDoMes->fechamento?->toDateString());
                $outraDoMes->delete();
            }

            $gravada = Fatura::query()->updateOrCreate(['pluggy_bill_id' => $id], [
                'cartao_id'   => $cartao->id,
                'competencia' => $competencia,
                'fechamento'  => $fechamento?->toDateString(),
                'vencimento'  => $vencimento->toDateString(),
                'total'       => $this->centavos($fatura['totalAmount'] ?? 0),
                'minimo'      => $this->centavos($fatura['minimumPaymentAmount'] ?? 0),
                'encargos'    => $this->soma($fatura['financeCharges'] ?? null),
                'pago'        => $this->soma($fatura['payments'] ?? null),
            ]);
            $gravadas++;

            if ($gravada->wasRecentlyCreated || $gravada->wasChanged('fechamento')) {
                $desde = $this->menorInicio($desde, $fechamento?->toDateString());
            }
        }

        return ['faturas' => $gravadas, 'recalculados' => $this->ajustarDias($cartao, $desde)];
    }

    /**
     * A fatura nova (ou com outro fechamento) muda o mês das compras do período dela e da
     * seguinte: o recálculo começa dois meses antes do fechamento (correção 19).
     */
    private function menorInicio(?string $atual, ?string $fechamento): ?string
    {
        if ($fechamento === null) {
            return $atual;
        }

        $inicio = CarbonImmutable::parse($fechamento)->subMonthsNoOverflow(2)->toDateString();

        return $atual === null ? $inicio : min($atual, $inicio);
    }

    /**
     * Dias do cartão pela fatura mais recente: fechamento (quando o banco manda) e vencimento.
     * Recalcula as compras a partir de `$desde` (faturas novas) ou do mês anterior (outro dia de
     * fechamento). Devolve quantos lançamentos mudaram de mês.
     */
    private function ajustarDias(Cartao $cartao, ?string $desde): int
    {
        $ultima = Fatura::query()->where('cartao_id', $cartao->id)->orderByDesc('vencimento')->first();

        if ($ultima === null) {
            return $desde === null ? 0 : $this->competencias->recalcularDesde($cartao, $desde);
        }

        $fechamento = $ultima->fechamento?->day;
        $vencimento = $ultima->vencimento->day;

        if ($fechamento !== null) {
            $cartao->dia_fechamento      = $fechamento;
            $cartao->fechamento_do_banco = true;
        }

        if ($vencimento !== $cartao->dia_fechamento) {
            $cartao->dia_vencimento      = $vencimento;
            $cartao->vencimento_do_banco = true;
        }

        $mudouFechamento = $cartao->isDirty('dia_fechamento');
        $cartao->save();

        $inicios = array_filter([$desde, $mudouFechamento ? $this->competencias->inicioDoRecalculo() : null]);

        return $inicios === [] ? 0 : $this->competencias->recalcularDesde($cartao, min($inicios));
    }

    /**
     * Sem a data de fechamento: o mês da fatura é o do vencimento, ou o anterior quando o
     * cartão vence no mês seguinte ao fechamento (vencimento ≤ fechamento).
     */
    private function competenciaPeloVencimento(Cartao $cartao, CarbonImmutable $vencimento): string
    {
        return $cartao->dia_vencimento <= $cartao->dia_fechamento
            ? $vencimento->startOfMonth()->subMonthNoOverflow()->format('Y-m')
            : $vencimento->format('Y-m');
    }

    /** Soma, em centavos, do `amount` de uma lista (encargos ou pagamentos). */
    private function soma(mixed $lista): int
    {
        $total = 0;

        foreach (is_array($lista) ? $lista : [] as $item) {
            $total += is_array($item) ? $this->centavos($item['amount'] ?? 0) : 0;
        }

        return $total;
    }

    /** A Pluggy manda reais com casas decimais; o Lupa guarda centavos (nunca negativos aqui). */
    private function centavos(mixed $valor): int
    {
        return is_numeric($valor) ? max(0, (int) round((float) $valor * 100)) : 0;
    }

    /** Só o dia (`YYYY-MM-DD`) no fuso do negócio: a Pluggy manda meia-noite UTC. */
    private function data(mixed $valor): ?CarbonImmutable
    {
        $texto = $this->texto($valor);

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $texto) !== 1) {
            return null;
        }

        return CarbonImmutable::parse(substr($texto, 0, 10), (string) config('app.timezone_negocio'));
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
