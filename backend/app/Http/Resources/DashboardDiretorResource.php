<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardDiretorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'indicadores' => $this->resource['indicadores'],
            'estagios_por_status' => $this->resource['estagios_por_status'],
            'pendencias' => $this->resource['pendencias'],
            'proximos_vencimentos' => $this->resource['proximos_vencimentos'],
            'atividades_recentes' => $this->resource['atividades_recentes'],
        ];
    }
}
