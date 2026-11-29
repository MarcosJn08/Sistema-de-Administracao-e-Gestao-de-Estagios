<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VagaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'empresa_id' => $this->empresa_id,
            'curso_id' => $this->curso_id,
            'curso' => $this->curso->nome,
            'titulo' => $this->titulo,
            'area' => $this->area,
            'modalidade' => $this->modalidade,
            'tipo_estagio' => $this->tipo_estagio,
            'localizacao' => $this->localizacao,
            'bolsa' => $this->bolsa,
            'carga_horaria_semanal' => $this->carga_horaria_semanal,
            'horario' => $this->horario,
            'quantidade' => $this->quantidade,
            'curriculo_obrigatorio' => $this->curriculo_obrigatorio,
            'descricao' => $this->descricao,
            'requisitos' => $this->requisitos,
            'beneficios' => $this->beneficios,
            'status' => $this->status->value,
            'publicada' => $this->estaPublicada(),
            'data_publicacao' => $this->data_publicacao?->toIso8601String(),
            'candidaturas' => [
                'total' => (int) $this->candidaturas_count,
                'em_analise' => (int) $this->em_analise_count,
                'aprovados' => (int) $this->aprovados_count,
                'reprovados' => (int) $this->reprovados_count,
            ],
        ];
    }
}
