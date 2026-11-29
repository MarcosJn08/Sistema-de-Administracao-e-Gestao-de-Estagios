<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardEmpresaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'vagas_ativas' => $this->resource['vagas_ativas'],
            'candidatos_totais' => $this->resource['candidatos_totais'],
            'candidatos_triagem' => $this->resource['candidatos_triagem'],
            'estagiarios_ativos' => $this->resource['estagiarios_ativos'],
            'indicadores' => $this->resource['indicadores'],
        ];
    }
}
