<?php

namespace Tests\Feature;

use App\Enums\ModalidadeEstagio;
use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\TipoDocumento;
use App\Enums\UserRole;
use App\Models\Aluno;
use App\Models\Curso;
use App\Models\Documento;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\SupervisorEmpresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocuSignIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function criarUsuario(string $perfil, string $email): User
    {
        return User::create([
            'nome' => "Usuario {$perfil}",
            'email' => $email,
            'password' => bcrypt('password123'),
            'role' => $perfil,
            'perfil' => $perfil,
            'status' => 'ativo',
            'ativo' => true,
            'is_active' => true,
        ]);
    }

    public function test_fluxo_docusign_sessao_e_callback_assinatura(): void
    {
        Storage::fake('local');

        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $privateKey);

        config([
            'docusign.integration_key' => 'test-integration-key',
            'docusign.user_id' => 'test-user-id',
            'docusign.account_id' => 'test-account-id',
            'docusign.rsa_private_key' => $privateKey,
            'docusign.base_path' => 'https://demo.docusign.net/restapi',
            'docusign.auth_server' => 'account-d.docusign.com',
        ]);

        Http::fake([
            'account-d.docusign.com/oauth/token' => Http::response(['access_token' => 'mock_token_jwt'], 200),
            'demo.docusign.net/restapi/v2.1/accounts/*/envelopes' => Http::response(['envelopeId' => 'env-docusign-xyz789'], 201),
            'demo.docusign.net/restapi/v2.1/accounts/*/envelopes/*/views/recipient' => Http::response([
                'url' => 'https://demo.docusign.net/Signing/start?session=mock123',
            ], 200),
        ]);

        $curso = Curso::create(['nome' => 'Informática', 'carga_horaria_estagio' => 200, 'ativo' => true]);

        $alunoUser = $this->criarUsuario(UserRole::ALUNO->value, 'aluno@teste.com');
        $aluno = Aluno::create([
            'usuario_id' => $alunoUser->id,
            'matricula' => '2026001',
            'cpf' => '11122233344',
            'curso_nome' => 'Informática',
        ]);

        $empresaUser = $this->criarUsuario(UserRole::EMPRESA->value, 'empresa@teste.com');
        $empresa = EmpresaConcedente::create([
            'usuario_id' => $empresaUser->id,
            'razao_social' => 'Tech Corp',
            'cnpj' => '12345678000199',
            'endereco_completo' => 'Rua Tech, 100',
            'representante_legal' => 'Diretor Tech',
            'ativo' => true,
        ]);
        $supervisor = SupervisorEmpresa::create([
            'usuario_id' => $empresaUser->id,
            'empresa_concedente_id' => $empresa->id,
            'nome' => 'Supervisor Tech',
            'cargo' => 'Tech Lead',
            'formacao' => 'Engenharia de Software',
            'email' => 'empresa@teste.com',
            'telefone' => '38999999999',
            'ativo' => true,
        ]);

        $estagio = Estagio::create([
            'aluno_id' => $aluno->id,
            'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id,
            'curso_id' => $curso->id,
            'modalidade' => ModalidadeEstagio::ORIENTADO,
            'data_inicio' => Carbon::now(),
            'data_termino' => Carbon::now()->addMonths(6),
            'carga_horaria_diaria' => 4,
            'carga_horaria_semanal' => 20,
            'meta_horas_tce' => 200,
            'status' => StatusEstagio::EM_ANDAMENTO,
        ]);

        $file = UploadedFile::fake()->create('tce.pdf', 100, 'application/pdf');
        $path = $file->store('documentos', 'local');

        $documento = Documento::create([
            'estagio_id' => $estagio->id,
            'aluno_id' => $aluno->id,
            'tipo' => TipoDocumento::TCE,
            'status' => StatusDocumento::EM_ANALISE,
        ]);
        $documento->forceFill([
            'arquivo_path' => $path,
            'arquivo_nome' => 'tce.pdf',
            'arquivo_mime' => 'application/pdf',
            'arquivo_tamanho' => 1024,
        ])->save();

        // 1. Obter sessão DocuSign (chama a API do DocuSign para preparar envelope e obter recipient view)
        Sanctum::actingAs($alunoUser);
        $resSessao = $this->postJson("/api/documentos/{$documento->id}/docusign/sessao", [
            'return_url' => 'http://localhost:5173/retorno-assinatura',
        ]);

        $resSessao->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals('https://demo.docusign.net/Signing/start?session=mock123', $resSessao->json('data.signing_url'));
        $this->assertEquals('env-docusign-xyz789', $resSessao->json('data.envelope_id'));

        // 2. Simula o retorno de redirecionamento que a DocuSign faz após o usuário assinar
        $token = encrypt([
            'doc_id' => $documento->id,
            'user_id' => $alunoUser->id,
            'return_url' => 'http://localhost:5173/retorno-assinatura',
        ]);

        $resCallback = $this->get("/api/documentos/{$documento->id}/docusign/callback?token={$token}&event=signing_complete");

        $resCallback->assertRedirect();
        $this->assertStringContainsString('docusign=success', $resCallback->headers->get('Location'));

        // 3. Verifica que a assinatura do aluno foi registrada no sistema com integridade criptográfica
        $documento->refresh();
        $this->assertEquals(1, $documento->assinaturas()->count());
        $ass = $documento->assinaturas()->first();
        $this->assertEquals('aluno', $ass->tipo_parte);
        $this->assertEquals($alunoUser->id, $ass->user_id);
        $this->assertNotNull($ass->hash_sha256);
    }
}
