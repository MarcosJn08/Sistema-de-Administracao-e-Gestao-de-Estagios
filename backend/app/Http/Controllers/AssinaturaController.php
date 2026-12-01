<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssinarDocumentoRequest;
use App\Http\Resources\AssinaturaResource;
use App\Models\Documento;
use App\Models\User;
use App\Services\AssinaturaService;
use App\Services\DocuSignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AssinaturaController extends Controller
{
    public function __construct(
        protected AssinaturaService $assinaturaService,
        protected DocuSignService $docuSignService
    ) {}

    /**
     * POST /api/documentos/{id}/assinar
     */
    public function assinar(AssinarDocumentoRequest $request, Documento $documento): JsonResponse
    {
        Gate::authorize('assinar', $documento);

        $assinatura = $this->assinaturaService->assinar(
            $documento,
            $request->user(),
            $request->ip(),
            $request->userAgent()
        );

        return $this->successResponse(
            new AssinaturaResource($assinatura),
            'Assinatura digital registrada com sucesso.',
            201
        );
    }

    /**
     * GET /api/documentos/{id}/assinaturas
     */
    public function assinaturas(Request $request, Documento $documento): JsonResponse
    {
        Gate::authorize('view', $documento);

        $status = $this->assinaturaService->obterStatusAssinaturas($documento);
        $usuario = $request->user();
        $parteUsuario = $usuario->temPerfil('ALUNO') ? 'aluno' : ($usuario->temPerfil('EMPRESA') ? 'empresa' : 'ifnmg');
        $consulta = $documento->docusign_envelope_id
            ? $this->docuSignService->destinatariosEnvelope($documento)
            : ['verificado' => true, 'partes' => []];
        if (! $documento->docusign_envelope_id) {
            foreach ($this->assinaturaService->destinatariosPrevistos($documento, $usuario) as $parte => $destinatario) {
                $consulta['partes'][$parte] = ['usuario_id' => $destinatario?->id, 'nome' => $destinatario?->nome];
            }
        }
        $status['destinatarios_verificados'] = $consulta['verificado'];
        foreach ($status['assinaturas'] as $parte => &$assinatura) {
            $destinatario = $assinatura['assinado']
                ? ['usuario_id' => $assinatura['usuario_id'], 'nome' => $assinatura['usuario_nome']]
                : ($consulta['partes'][$parte] ?? null);
            $assinatura['destinatario_previsto'] = ! $documento->docusign_envelope_id && ! $assinatura['assinado'];
            $assinatura['destinatario_usuario_id'] = $destinatario['usuario_id'] ?? $assinatura['usuario_id'];
            $assinatura['destinatario_nome'] = $destinatario['nome'] ?? $assinatura['usuario_nome'];
            $assinatura['sua_assinatura'] = $assinatura['assinado']
                ? $assinatura['usuario_id'] === $usuario->id
                : ($documento->docusign_envelope_id
                    ? $consulta['verificado'] && ($destinatario['usuario_id'] ?? null) === $usuario->id
                    : $parte === $parteUsuario);
        }
        unset($assinatura);
        $suaParte = $status['assinaturas'][$parteUsuario] ?? null;
        $status['pode_assinar'] = $suaParte && ! $suaParte['assinado'] && $suaParte['sua_assinatura']
            && Gate::forUser($usuario)->allows('assinar', $documento);
        $status['motivo_assinatura_indisponivel'] = $status['pode_assinar'] ? null
            : (! $suaParte ? 'Sua participação não é exigida neste documento.'
                : ($suaParte['assinado'] ? 'A assinatura desta parte já foi registrada.'
                    : (! $consulta['verificado'] ? 'Não foi possível verificar o destinatário no DocuSign. Tente novamente mais tarde.'
                        : ($suaParte['destinatario_nome']
                            ? 'Este envelope está destinado a '.$suaParte['destinatario_nome'].'. A assinatura deve ser feita por essa conta.'
                            : 'Sua conta não é destinatária deste envelope no DocuSign.'))));

        return $this->successResponse($status);
    }

    /**
     * GET /api/documentos/{id}/verificar-hash (público)
     */
    public function verificarHash(Request $request, Documento $documento): JsonResponse
    {
        $hashInformado = $request->query('hash');
        $resultado = $this->assinaturaService->verificarHash($documento, $hashInformado);

        return $this->successResponse($resultado);
    }

    /**
     * POST /api/documentos/{id}/docusign/enviar
     * Cria envelope no DocuSign para o documento com os signers necessários.
     */
    public function enviarDocuSign(Request $request, Documento $documento): JsonResponse
    {
        Gate::authorize('assinar', $documento);

        $resultado = $this->criarEnvelopeParaDocumento($request, $documento);

        return $this->successResponse($resultado, 'Envelope DocuSign preparado com sucesso.');
    }

    /**
     * POST /api/documentos/{id}/docusign/sessao
     * Gera URL de assinatura embarcada oficial do DocuSign (Embedded Recipient View).
     */
    public function obterSessaoDocuSign(Request $request, Documento $documento): JsonResponse
    {
        Gate::authorize('assinar', $documento);

        $parte = $this->assinaturaService->identificarTipoParte($request->user(), $documento);
        if ($documento->assinaturas()->where('tipo_parte', $parte)->exists()) {
            throw ValidationException::withMessages(['assinatura' => 'Sua assinatura já foi registrada neste documento.']);
        }

        // Se ainda não tiver envelope criado no DocuSign, cria automaticamente
        if (empty($documento->docusign_envelope_id)) {
            $this->criarEnvelopeParaDocumento($request, $documento);
            $documento->refresh();
        }

        $returnUrl = $request->input('return_url') ?: url("/sage/aluno");

        // O envelope pode conter assinaturas válidas: uma falha de sessão não autoriza substituí-lo.
        $signingUrl = $this->docuSignService->gerarUrlAssinatura($documento, $request->user(), $returnUrl);

        return $this->successResponse([
            'signing_url' => $signingUrl,
            'envelope_id' => $documento->docusign_envelope_id,
        ]);
    }

    /**
     * Lógica interna de criação de envelope DocuSign.
     */
    private function criarEnvelopeParaDocumento(Request $request, Documento $documento): array
    {
        $signers = [];
        foreach ($this->assinaturaService->destinatariosPrevistos($documento, $request->user()) as $parte => $user) {
            if ($user) {
                $signers[] = [
                    'user_id'    => $user->id,
                    'nome'       => $user->nome,
                    'email'      => $user->email,
                    'tipo_parte' => $parte,
                ];
            }
        }

        return $this->docuSignService->criarEnvelope($documento, $signers);
    }

    /**
     * GET /api/documentos/{id}/docusign/callback
     * Recebe o retorno da DocuSign após o usuário concluir a assinatura no DocuSign.
     */
    public function callback(Request $request, Documento $documento): mixed
    {
        $token = $request->query('token');
        $event = $request->query('event');

        try {
            $payload = decrypt($token);
            $user = User::findOrFail($payload['user_id']);
            $returnUrl = $payload['return_url'] ?? url('/sage/aluno');
        } catch (\Throwable $e) {
            return redirect(url('/') . '?docusign_error=token_invalido');
        }

        if ($event === 'signing_complete') {
            try {
                $this->assinaturaService->assinar(
                    $documento,
                    $user,
                    $request->ip(),
                    $request->userAgent()
                );
            } catch (\Throwable $e) {
                // Se já estiver assinado por esta parte (idempotência), apenas prossegue
                \Illuminate\Support\Facades\Log::info('Callback DocuSign: assinatura já existente para a parte.', [
                    'doc' => $documento->id,
                    'user' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // Baixa a versão atualizada do PDF assinada pelo DocuSign e atualiza no storage local
            if ($documento->docusign_envelope_id) {
                try {
                    $pdfBytes = $this->docuSignService->baixarDocumentoAssinado($documento->docusign_envelope_id);
                    if ($pdfBytes) {
                        $path = $documento->arquivo_path ?? $documento->arquivo_direcao_path ?? $documento->arquivo_orientador_path;
                        if ($path) {
                            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $pdfBytes);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('Falha ao baixar PDF assinado do DocuSign no callback', ['error' => $e->getMessage()]);
                }
            }

            $documento->refresh();
            if ($documento->assinaturas()->count() >= count($this->assinaturaService->partesRequeridas($documento))) {
                $documento->update([
                    'docusign_status' => 'completed',
                    'docusign_concluido_em' => now(),
                ]);
            }

            $sep = str_contains($returnUrl, '?') ? '&' : '?';
            return redirect($returnUrl . $sep . 'docusign=success');
        }

        $sep = str_contains($returnUrl, '?') ? '&' : '?';
        return redirect($returnUrl . $sep . 'docusign=' . urlencode($event ?? 'cancelled'));
    }

    /**
     * POST /api/docusign/webhook
     * Recebe eventos Connect do DocuSign quando configurado em produção.
     */
    public function webhook(Request $request): JsonResponse
    {
        $envelopeId = $request->input('data.envelopeId') ?? $request->input('envelopeId');
        $status = $request->input('event') ?? $request->input('status');

        if ($envelopeId) {
            $documento = Documento::where('docusign_envelope_id', $envelopeId)->first();
            if ($documento) {
                $documento->update(['docusign_status' => $status]);

                if (in_array($status, ['completed', 'signed', 'delivered'])) {
                    try {
                        $pdfBytes = $this->docuSignService->baixarDocumentoAssinado($envelopeId);
                        if ($pdfBytes) {
                            $path = $documento->arquivo_path ?? $documento->arquivo_direcao_path ?? $documento->arquivo_orientador_path;
                            if ($path) {
                                \Illuminate\Support\Facades\Storage::disk('local')->put($path, $pdfBytes);
                            }
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('Falha ao atualizar PDF via webhook DocuSign', ['error' => $e->getMessage()]);
                    }
                }
            }
        }

        return $this->successResponse(null, 'Webhook DocuSign recebido.');
    }
}
