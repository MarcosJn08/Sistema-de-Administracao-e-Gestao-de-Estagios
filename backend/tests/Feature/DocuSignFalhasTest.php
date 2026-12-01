<?php

namespace Tests\Feature;

use App\Enums\TipoDocumento;
use App\Models\Documento;
use App\Models\Estagio;
use App\Models\User;
use App\Services\DocuSignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocuSignFalhasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['docusign.account_id' => 'conta-teste', 'docusign.base_path' => 'https://docusign.test']);
        $service = Mockery::mock(DocuSignService::class)->makePartial();
        $service->__construct();
        $service->shouldReceive('getAccessToken')->andReturn('token-teste');
        $this->app->instance(DocuSignService::class, $service);
    }

    public static function tipos(): array
    {
        return [[TipoDocumento::TCE], [TipoDocumento::PLANO_ATIVIDADES]];
    }

    #[DataProvider('tipos')]
    public function test_limite_de_destinatarios_informa_a_causa_para_aluno_e_diretor(TipoDocumento $tipo): void
    {
        $documento = $this->documento($tipo);
        Http::fake(['https://docusign.test/*' => Http::response([
            'errorCode' => 'RECIPIENT_LIMIT_EXCEEDED',
            'message' => 'You have reached the maximum number of recipients permitted for a single transaction in your account.',
        ], 400)]);

        foreach ([$documento->estagio->aluno->usuario, User::factory()->diretor()->create()] as $usuario) {
            $this->actingAs($usuario, 'sanctum')
                ->postJson("/api/documentos/{$documento->id}/docusign/sessao")
                ->assertUnprocessable()->assertJsonValidationErrors('docusign')
                ->assertJsonPath('errors.docusign.0', 'A conta DocuSign atingiu o limite de destinatários permitido. Solicite ao administrador da conta a revisão desse limite para iniciar a assinatura.');
        }
        Http::assertSentCount(2);
        $this->assertNull($documento->fresh()->docusign_envelope_id);
        $this->assertDatabaseCount('assinaturas_documento', 0);
    }

    public function test_destinatario_diferente_nao_recria_envelope_nem_perde_assinaturas(): void
    {
        $documento = $this->documento(TipoDocumento::TCE);
        $documento->update(['docusign_envelope_id' => 'envelope-assinado', 'docusign_status' => 'sent']);
        $this->assinaturaAluno($documento);
        Http::fake(['https://docusign.test/*/views/recipient' => Http::response([
            'errorCode' => 'UNKNOWN_ENVELOPE_RECIPIENT', 'message' => 'The recipient is not valid for this envelope.',
        ], 400)]);

        $this->actingAs(User::factory()->diretor()->create(), 'sanctum')
            ->postJson("/api/documentos/{$documento->id}/docusign/sessao")
            ->assertUnprocessable()->assertJsonValidationErrors('docusign')
            ->assertJsonPath('errors.docusign.0', 'Esta conta não é destinatária do envelope atual no DocuSign. A assinatura deve ser realizada pelo destinatário indicado. O envelope e as assinaturas existentes foram preservados.');

        Http::assertSentCount(1);
        $this->assertSame('envelope-assinado', $documento->fresh()->docusign_envelope_id);
        $this->assertSame(1, $documento->assinaturas()->where('tipo_parte', 'aluno')->count());
    }

    public function test_aluno_que_ja_assinou_nao_abre_nova_sessao(): void
    {
        $documento = $this->documento(TipoDocumento::TCE);
        $this->assinaturaAluno($documento);
        $this->actingAs($documento->estagio->aluno->usuario, 'sanctum')
            ->postJson("/api/documentos/{$documento->id}/docusign/sessao")
            ->assertUnprocessable()->assertJsonValidationErrors('assinatura')
            ->assertJsonPath('errors.assinatura.0', 'Sua assinatura já foi registrada neste documento.');
        Http::assertNothingSent();
        $this->assertDatabaseCount('assinaturas_documento', 1);
    }

    public function test_status_mostra_destinatario_real_e_nao_confunde_diretor_com_professor(): void
    {
        $documento = $this->documento(TipoDocumento::TCE);
        $documento->update(['docusign_envelope_id' => 'envelope-do-professor']);
        $professor = $documento->estagio->orientador->usuario;
        $aluno = $documento->estagio->aluno->usuario;
        Http::fake(['https://docusign.test/*/recipients' => Http::response(['signers' => [
            ['clientUserId' => (string) $professor->id, 'name' => $professor->nome],
            ['clientUserId' => (string) $aluno->id, 'name' => $aluno->nome],
        ]])]);

        $this->actingAs(User::factory()->diretor()->create(), 'sanctum')
            ->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.destinatarios_verificados', true)
            ->assertJsonPath('data.assinaturas.ifnmg.destinatario_nome', $professor->nome)
            ->assertJsonPath('data.assinaturas.ifnmg.sua_assinatura', false)
            ->assertJsonPath('data.pode_assinar', false);
        $this->actingAs($professor, 'sanctum')
            ->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.assinaturas.ifnmg.sua_assinatura', true)
            ->assertJsonPath('data.pode_assinar', true);
        Http::assertSentCount(1);
        $this->assertSame('envelope-do-professor', $documento->fresh()->docusign_envelope_id);
        $this->assertDatabaseCount('assinaturas_documento', 0);
    }

    public function test_falha_na_consulta_nao_afirma_que_usuario_e_destinatario(): void
    {
        $documento = $this->documento(TipoDocumento::TCE);
        $documento->update(['docusign_envelope_id' => 'envelope-indisponivel']);
        Http::fake(['https://docusign.test/*/recipients' => Http::response([], 503)]);
        $this->actingAs(User::factory()->diretor()->create(), 'sanctum')
            ->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.destinatarios_verificados', false)
            ->assertJsonPath('data.assinaturas.ifnmg.sua_assinatura', false)
            ->assertJsonPath('data.pode_assinar', false);
    }

    public function test_plano_sem_envelope_mostra_destinatarios_previstos_e_permite_solicitacao_do_estudante(): void
    {
        $documento = $this->documento(TipoDocumento::PLANO_ATIVIDADES);
        $aluno = $documento->estagio->aluno->usuario;
        $professor = $documento->estagio->orientador->usuario;
        $this->actingAs($aluno, 'sanctum')
            ->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.assinaturas.aluno.destinatario_nome', $aluno->nome)
            ->assertJsonPath('data.assinaturas.aluno.destinatario_usuario_id', $aluno->id)
            ->assertJsonPath('data.assinaturas.aluno.destinatario_previsto', true)
            ->assertJsonPath('data.assinaturas.aluno.sua_assinatura', true)
            ->assertJsonPath('data.assinaturas.ifnmg.destinatario_nome', $professor->nome)
            ->assertJsonPath('data.assinaturas.ifnmg.destinatario_previsto', true)
            ->assertJsonPath('data.pode_assinar', true);
        Http::assertNothingSent();
    }

    public function test_tce_sem_envelope_mostra_tambem_a_conta_da_empresa(): void
    {
        $documento = $this->documento(TipoDocumento::TCE);
        $aluno = $documento->estagio->aluno->usuario;
        $empresa = $documento->estagio->empresa->usuario ?? $documento->estagio->supervisor->usuario;
        $this->actingAs($aluno, 'sanctum')
            ->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.assinaturas.empresa.destinatario_nome', $empresa->nome)
            ->assertJsonPath('data.assinaturas.empresa.destinatario_usuario_id', $empresa->id)
            ->assertJsonPath('data.assinaturas.empresa.destinatario_previsto', true);
        Http::assertNothingSent();
    }

    private function documento(TipoDocumento $tipo): Documento
    {
        $estagio = Estagio::factory()->create();
        Storage::disk('local')->put('documentos/tce-teste.pdf', '%PDF-1.4 Documento de teste');
        $documento = new Documento;
        $documento->forceFill([
            'aluno_id' => $estagio->aluno_id, 'estagio_id' => $estagio->id, 'tipo' => $tipo, 'status' => 'PENDENTE',
            'arquivo_path' => 'documentos/tce-teste.pdf', 'arquivo_nome' => 'documento.pdf', 'arquivo_mime' => 'application/pdf',
        ])->save();

        return $documento;
    }

    private function assinaturaAluno(Documento $documento): void
    {
        $documento->assinaturas()->create([
            'user_id' => $documento->estagio->aluno->usuario_id, 'tipo_parte' => 'aluno',
            'hash_sha256' => hash('sha256', Storage::disk('local')->get($documento->arquivo_path)),
            'assinado_em' => now(),
        ]);
    }
}
