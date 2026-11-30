<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssinaturaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'documento_id' => $this->documento_id,
            'user_id' => $this->user_id,
            'usuario_nome' => $this->usuario?->nome,
            'tipo_parte' => $this->tipo_parte,
            'hash_sha256' => $this->hash_sha256,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'assinado_em' => $this->assinado_em?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
