<?php

namespace App\Services;

use App\Exceptions\Domain\DividaNaoEncontradaException;
use App\Models\{Divida, User};
use Carbon\CarbonImmutable;

/**
 * Contas das dívidas feitas no back: próximo vencimento e quanto já foi pago.
 */
final class DividaService
{
    /** "Hoje" no fuso do negócio, à meia-noite. */
    public function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.timezone_negocio'))->startOfDay();
    }

    /**
     * A dívida do id, se o usuário puder (`view`, `update` ou `delete` da DividaPolicy).
     * Não existe, foi apagada ou é de outro usuário: 404, sem revelar qual dos casos.
     *
     * @throws DividaNaoEncontradaException
     */
    public function doUsuario(User $user, int $id, string $habilidade): Divida
    {
        $divida = Divida::query()->find($id);

        if ($divida === null || $user->cannot($habilidade, $divida)) {
            throw new DividaNaoEncontradaException();
        }

        return $divida;
    }

    /**
     * Próximo dia de vencimento a partir de hoje, inclusive.
     * Dia que não existe no mês vira o último dia (31 em fevereiro → 28/02).
     */
    public function proximoVencimento(Divida $divida, CarbonImmutable $hoje): CarbonImmutable
    {
        $hoje  = $hoje->startOfDay();
        $nesse = $this->noDia($hoje->startOfMonth(), $divida->dia_vencimento);

        return $nesse->greaterThanOrEqualTo($hoje)
            ? $nesse
            : $this->noDia($hoje->startOfMonth()->addMonthNoOverflow(), $divida->dia_vencimento);
    }

    /** Percentual do total já pago, com uma casa, entre 0 e 100. */
    public function percentualPago(Divida $divida): float
    {
        if ($divida->total <= 0) {
            return 0.0;
        }

        return round(min(100, max(0, ($divida->total - $divida->restante) / $divida->total * 100)), 1);
    }

    private function noDia(CarbonImmutable $mes, int $dia): CarbonImmutable
    {
        return $mes->setDay(min($dia, $mes->daysInMonth));
    }
}
