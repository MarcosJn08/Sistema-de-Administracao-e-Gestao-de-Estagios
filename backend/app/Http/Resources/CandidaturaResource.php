<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidaturaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'data_candidatura' => $this->data_candidatura->toIso8601String(),
            'carta_apresentacao' => $this->carta_apresentacao,
            'formacao' => FormacaoAlunoResource::dados($request->user(), $this->aluno),
            'habilidades' => $this->habilidades ?? [],
            'resumo' => $this->resumo,
            'experiencia' => $this->experiencia,
            'curriculo' => ArquivoCandidaturaResource::curriculo($this->resource, $request),
            'anexos' => ArquivoCandidaturaResource::collection($this->whenLoaded('anexos')),
            'vaga' => [
                'id' => $this->vaga->id,
                'titulo' => $this->vaga->titulo,
                'empresa' => $this->vaga->empresa->nome_fantasia ?: $this->vaga->empresa->razao_social,
                'curso' => $this->vaga->curso->nome,
                'publicada' => $this->vaga->estaPublicada(),
            ],
        ];
    }
}
