<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardProfessorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'total_discentes_orientados' => $this->resource['total_discentes_orientados'],
            'estagiarios_ativos' => $this->resource['estagiarios_ativos'],
            'pendencias_relatorios' => $this->resource['pendencias_relatorios'],
            'alunos_sem_vinculo' => $this->resource['alunos_sem_vinculo'],
            'indicadores' => $this->resource['indicadores'],
        ];
    }
}
