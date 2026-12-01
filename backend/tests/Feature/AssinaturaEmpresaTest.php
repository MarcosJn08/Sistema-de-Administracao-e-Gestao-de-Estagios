<?php

namespace Tests\Feature;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Models\Convenio;
use App\Models\Documento;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\SupervisorEmpresa;
use App\Models\User;
use App\Services\DocuSignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class AssinaturaEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function test_empresa_dona_do_contrato_pode_consultar_assinar_e_iniciar_sessao_sem_login_do_supervisor(): void
    {
        Storage::fake('local');
        [$empresa, $documento] = $this->cenario();
        $this->actingAs($empresa, 'sanctum');
        $this->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.assinaturas.empresa.assinado', false);

        $this->mock(DocuSignService::class, function (MockInterface $mock) use ($empresa): void {
            $mock->shouldReceive('criarEnvelope')->once()->withArgs(function ($documento, array $signers) use ($empresa): bool {
                $signatario = collect($signers)->firstWhere('tipo_parte', 'empresa');
                $this->assertSame($empresa->id, $signatario['user_id']);
                $this->assertSame($empresa->email, $signatario['email']);

                return true;
            })->andReturn(['envelope_id' => 'envelope-empresa']);
            $mock->shouldReceive('gerarUrlAssinatura')->once()->andReturn('https://demo.docusign.net/Signing/empresa');
        });
        $this->postJson("/api/documentos/{$documento->id}/docusign/sessao", ['return_url' => 'http://localhost:5173/sage/empresa/estagiarios'])
            ->assertOk()->assertJsonPath('data.signing_url', 'https://demo.docusign.net/Signing/empresa');
        $this->postJson("/api/documentos/{$documento->id}/assinar")->assertCreated()
            ->assertJsonPath('data.tipo_parte', 'empresa')->assertJsonPath('data.user_id', $empresa->id);
        $this->getJson("/api/documentos/{$documento->id}/assinaturas")->assertOk()
            ->assertJsonPath('data.assinaturas.empresa.assinado', true);
    }

    public function test_outra_empresa_nao_pode_consultar_nem_assinar_documentos_do_contrato(): void
    {
        Storage::fake('local');
        [, $documento] = $this->cenario();
        $outra = User::factory()->empresa()->create();
        $this->actingAs($outra, 'sanctum');
        $this->getJson("/api/documentos/{$documento->id}/assinaturas")->assertForbidden();
        $this->postJson("/api/documentos/{$documento->id}/assinar")->assertForbidden();
        $this->postJson("/api/documentos/{$documento->id}/docusign/sessao")->assertForbidden();
        $this->assertDatabaseCount('assinaturas_documento', 0);
    }

    private function cenario(): array
    {
        $conta = User::factory()->empresa()->create();
        $empresa = EmpresaConcedente::factory()->create(['user_id' => $conta->id]);
        Convenio::factory()->vigente()->create(['empresa_id' => $empresa->id]);
        $supervisor = SupervisorEmpresa::factory()->create(['empresa_concedente_id' => $empresa->id, 'usuario_id' => null, 'email' => 'supervisor@empresa.test']);
        $estagio = Estagio::factory()->create(['empresa_concedente_id' => $empresa->id, 'supervisor_empresa_id' => $supervisor->id]);
        Storage::disk('local')->put('documentos/tce-empresa.pdf', '%PDF-1.4 documento de teste');
        $documento = new Documento;
        $documento->forceFill([
            'aluno_id' => $estagio->aluno_id, 'estagio_id' => $estagio->id,
            'tipo' => TipoDocumento::TCE, 'status' => StatusDocumento::EM_ANALISE,
            'arquivo_path' => 'documentos/tce-empresa.pdf', 'arquivo_nome' => 'tce.pdf',
            'arquivo_mime' => 'application/pdf',
        ])->save();

        return [$conta, $documento];
    }
}
