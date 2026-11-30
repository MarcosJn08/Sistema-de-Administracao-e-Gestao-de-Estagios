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
            'data_inicio_prevista' => $this->data_inicio_prevista?->format('Y-m-d'),
            'data_termino_prevista' => $this->data_termino_prevista?->format('Y-m-d'),
            'carga_horaria_diaria' => $this->carga_horaria_diaria,
            'meta_horas_tce' => $this->meta_horas_tce,
            'modalidade_estagio' => $this->modalidade_estagio,
            'supervisor_empresa_id' => $this->supervisor_empresa_id,
            'supervisor' => $this->supervisor ? $this->supervisor->only(['nome', 'cargo', 'formacao', 'telefone', 'email']) : null,
            'quantidade' => $this->quantidade,
            'curriculo_obrigatorio' => $this->curriculo_obrigatorio,
            'descricao' => $this->descricao,
            'atividades_principais' => $this->atividades_principais,
            'numero_apolice' => $this->numero_apolice,
            'nome_seguradora' => $this->nome_seguradora,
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
