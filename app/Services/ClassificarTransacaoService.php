<?php

namespace App\Services;

use App\Enums\{Meio, Natureza};
use Illuminate\Support\Str;

/**
 * Transforma uma transação da Pluggy em natureza, meio, valor (centavos, com o sinal do Lupa)
 * e categoria. Devolve null para o que não vira lançamento: agendamento da conta corrente
 * ainda não pago e o pagamento da fatura do lado do cartão (já entra pela conta corrente).
 */
final class ClassificarTransacaoService
{
    /**
     * @param  array<string, mixed>  $transacao
     * @return array{natureza: Natureza, meio: Meio, valor: int, categoria: ?string}|null
     */
    public function classificar(array $transacao, bool $doCartao): ?array
    {
        $valor = $this->centavos($transacao['amountInAccountCurrency'] ?? $transacao['amount'] ?? 0);

        return $doCartao ? $this->doCartao($transacao, $valor) : $this->daConta($transacao, $valor);
    }

    /**
     * Cartão: valor positivo é compra; negativo é estorno/cashback (gasto negativo) ou o
     * pagamento da fatura (ignorado). O C6 manda o pagamento sem marca da Pluggy, só com
     * "pagamento" na descrição (correção 21).
     *
     * @param  array<string, mixed>  $transacao
     * @return array{natureza: Natureza, meio: Meio, valor: int, categoria: ?string}|null
     */
    private function doCartao(array $transacao, int $valor): ?array
    {
        if ($valor === 0) {
            return null;
        }

        if ($valor < 0 && ($this->ehPagamentoDeFatura($transacao) || self::descricaoDePagamento($this->texto($transacao['description'] ?? null)))) {
            return null;
        }

        return [
            'natureza'  => Natureza::Gasto,
            'meio'      => Meio::Cartao,
            'valor'     => $valor,
            'categoria' => $this->categoria($transacao),
        ];
    }

    /**
     * Conta corrente/poupança: `CREDIT` entrou, `DEBIT` saiu. Agendamento (`PENDING`) só
     * entra quando for pago (`POSTED`).
     *
     * @param  array<string, mixed>  $transacao
     * @return array{natureza: Natureza, meio: Meio, valor: int, categoria: ?string}|null
     */
    private function daConta(array $transacao, int $valor): ?array
    {
        if (($transacao['status'] ?? 'POSTED') === 'PENDING' || $valor === 0) {
            return null;
        }

        $entrou   = ($transacao['type'] ?? ($valor > 0 ? 'CREDIT' : 'DEBIT')) === 'CREDIT';
        $operacao = $this->texto($transacao['operationType'] ?? null);

        $natureza = match (true) {
            $this->mesmaPessoa($transacao) || $operacao === 'TRANSFERENCIA_MESMA_INSTITUICAO'
                || $this->temCategoria($transacao, 'entre_contas') => Natureza::EntreContas,
            $entrou && ($operacao === 'RESGATE_APLIC_FINANCEIRA'
                || $this->temCategoria($transacao, 'investimentos')) => Natureza::Resgate,
            $entrou                                                  => Natureza::Receita,
            $this->temCategoria($transacao, 'investimentos')         => Natureza::Aplicacao,
            $this->ehPagamentoDeFatura($transacao)                   => Natureza::PagamentoFatura,
            default                                                  => Natureza::Gasto,
        };

        return [
            'natureza'  => $natureza,
            'meio'      => $this->meio($transacao),
            'valor'     => abs($valor),
            'categoria' => $natureza === Natureza::Gasto ? $this->categoria($transacao) : null,
        ];
    }

    /** @param array<string, mixed> $transacao */
    private function meio(array $transacao): Meio
    {
        $pagamento = is_array($transacao['paymentData'] ?? null) ? $transacao['paymentData'] : [];
        $forma     = $this->texto($pagamento['paymentMethod'] ?? null) ?: $this->texto($transacao['operationType'] ?? null);

        return match ($forma) {
            'PIX'    => Meio::Pix,
            'BOLETO' => Meio::Boleto,
            'CARTAO' => Meio::Debito,
            default  => Meio::Outro,
        };
    }

    /**
     * Slug da categoria do Lupa pela tabela de-para (`config/pluggy.php`); sem categoria da
     * Pluggy → null ("Sem categoria").
     *
     * @param array<string, mixed> $transacao
     */
    private function categoria(array $transacao): ?string
    {
        $nome = mb_strtolower(trim($this->texto($transacao['category'] ?? null)));

        if ($nome === '') {
            return null;
        }

        /** @var array<string, list<string>> $tabela */
        $tabela = config('pluggy.categorias', []);

        foreach ($tabela as $slug => $nomes) {
            if (in_array($nome, array_map('mb_strtolower', $nomes), true)) {
                return $slug;
            }
        }

        return (string) config('pluggy.categoria_padrao', 'outros');
    }

    /**
     * Descrição de pagamento da fatura num lançamento negativo do cartão: tem "pagamento", sem
     * diferenciar maiúsculas nem acentos. Usada também pela migration da correção 21.
     */
    public static function descricaoDePagamento(string $descricao): bool
    {
        return Str::contains(Str::lower(Str::ascii($descricao)), 'pagamento');
    }

    /** @param array<string, mixed> $transacao */
    private function ehPagamentoDeFatura(array $transacao): bool
    {
        return $this->texto($transacao['operationType'] ?? null) === 'PAGAMENTO_FATURA'
            || $this->temCategoria($transacao, 'pagamento_fatura');
    }

    /** @param array<string, mixed> $transacao */
    private function temCategoria(array $transacao, string $grupo): bool
    {
        /** @var list<string> $nomes */
        $nomes = config("pluggy.naturezas.{$grupo}", []);
        $nome  = mb_strtolower(trim($this->texto($transacao['category'] ?? null)));

        return $nome !== '' && in_array($nome, array_map('mb_strtolower', $nomes), true);
    }

    /**
     * Pagador e recebedor com o mesmo CPF/CNPJ: dinheiro da própria pessoa mudando de conta.
     *
     * @param array<string, mixed> $transacao
     */
    private function mesmaPessoa(array $transacao): bool
    {
        $pagamento = is_array($transacao['paymentData'] ?? null) ? $transacao['paymentData'] : [];
        $documento = function (mixed $parte): string {
            $doc = is_array($parte) && is_array($parte['documentNumber'] ?? null) ? $parte['documentNumber']['value'] ?? '' : '';

            return (string) preg_replace('/\D/', '', $this->texto($doc));
        };

        $pagador = $documento($pagamento['payer'] ?? null);

        return $pagador !== '' && $pagador === $documento($pagamento['receiver'] ?? null);
    }

    /** A Pluggy manda reais com casas decimais; o Lupa guarda centavos. */
    private function centavos(mixed $valor): int
    {
        return is_numeric($valor) ? (int) round((float) $valor * 100) : 0;
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
