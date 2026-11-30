<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmpresaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'razao_social' => $this->razao_social,
            'nome_fantasia' => $this->nome_fantasia,
            'cnpj_cpf' => $this->cnpj,
            'ramo_atividade' => $this->ramo_atividade,
            'representante_legal' => $this->representante_legal,
            'cpf_representante' => $this->when($request->user()?->id === $this->user_id && $this->user_id !== null, $this->cpf_representante),
            'email' => $this->user?->email,
            'telefone' => $this->telefone,
            'endereco' => $this->endereco_completo,
            'numero' => $this->numero,
            'bairro' => $this->bairro,
            'cidade' => $this->cidade,
            'estado' => $this->estado,
            'cep' => $this->cep,
            'convenio' => $this->convenio === null ? null : [
                'id' => $this->convenio->id,
                'status' => $this->convenio->statusEfetivo()->value,
                'data_vencimento' => $this->convenio->data_vencimento?->toDateString(),
            ],
            'criado_em' => $this->created_at?->toIso8601String(),
        ];
    }
}
