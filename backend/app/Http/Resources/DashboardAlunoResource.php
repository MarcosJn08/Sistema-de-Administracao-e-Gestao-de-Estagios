<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardAlunoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'estagio_ativo' => $this->resource['estagio_ativo'],
            'progresso_horas' => $this->resource['progresso_horas'],
            'pendencias_envio' => $this->resource['pendencias_envio'],
            'candidaturas_andamento' => $this->resource['candidaturas_andamento'],
            'indicadores' => $this->resource['indicadores'],
        ];
    }
}
