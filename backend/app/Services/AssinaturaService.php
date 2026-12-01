<?php

namespace App\Services;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Http\Resources\AssinaturaResource;
use App\Models\AssinaturaDocumento;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AssinaturaService
{
    /**
     * Identifica qual parte o usuário representa para o documento.
     */
    public function identificarTipoParte(User $user, Documento $documento): string
    {
        if ($user->temPerfil('DIRETOR') || $user->temPerfil('PROFESSOR')) {
            return 'ifnmg';
        }

        $estagio = $documento->estagio;
        if ($estagio) {
            if ($user->temPerfil('ALUNO') && $estagio->aluno?->usuario_id === $user->id) {
                return 'aluno';
            }
            if ($user->temPerfil('EMPRESA') && ($estagio->empresa?->user_id === $user->id
                || $estagio->supervisor?->usuario_id === $user->id)) {
                return 'empresa';
            }
        }

        if ($documento->aluno && $documento->aluno->usuario_id === $user->id) {
            return 'aluno';
        }

        throw ValidationException::withMessages([
            'assinatura' => 'O usuário não representa uma parte válida para assinar este documento.',
        ]);
    }

    public function destinatariosPrevistos(Documento $documento, User $solicitante): array
    {
        $documento->loadMissing('estagio.aluno.usuario', 'estagio.supervisor.usuario', 'estagio.empresa.usuario', 'estagio.orientador.usuario', 'aluno.usuario');
        $destinatarios = [];
        foreach ($this->partesRequeridas($documento) as $parte) {
            $destinatarios[$parte] = match ($parte) {
                'aluno' => $documento->estagio?->aluno?->usuario ?? $documento->aluno?->usuario,
                'empresa' => $solicitante->temPerfil('EMPRESA') ? $solicitante
                    : ($documento->estagio?->empresa?->usuario ?? $documento->estagio?->supervisor?->usuario),
                'ifnmg' => $solicitante->temPerfil('PROFESSOR', 'DIRETOR') ? $solicitante
                    : ($documento->estagio?->orientador?->usuario ?? User::where('perfil', 'DIRETOR')->where('status', 'ativo')->first()),
                default => null,
            };
        }

        return $destinatarios;
    }

    /**
     * Calcula o hash SHA-256 do arquivo associado ao documento.
     */
    public function calcularHashArquivo(Documento $documento): string
    {
        $path = $documento->arquivo_path ?? $documento->arquivo_direcao_path ?? $documento->arquivo_orientador_path;

        if ($path && Storage::disk('local')->exists($path)) {
            return hash_file('sha256', Storage::disk('local')->path($path));
        }

        throw ValidationException::withMessages([
            'documento' => 'O documento precisa ter um arquivo anexado antes de ser assinado.',
        ]);
    }

    /**
     * Partes obrigatórias requeridas pelo tipo de documento.
     */
    public function partesRequeridas(Documento $documento): array
    {
        $tipo = $documento->tipo instanceof TipoDocumento ? $documento->tipo->value : (string) $documento->tipo;

        return match ($tipo) {
            'TCE', 'tce' => ['aluno', 'empresa', 'ifnmg'],
            'FICHA_MATRICULA', 'ficha-matricula' => ['aluno', 'ifnmg'],
            default => ['aluno', 'ifnmg'],
        };
    }

    /**
     * Registra a assinatura digital da parte autenticada.
     */
    public function assinar(Documento $documento, User $user, ?string $ipAddress, ?string $userAgent): AssinaturaDocumento
    {
        return DB::transaction(function () use ($documento, $user, $ipAddress, $userAgent) {
            $documento = Documento::whereKey($documento->id)->lockForUpdate()->firstOrFail();

            $tipoParte = $this->identificarTipoParte($user, $documento);

            if ($documento->assinaturas()->where('tipo_parte', $tipoParte)->exists()) {
                throw ValidationException::withMessages([
                    'assinatura' => "Este documento já foi assinado pela parte {$tipoParte}.",
                ]);
            }

            $hash = $this->calcularHashArquivo($documento);

            $assinatura = $documento->assinaturas()->create([
                'user_id' => $user->id,
                'tipo_parte' => $tipoParte,
                'hash_sha256' => $hash,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'assinado_em' => now(),
            ]);

            // Verifica se todas as partes assinaram para promover o status do documento para Aprovado / Deferido
            $partesRequeridas = $this->partesRequeridas($documento);
            $partesAssinadas = $documento->assinaturas()->pluck('tipo_parte')->all();

            $todasAssinaram = empty(array_diff($partesRequeridas, $partesAssinadas));

            if ($todasAssinaram && $documento->status !== StatusDocumento::DEFERIDO) {
                $documento->update([
                    'status' => StatusDocumento::DEFERIDO,
                    'observacoes' => trim(($documento->observacoes ?? '') . "\nAssinaturas digitais completadas por todas as partes."),
                ]);
            }

            return $assinatura;
        });
    }

    /**
     * Retorna o status detalhado das assinaturas do documento.
     */
    public function obterStatusAssinaturas(Documento $documento): array
    {
        $partesRequeridas = $this->partesRequeridas($documento);
        $assinaturas = $documento->assinaturas()->with('usuario')->get()->keyBy('tipo_parte');

        $statusPartes = [];
        $pendencias = [];

        foreach ($partesRequeridas as $parte) {
            $ass = $assinaturas->get($parte);
            if ($ass) {
                $statusPartes[$parte] = [
                    'assinado' => true,
                    'status' => 'assinado',
                    'usuario_id' => $ass->user_id,
                    'usuario_nome' => $ass->usuario?->nome,
                    'assinado_em' => $ass->assinado_em?->toIso8601String(),
                    'hash_sha256' => $ass->hash_sha256,
                ];
            } else {
                $statusPartes[$parte] = [
                    'assinado' => false,
                    'status' => 'pendente',
                    'usuario_id' => null,
                    'usuario_nome' => null,
                    'assinado_em' => null,
                    'hash_sha256' => null,
                ];
                $pendencias[] = $parte;
            }
        }

        return [
            'documento_id' => $documento->id,
            'tipo' => $documento->tipo->value ?? (string) $documento->tipo,
            'docusign_envelope_id' => $documento->docusign_envelope_id,
            'docusign_status' => $documento->docusign_status,
            'partes_requeridas' => $partesRequeridas,
            'pendencias' => $pendencias,
            'todas_assinadas' => empty($pendencias),
            'assinaturas' => $statusPartes,
            'itens' => AssinaturaResource::collection($assinaturas->values()),
        ];
    }

    /**
     * Verificação pública de integridade por hash SHA-256.
     */
    public function verificarHash(Documento $documento, ?string $hashInformado = null): array
    {
        $hashAtual = $this->calcularHashArquivo($documento);
        $assinaturas = $documento->assinaturas()->with('usuario')->get();

        $valido = $hashInformado ? hash_equals($hashAtual, $hashInformado) : true;

        return [
            'documento_id' => $documento->id,
            'tipo' => $documento->tipo->value ?? (string) $documento->tipo,
            'hash_sha256_atual' => $hashAtual,
            'hash_informado' => $hashInformado,
            'autentico' => $valido,
            'total_assinaturas' => $assinaturas->count(),
            'assinaturas' => AssinaturaResource::collection($assinaturas),
        ];
    }
}
