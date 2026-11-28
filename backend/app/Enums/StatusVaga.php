<?php

namespace App\Enums;

enum StatusVaga: string
{
    case RASCUNHO = 'rascunho';
    case ATIVA = 'ativa';
    case PAUSADA = 'pausada';
    case ENCERRADA = 'encerrada';

    public function permite(self $destino): bool
    {
        return in_array($destino, match ($this) {
            self::RASCUNHO => [self::ATIVA, self::ENCERRADA],
            self::ATIVA => [self::PAUSADA, self::ENCERRADA],
            self::PAUSADA => [self::ATIVA, self::ENCERRADA],
            self::ENCERRADA => [],
        }, true);
    }
}
