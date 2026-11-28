<?php

namespace App\Enums;

enum StatusCandidatura: string
{
    case EM_ANALISE = 'em_analise';
    case APROVADO = 'aprovado';
    case REPROVADO = 'reprovado';
}
