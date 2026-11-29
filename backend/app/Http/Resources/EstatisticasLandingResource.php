<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EstatisticasLandingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'estagios_vigentes' => $this->resource['estagios_vigentes'],
            'empresas_conveniadas_ativas' => $this->resource['empresas_conveniadas_ativas'],
            'vagas_abertas' => $this->resource['vagas_abertas'],
        ];
    }
}
