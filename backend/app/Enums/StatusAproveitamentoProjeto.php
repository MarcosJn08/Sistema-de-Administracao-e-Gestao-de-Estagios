<?php

namespace App\Enums;

enum StatusAproveitamentoProjeto: string
{
    case PENDENTE = 'PENDENTE';
    case HOMOLOGADO = 'HOMOLOGADO';
    case INDEFERIDO = 'INDEFERIDO';
}
