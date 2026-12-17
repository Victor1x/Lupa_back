<?php

namespace App\Actions\Conexao;

use App\Models\{Banco, Conexao};

/**
 * Troca à mão o banco do Lupa de uma conexão (rota de reserva quando o banco achado pelas
 * contas está errado ou não foi achado). O banco escolhido não é mais recalculado.
 */
final class AtualizarConexaoAction
{
    public function __construct(private readonly TrocarBancoDaConexaoAction $trocarBanco)
    {
    }

    public function execute(Conexao $conexao, Banco $banco): Conexao
    {
        return $this->trocarBanco->execute($conexao, $banco);
    }
}
