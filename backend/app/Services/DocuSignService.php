<?php

namespace App\Services;

use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocuSignService
{
    protected string $integrationKey;
    protected string $userId;
    protected string $accountId;
    protected string $rsaPrivateKey;
    protected string $basePath;
    protected string $authServer;

    public function __construct()
    {
        $this->integrationKey = config('docusign.integration_key', '');
        $this->userId = config('docusign.user_id', '');
        $this->accountId = config('docusign.account_id', '');
        $this->rsaPrivateKey = config('docusign.rsa_private_key', '');
        $this->basePath = rtrim(config('docusign.base_path', 'https://demo.docusign.net/restapi'), '/');
        $this->authServer = config('docusign.auth_server', 'account-d.docusign.com');
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Obtém token JWT com a API do DocuSign via OAuth JWT Grant.
     */
    public function getAccessToken(): string
    {
        if (empty($this->integrationKey) || empty($this->userId) || empty($this->rsaPrivateKey)) {
            throw ValidationException::withMessages([
                'docusign' => 'As credenciais do DocuSign (DOCUSIGN_INTEGRATION_KEY, DOCUSIGN_USER_ID, DOCUSIGN_RSA_PRIVATE_KEY) não estão configuradas no .env.',
            ]);
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $this->base64UrlEncode(json_encode([
            'iss' => $this->integrationKey,
            'sub' => $this->userId,
            'iat' => $now,
            'exp' => $now + 3600,
            'aud' => $this->authServer,
            'scope' => 'signature impersonation',
        ]));

        $key = openssl_pkey_get_private($this->rsaPrivateKey);
        if (! $key) {
            $formattedKey = str_replace('\n', "\n", $this->rsaPrivateKey);
            $key = openssl_pkey_get_private($formattedKey);
        }

        if (! $key) {
            throw ValidationException::withMessages([
                'docusign' => 'A chave RSA privada do DocuSign (DOCUSIGN_RSA_PRIVATE_KEY) é inválida.',
            ]);
        }

        openssl_sign("$header.$claim", $signature, $key, OPENSSL_ALGO_SHA256);
        $jwt = "$header.$claim." . $this->base64UrlEncode($signature);

        $response = Http::asForm()->post("https://{$this->authServer}/oauth/token", [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        if (! $response->successful()) {
            Log::error('Erro ao autenticar com DocuSign JWT', ['response' => $response->body()]);
            throw ValidationException::withMessages([
                'docusign' => 'Falha na autenticação com a API do DocuSign: ' . ($response->json('error_description') ?? $response->body()),
            ]);
        }

        return $response->json('access_token');
    }

    /**
     * Cria envelope no DocuSign para o documento com os destinatários (signers).
     */
    public function criarEnvelope(Documento $documento, array $signers): array
    {
        if (empty($this->accountId)) {
            throw ValidationException::withMessages([
                'docusign' => 'A conta DocuSign (DOCUSIGN_ACCOUNT_ID) não está configurada no .env.',
            ]);
        }

        $path = $documento->arquivo_path ?? $documento->arquivo_direcao_path ?? $documento->arquivo_orientador_path;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages([
                'documento' => 'O documento precisa ter um arquivo anexado antes de ser assinado.',
            ]);
        }

        $fileBytes = base64_encode(Storage::disk('local')->get($path));
        $fileName = $documento->arquivo_nome ?? 'documento.pdf';

        $token = $this->getAccessToken();

        $envelopeDefinition = [
            'emailSubject' => "Assinatura de Documento - SAGE ({$documento->tipo->value})",
            'documents' => [
                [
                    'documentBase64' => $fileBytes,
                    'name' => $fileName,
                    'fileExtension' => 'pdf',
                    'documentId' => '1',
                ],
            ],
            'recipients' => [
                'signers' => array_map(function ($signer, $index) {
                    return [
                        'email' => $signer['email'],
                        'name' => $signer['nome'],
                        'recipientId' => (string) ($index + 1),
                        'clientUserId' => (string) $signer['user_id'], // Permite Embedded Recipient Signing
                        'routingOrder' => '1', // Assinatura paralela: qualquer parte pode assinar a qualquer momento
                        // Sem 'tabs' fixas: permite ao signatário arrastar e posicionar livremente a assinatura no documento (Free-Form)
                    ];
                }, $signers, array_keys($signers)),
            ],
            'status' => 'sent',
        ];

        $response = Http::withToken($token)
            ->post("{$this->basePath}/v2.1/accounts/{$this->accountId}/envelopes", $envelopeDefinition);

        if (! $response->successful()) {
            Log::error('Erro ao criar envelope DocuSign', ['response' => $response->body()]);
            throw ValidationException::withMessages([
                'docusign' => $response->json('errorCode') === 'RECIPIENT_LIMIT_EXCEEDED'
                    ? 'A conta DocuSign atingiu o limite de destinatários permitido. Solicite ao administrador da conta a revisão desse limite para iniciar a assinatura.'
                    : 'Erro ao enviar envelope para a API do DocuSign: ' . ($response->json('message') ?? $response->body()),
            ]);
        }

        $envelopeId = $response->json('envelopeId');
        $documento->update([
            'docusign_envelope_id' => $envelopeId,
            'docusign_status' => 'sent',
            'docusign_enviado_em' => now(),
        ]);

        return [
            'envelope_id' => $envelopeId,
            'status' => 'sent',
        ];
    }

    /**
     * Gera URL de assinatura incorporada (Embedded Recipient View).
     */
    public function gerarUrlAssinatura(Documento $documento, User $user, string $returnUrl): string
    {
        if (empty($documento->docusign_envelope_id)) {
            throw ValidationException::withMessages(['docusign' => 'Envelope não encontrado para este documento no DocuSign.']);
        }

        if (empty($this->accountId)) {
            throw ValidationException::withMessages(['docusign' => 'DOCUSIGN_ACCOUNT_ID não configurado no .env.']);
        }

        $token = $this->getAccessToken();

        // O DocuSign redirecionará para o callback do SAGE após a assinatura no DocuSign
        $tokenCallback = encrypt([
            'doc_id' => $documento->id,
            'user_id' => $user->id,
            'return_url' => $returnUrl,
        ]);
        $callbackUrl = url("/api/documentos/{$documento->id}/docusign/callback?token=" . urlencode($tokenCallback));

        $viewRequest = [
            'returnUrl' => $callbackUrl,
            'authenticationMethod' => 'Password',
            'email' => $user->email,
            'userName' => $user->nome,
            'clientUserId' => (string) $user->id,
        ];

        $response = Http::withToken($token)
            ->post("{$this->basePath}/v2.1/accounts/{$this->accountId}/envelopes/{$documento->docusign_envelope_id}/views/recipient", $viewRequest);

        if (! $response->successful()) {
            Log::error('Erro ao gerar URL DocuSign Recipient View', ['response' => $response->body()]);
            throw ValidationException::withMessages([
                'docusign' => match ($response->json('errorCode')) {
                    'RECIPIENT_LIMIT_EXCEEDED' => 'A conta DocuSign atingiu o limite de destinatários permitido. Solicite ao administrador da conta a revisão desse limite.',
                    'UNKNOWN_ENVELOPE_RECIPIENT' => 'Esta conta não é destinatária do envelope atual no DocuSign. A assinatura deve ser realizada pelo destinatário indicado. O envelope e as assinaturas existentes foram preservados.',
                    'RECIPIENT_NOT_IN_SEQUENCE' => 'Sua vez de assinar ainda não foi liberada no DocuSign. Aguarde as assinaturas anteriores deste envelope.',
                    default => 'Não foi possível gerar a sessão de assinatura do DocuSign: ' . ($response->json('message') ?? $response->body()),
                },
            ]);
        }

        return $response->json('url');
    }

    public function destinatariosEnvelope(Documento $documento): array
    {
        return Cache::remember('docusign:destinatarios:'.$documento->id.':'.$documento->docusign_envelope_id,
            now()->addMinutes(5), function () use ($documento): array {
                try {
                    $response = Http::withToken($this->getAccessToken())->timeout(5)
                        ->get("{$this->basePath}/v2.1/accounts/{$this->accountId}/envelopes/{$documento->docusign_envelope_id}/recipients");
                    if (! $response->successful()) {
                        return ['verificado' => false, 'partes' => []];
                    }
                    $signers = $response->json('signers', []);
                    $usuarios = User::withTrashed()->whereIn('id', array_column($signers, 'clientUserId'))->get()->keyBy('id');
                    $partes = [];
                    foreach ($signers as $signer) {
                        $usuario = $usuarios->get($signer['clientUserId'] ?? null);
                        if (! $usuario) {
                            continue;
                        }
                        $parte = $usuario->temPerfil('ALUNO') ? 'aluno'
                            : ($usuario->temPerfil('EMPRESA') ? 'empresa' : 'ifnmg');
                        $partes[$parte] = ['usuario_id' => $usuario->id, 'nome' => $signer['name'] ?? $usuario->nome];
                    }

                    return ['verificado' => true, 'partes' => $partes];
                } catch (\Throwable) {
                    return ['verificado' => false, 'partes' => []];
                }
            });
    }

    /**
     * Consulta status do envelope no DocuSign.
     */
    public function consultarEnvelope(string $envelopeId): array
    {
        if (empty($this->accountId)) {
            return ['status' => 'unknown'];
        }

        $token = $this->getAccessToken();
        $response = Http::withToken($token)
            ->get("{$this->basePath}/v2.1/accounts/{$this->accountId}/envelopes/{$envelopeId}");

        if (! $response->successful()) {
            return ['status' => 'unknown'];
        }

        return $response->json();
    }

    /**
     * Baixa o arquivo PDF com as assinaturas estampadas pela DocuSign.
     */
    public function baixarDocumentoAssinado(string $envelopeId, string $documentId = '1'): ?string
    {
        if (empty($this->accountId)) {
            return null;
        }

        $token = $this->getAccessToken();
        $response = Http::withToken($token)
            ->get("{$this->basePath}/v2.1/accounts/{$this->accountId}/envelopes/{$envelopeId}/documents/{$documentId}");

        if ($response->successful()) {
            return $response->body();
        }

        Log::error('Erro ao baixar documento assinado do DocuSign', [
            'envelope_id' => $envelopeId,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return null;
    }
}
