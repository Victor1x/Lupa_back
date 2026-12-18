<?php

namespace App\Http\Requests\Painel;

/**
 * Filtro dos parcelamentos (nota 17): banco + mês opcional. Diferente das outras rotas do painel,
 * "sem mês" aqui tem sentido próprio (as compras em andamento), por isso existe `mesEscolhido()`.
 */
class FiltroParcelamentosRequest extends FiltroPainelRequest
{
    /** Mês pedido em `?mes=`, ou null quando não veio (lista as compras em andamento). */
    public function mesEscolhido(): ?string
    {
        $mes = $this->validated('mes');

        return is_string($mes) ? $mes : null;
    }
}
