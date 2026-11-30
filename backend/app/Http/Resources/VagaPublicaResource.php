<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VagaPublicaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'empresa' => $this->empresa->nome_fantasia ?: $this->empresa->razao_social,
            'curso_id' => $this->curso_id,
            'curso' => $this->curso->nome,
            'status' => $this->status->value,
            'inscricoes_abertas' => true, // O recurso público recebe apenas vagas do escopo publicadas().
            'area' => $this->area,
            'modalidade' => $this->modalidade,
            'tipo_estagio' => $this->tipo_estagio,
            'localizacao' => $this->localizacao,
            'bolsa' => $this->bolsa,
            'carga_horaria_semanal' => $this->carga_horaria_semanal,
            'horario' => $this->horario,
            'vagas_disponiveis' => $this->lugaresDisponiveis(),
            'quantidade' => $this->quantidade,
            'curriculo_obrigatorio' => $this->curriculo_obrigatorio,
            'descricao' => $this->descricao,
            'requisitos' => $this->requisitos,
            'beneficios' => $this->beneficios,
            'data_publicacao' => $this->data_publicacao?->toIso8601String(),
        ];
    }
}
