<?php

namespace App\Http\Resources;

use App\Models\DocumentoEmpresa;
use App\Models\HistoricoConvenio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConvenioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $empresa = $this->empresa;

        return [
            'id' => $this->id,
            'numero_processo' => $this->numero_processo,
            'data_inicio' => $this->data_inicio?->toDateString(),
            'data_vencimento' => $this->data_vencimento?->toDateString(),
            'status' => $this->statusEfetivo()->value,
            'homologado_por' => $this->homologado_por,
            'homologado_em' => $this->homologado_em?->toIso8601String(),
            'submetido_em' => $this->created_at?->toIso8601String(),
            'empresa' => [
                'id' => $empresa->id,
                'razao_social' => $empresa->razao_social,
                'nome_fantasia' => $empresa->nome_fantasia,
                'tipo' => $empresa->tipo,
                'cnpj_cpf' => $empresa->cnpj,
                'representante_legal' => $empresa->representante_legal,
                ...($empresa->relationLoaded('user') ? [
                    'email' => $empresa->user?->email,
                    'telefone' => $empresa->telefone,
                    'endereco' => $empresa->endereco_completo,
                    'cidade' => $empresa->cidade,
                    'estado' => $empresa->estado,
                    'cep' => $empresa->cep,
                    'ramo_atividade' => $empresa->ramo_atividade,
                ] : []),
            ],
            'documentos' => $this->when($empresa->relationLoaded('documentosCadastro'), fn () => $empresa->documentosCadastro
                ->unique(fn (DocumentoEmpresa $doc) => in_array($doc->tipo, ['solicitacao_direcao', 'salubridade_direcao'], true) ? $doc->tipo : $doc->id)
                ->values()
                ->map(fn (DocumentoEmpresa $doc) => [
                    'id' => $doc->id,
                    'tipo' => $doc->tipo,
                    'nome' => $doc->nomeDownload(),
                    'mime' => $doc->mime,
                    'tamanho' => $doc->tamanho,
                    'enviado_em' => $doc->created_at?->toIso8601String(),
                ])),
            'historico' => $this->whenLoaded('historico', fn () => $this->historico->map(fn (HistoricoConvenio $registro) => [
                'id' => $registro->id,
                'acao' => $registro->acao,
                'status_anterior' => $registro->status_anterior,
                'status_novo' => $registro->status_novo,
                'itens_pendencia' => $registro->itens_pendencia,
                'parecer' => $registro->parecer,
                'dados' => $registro->dados,
                'documento_id' => $registro->documento_id,
                'registrado_em' => $registro->created_at?->toIso8601String(),
            ])),
        ];
    }
}
