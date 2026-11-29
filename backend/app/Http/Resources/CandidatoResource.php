<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidatoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $detalhes = $this->relationLoaded('vaga');

        return [
            'id' => $this->id,
            'nome' => $this->aluno->usuario->nome,
            'curso' => $this->aluno->turma->curso->nome,
            'email' => $this->aluno->usuario->email,
            'status' => $this->status->value,
            'data_candidatura' => $this->data_candidatura->toIso8601String(),
            'matricula' => $this->when($detalhes, fn () => $this->aluno->matricula),
            'turma' => $this->when($detalhes, fn () => $this->aluno->turma->nome),
            'turno' => $this->when($detalhes, fn () => $this->aluno->turma->turno),
            'formacao' => $this->when($detalhes, fn () => FormacaoAlunoResource::dados($this->aluno->usuario, $this->aluno)),
            'telefone' => $this->when($detalhes, fn () => $this->aluno->usuario->perfilAluno?->telefone),
            'foto' => $this->when($detalhes, fn () => $this->aluno->usuario->perfilAluno?->foto),
            'carta_apresentacao' => $this->when($detalhes, fn () => $this->carta_apresentacao),
            'habilidades' => $this->when($detalhes, fn () => $this->habilidades ?? []),
            'resumo' => $this->when($detalhes, fn () => $this->resumo),
            'experiencia' => $this->when($detalhes, fn () => $this->experiencia),
            'curriculo' => $this->when($detalhes, fn () => ArquivoCandidaturaResource::curriculo($this->resource, $request)),
            'anexos' => ArquivoCandidaturaResource::collection($this->whenLoaded('anexos')),
            'vaga' => $this->when($detalhes, fn () => ['id' => $this->vaga->id, 'titulo' => $this->vaga->titulo]),
        ];
    }
}
