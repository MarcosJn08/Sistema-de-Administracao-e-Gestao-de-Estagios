<?php

namespace App\Enums;

enum StatusDocumento: string
{
    case PENDENTE = 'PENDENTE';
    case AGUARDANDO_ORIENTADOR = 'AGUARDANDO_ORIENTADOR';
    case EM_ANALISE = 'EM_ANALISE';
    case DEFERIDO = 'DEFERIDO';
    case NECESSITA_AJUSTES = 'NECESSITA_AJUSTES';
    case REJEITADO = 'REJEITADO';
    case EXPIRADO = 'EXPIRADO';
}
