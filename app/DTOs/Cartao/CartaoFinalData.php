<?php

namespace App\DTOs\Cartao;

/** Um número do cartão (físico ou virtual). No PATCH, só os campos enviados entram. */
final readonly class CartaoFinalData
{
    public function __construct(
        public ?string $final,
        public ?bool $virtual,
        public ?string $apelido,
        public bool $apelidoEnviado,
        public ?int $categoriaId = null,
        public bool $categoriaEnviada = false,
    ) {
    }

    /** @return array{final?: string, virtual?: bool, apelido?: ?string, categoria_id?: ?int} */
    public function preenchidos(): array
    {
        $colunas = [];

        if ($this->final !== null) {
            $colunas['final'] = $this->final;
        }

        if ($this->virtual !== null) {
            $colunas['virtual'] = $this->virtual;
        }

        if ($this->apelidoEnviado) {
            $colunas['apelido'] = $this->apelido;
        }

        if ($this->categoriaEnviada) {
            $colunas['categoria_id'] = $this->categoriaId;
        }

        return $colunas;
    }
}
