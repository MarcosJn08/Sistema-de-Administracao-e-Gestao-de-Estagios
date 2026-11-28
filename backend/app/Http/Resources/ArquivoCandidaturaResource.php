<?php

namespace App\Http\Resources;

use App\Models\Candidatura;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ArquivoCandidaturaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'tamanho' => $this->tamanho,
            'tipo' => $this->mime,
            'url' => route(self::prefixo($request).'.anexos.download', [
                'candidatura' => $this->candidatura_id, 'anexo' => $this->id,
            ], absolute: false),
        ];
    }

    public static function curriculo(Candidatura $candidatura, Request $request): ?array
    {
        if ($candidatura->curriculo_path === null) {
            return null;
        }

        return [
            'id' => 'curriculo',
            'nome' => 'curriculo.pdf',
            'tipo' => 'application/pdf',
            'url' => route(self::prefixo($request).'.curriculo', ['candidatura' => $candidatura->id], absolute: false),
        ];
    }

    private static function prefixo(Request $request): string
    {
        return $request->user()->role === 'aluno' ? 'aluno.candidaturas' : 'empresa.candidatos';
    }
}
