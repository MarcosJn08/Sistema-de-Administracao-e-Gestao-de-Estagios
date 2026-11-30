<?php

namespace App\Events;

class CicloDocumentoRegistrado
{
    public function __construct(
        public readonly int $documentoId,
        public readonly int $destinatarioId,
        public readonly string $template,
        public readonly string $categoria,
        public readonly ?string $arquivo,
        public readonly string $data,
        public readonly ?string $motivo = null,
        public readonly ?string $prazo = null,
        public readonly bool $emAnalise = true,
    ) {}
}
