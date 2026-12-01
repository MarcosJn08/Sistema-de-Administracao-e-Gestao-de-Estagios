<?php

namespace Tests\Feature;

use App\Enums\StatusEstagio;
use App\Enums\UserRole;
use App\Events\EstagioCanceladoDesvioFuncaoEvent;
use App\Jobs\EnviarEmailConfirmacaoSubmissaoJob;
use App\Jobs\EnviarEmailStatusDocumentoJob;
use App\Models\Aluno;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\ProfessorOrientador;
use App\Models\SupervisorEmpresa;
use App\Models\Turma;
use App\Models\User;
use App\Models\Usuario;
use App\Services\EstagioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $diretor;

    private Usuario $alunoUser;

    private Usuario $professorUser;

    private Usuario $supervisorUser;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->diretor = Usuario::factory()->create(['perfil' => UserRole::DIRETOR]);
        $this->alunoUser = Usuario::factory()->create();
        $this->professorUser = Usuario::factory()->create(['perfil' => UserRole::PROFESSOR]);
        $this->supervisorUser = Usuario::factory()->create(['perfil' => UserRole::EMPRESA]);
        $curso = Curso::create(['nome' => 'Curso', 'carga_horaria_estagio' => 2]);
        $turma = Turma::create(['curso_id' => $curso->id, 'nome' => 'Turma', 'ano' => 2026, 'semestre' => 1]);
        $aluno = Aluno::create(['usuario_id' => $this->alunoUser->id, 'turma_id' => $turma->id, 'matricula' => 'A1', 'cpf' => '12345678901']);
        $professor = ProfessorOrientador::create(['usuario_id' => $this->professorUser->id, 'siape_matricula' => 'P1', 'departamento_area' => 'TI', 'max_orientados' => 1]);
        $empresa = EmpresaConcedente::create(['cnpj' => '12345678000190', 'razao_social' => 'Empresa', 'endereco_completo' => 'Rua', 'representante_legal' => 'Responsável', 'status_convenio' => 'ATIVO']);
        $empresa->convenio()->create(['status' => 'ATIVO', 'data_inicio' => Convenio::hoje()->subDay(), 'data_vencimento' => Convenio::hoje()->addYear()]);
        $supervisor = SupervisorEmpresa::create(['empresa_concedente_id' => $empresa->id, 'usuario_id' => $this->supervisorUser->id, 'nome' => 'Supervisor', 'cargo' => 'Supervisor', 'formacao' => 'TI', 'telefone' => '123', 'email' => 'supervisor@example.test']);
        $this->payload = ['aluno_id' => $aluno->id, 'empresa_concedente_id' => $empresa->id, 'professor_orientador_id' => $professor->id, 'supervisor_empresa_id' => $supervisor->id, 'modalidade' => 'ORIENTADO', 'data_inicio' => now()->subDays(10)->toDateString(), 'data_termino' => now()->addDays(10)->toDateString(), 'carga_horaria_diaria' => 6, 'carga_horaria_semanal' => 15, 'meta_horas_tce' => 200];
        $this->payload['cargo'] = 'Desenvolvimento';
        $this->payload['termo_formalizado'] = UploadedFile::fake()->create('termo.pdf', 10, 'application/pdf');
        $this->withHeaders(['Accept' => 'application/json']);
        Storage::fake('local');
    }

    private function stage(): Estagio
    {
        // Fixture em rascunho para testar o fluxo documental desde o início.
        // A criação HTTP com termo obrigatório é coberta em EstagioContratoTest.
        $this->actingAs($this->diretor, 'sanctum');
        $dados = $this->payload;
        unset($dados['termo_formalizado']);

        return app(EstagioService::class)->criar($dados);
    }

    private function prepare(Estagio $estagio): void
    {
        $base = '/api/estagios/'.$estagio->id;
        $this->actingAs($this->alunoUser, 'sanctum')->putJson($base.'/complementos/apolice', ['numero_apolice' => '123', 'nome_seguradora' => 'Seguro'])->assertOk();
        $this->putJson($base.'/complementos/plano', ['objetivos' => 'Aprender', 'atividades_previstas' => 'Programar', 'cronograma' => 'Semanal'])->assertOk();
        foreach (['TCE', 'PLANO_ATIVIDADES', 'FICHA_MATRICULA'] as $tipo) {
            $documento = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/documentos', ['tipo' => $tipo, 'arquivo' => UploadedFile::fake()->create('arquivo.pdf', 10, 'application/pdf')])->assertCreated()->assertJsonMissingPath('data.arquivo_path')->json('data.id');
            if (in_array($tipo, ['TCE', 'PLANO_ATIVIDADES'], true)) {
                $this->actingAs($this->professorUser, 'sanctum')->postJson($base.'/documentos/'.$documento.'/arquivo-orientador', [
                    'arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf'),
                ])->assertOk();
            }
            $this->actingAs($this->professorUser, 'sanctum')->patchJson($base.'/documentos/'.$documento.'/analise', ['status' => 'DEFERIDO'])->assertOk();
            if (in_array($tipo, ['TCE', 'PLANO_ATIVIDADES'], true)) {
                $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$documento.'/analise', ['status' => 'DEFERIDO'])->assertOk();
            }
        }
    }

    public function test_certidao_oficial_exige_conclusao_homologada_e_registra_pdf_verificavel(): void
    {
        config(['app.url' => 'https://sage.example.test']);
        $estagio = $this->stage();
        $rota = "/api/estagios/{$estagio->id}/gerar-certidao-pdf";
        $status = "/api/estagios/{$estagio->id}/status";

        $this->getJson($rota)->assertUnprocessable()->assertJsonValidationErrors('estagio');
        $estagio->update(['status' => StatusEstagio::CONCLUIDO]);
        $this->getJson($rota)->assertUnprocessable()->assertJsonValidationErrors('estagio');
        $estagio->update(['status' => StatusEstagio::EM_ANDAMENTO, 'meta_horas_tce' => 2.5]);
        $this->patchJson($status, ['status' => 'CONCLUIDO'])->assertUnprocessable();

        $estagio->frequencias()->forceCreate(['data' => now()->toDateString(), 'hora_entrada' => '08:00',
            'hora_saida' => '10:30', 'horas_diarias' => 2.5, 'assinado_supervisor' => true]);
        $this->patchJson($status, ['status' => 'CONCLUIDO'])->assertUnprocessable();
        foreach (['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO', 'AVALIACAO_ALUNO', 'AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA'] as $tipo) {
            $estagio->documentos()->create(['tipo' => $tipo, 'status' => 'DEFERIDO']);
        }
        $this->actingAs(Usuario::factory()->create(), 'sanctum')->patchJson($status, ['status' => 'CONCLUIDO'])->assertForbidden();
        $this->actingAs($this->alunoUser, 'sanctum')->patchJson($status, ['status' => 'CONCLUIDO'])->assertOk();
        $this->getJson($rota)->assertUnprocessable()->assertJsonValidationErrors('estagio');
        $this->assertNull($estagio->fresh()->homologado_em);

        $estagio->aluno->turma->curso->update(['carga_horaria_estagio' => 3]);
        $this->actingAs($this->diretor, 'sanctum')->patchJson($status, ['status' => 'CONCLUIDO'])->assertUnprocessable();
        $estagio->aluno->turma->curso->update(['carga_horaria_estagio' => 2]);
        $this->actingAs($this->diretor, 'sanctum')->patchJson($status, ['status' => 'CONCLUIDO'])->assertOk()
            ->assertJsonPath('data.homologado_por', $this->diretor->id)->assertJsonPath('data.horas_homologadas', '2.50');
        $this->patchJson($status, ['status' => 'CONCLUIDO'])->assertOk();
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('historico_estagios')
            ->where('estagio_id', $estagio->id)->where('status_novo', 'CONCLUIDO')->where('usuario_id', $this->diretor->id)->count());
        $this->getJson("/api/estagios/{$estagio->id}")->assertOk()->assertJsonPath('data.certidao_disponivel', true);
        $this->actingAs($this->professorUser, 'sanctum')->getJson($rota)->assertForbidden();
        $this->actingAs(Usuario::factory()->create(), 'sanctum')->getJson($rota)->assertForbidden();

        $pdf = $this->actingAs($this->alunoUser, 'sanctum')->get($rota)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertDownload("certidao-estagio-{$estagio->id}.pdf");
        $bytes = $pdf->streamedContent();
        $hash = $pdf->headers->get('X-Documento-Hash');
        $registro = $pdf->headers->get('X-Documento-Registro');
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertStringContainsString("https://sage.example.test/api/public/validar-documento/$hash", $bytes);
        $this->assertSame(hash('sha256', $bytes), $pdf->headers->get('X-Documento-SHA256'));
        $reemitido = $this->get($rota)->assertOk()->assertHeader('X-Documento-Hash', $hash)->streamedContent();
        $this->assertSame(hash('sha256', $bytes), hash('sha256', $reemitido));
        $this->assertDatabaseCount('documentos_gerados', 1);

        config(['app.url' => 'https://documentos.sage.example.test']);
        $atualizado = $this->get($rota)->assertOk();
        $novoHash = $atualizado->headers->get('X-Documento-Hash');
        $this->assertNotSame($hash, $novoHash);
        $this->assertTrue(str_contains($atualizado->streamedContent(), "https://documentos.sage.example.test/api/public/validar-documento/$novoHash"));

        auth()->forgetGuards();
        $this->getJson($rota)->assertUnauthorized();
        $this->getJson("/api/public/validar-documento/$hash")->assertOk()
            ->assertJsonPath('data.autentico', true)->assertJsonPath('data.oficial', true)
            ->assertJsonPath('data.registro', $registro)->assertJsonPath('data.discente', $this->alunoUser->nome)
            ->assertJsonPath('data.horas_validadas', '2.50')->assertJsonPath('data.sha256_pdf', hash('sha256', $bytes))
            ->assertJsonMissingPath('data.matricula')->assertJsonMissingPath('data.cpf')->assertJsonMissingPath('data.email');
        $this->getJson('/api/public/validar-documento/'.str_repeat('0', 64))->assertNotFound();
    }

    public function test_direcao_pode_homologar_conclusao_legada_com_relatorio_anterior_aprovado(): void
    {
        $estagio = $this->stage();
        $estagio->update(['status' => StatusEstagio::CONCLUIDO]);
        $estagio->frequencias()->forceCreate(['data' => now()->toDateString(), 'hora_entrada' => '08:00',
            'hora_saida' => '10:00', 'horas_diarias' => 2, 'assinado_supervisor' => true]);
        $status = "/api/estagios/{$estagio->id}/status";
        $this->patchJson($status, ['status' => 'CONCLUIDO'])->assertUnprocessable();

        $estagio->relatorio()->create(['resumo_atividades' => 'Atividades', 'relacao_teoria_pratica' => 'Aplicação', 'aprovado' => true]);
        $this->patchJson($status, ['status' => 'CONCLUIDO'])->assertOk()->assertJsonPath('data.horas_homologadas', '2.00');
        $this->assertTrue($estagio->fresh()->conclusaoHomologada());
    }

    public function test_tce_gera_minuta_sem_validade_e_preserva_via_deferida(): void
    {
        $estagio = $this->stage();
        $rota = "/api/estagios/{$estagio->id}/gerar-tce-pdf";
        $minuta = $this->get($rota)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("tce-minuta-{$estagio->id}.pdf");
        $this->assertStringStartsWith('%PDF-', $minuta->streamedContent());
        $hashMinuta = $minuta->headers->get('X-Documento-Hash');
        $this->getJson("/api/public/validar-documento/$hashMinuta")->assertOk()
            ->assertJsonPath('data.oficial', false)->assertJsonPath('data.discente', null);

        $via = "%PDF-1.4\nPDF arquivado pela Direção\n%%EOF";
        Storage::disk('local')->put('documentos/tce-original.pdf', $via);
        $estagio->documentos()->forceCreate(['tipo' => 'TCE', 'status' => 'DEFERIDO',
            'arquivo_direcao_path' => 'documentos/tce-original.pdf']);
        $tce = $this->actingAs($this->alunoUser, 'sanctum')->get($rota)->assertOk()
            ->assertDownload("tce-homologado-{$estagio->id}.pdf");
        $this->assertSame($via, $tce->streamedContent());
        $hashTce = $tce->headers->get('X-Documento-Hash');
        $this->assertNotSame($hashMinuta, $hashTce);
        $this->getJson("/api/public/validar-documento/$hashTce")->assertOk()->assertJsonPath('data.oficial', true)
            ->assertJsonPath('data.tipo', 'TCE_HOMOLOGADO')->assertJsonPath('data.sha256_pdf', hash('sha256', $via));
        $comprovante = $this->get("$rota?comprovante=1")->assertOk()
            ->assertDownload("comprovante-tce-{$estagio->id}.pdf");
        $this->assertStringContainsString("/api/public/validar-documento/$hashTce", $comprovante->getContent());
    }

    public function test_email_documental_respeita_a_aprovacao_final_e_o_responsavel_pela_correcao(): void
    {
        Queue::fake();
        $stage = $this->stage();
        $id = $this->actingAs($this->alunoUser, 'sanctum')->post('/api/documentos', [
            'estagio_id' => $stage->id, 'tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 10, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('data.status', 'AGUARDANDO_ORIENTADOR')->json('data.id');
        Queue::assertPushed(EnviarEmailConfirmacaoSubmissaoJob::class, fn ($job) => $job->evento->destinatarioId === $this->alunoUser->id);
        $analise = "/api/documentos/{$id}/analise";
        $reenvio = "/api/documentos/{$id}/reenvio";
        $this->actingAs($this->professorUser, 'sanctum')
            ->patchJson($analise, ['status' => 'correcao_solicitada', 'motivo' => 'Corrija os dados de identificação.'])->assertOk();
        Queue::assertPushed(EnviarEmailStatusDocumentoJob::class, fn ($job) => $job->evento->template === 'correcao_solicitada'
            && $job->evento->destinatarioId === $this->alunoUser->id);
        $this->getJson($reenvio)->assertNotFound();
        $id = $this->actingAs($this->alunoUser, 'sanctum')->post($reenvio, ['arquivo' => UploadedFile::fake()->create('tce-corrigido.pdf', 10, 'application/pdf')])
            ->assertCreated()->assertJsonPath('data.status', 'AGUARDANDO_ORIENTADOR')->json('data.id');
        Queue::assertPushed(EnviarEmailConfirmacaoSubmissaoJob::class, fn ($job) => $job->evento->documentoId === $id
            && $job->evento->template === 'reenvio');
        $this->actingAs($this->professorUser, 'sanctum')->postJson("/api/estagios/{$stage->id}/documentos/{$id}/arquivo-orientador", [
            'arquivo' => UploadedFile::fake()->create('tce-revisado.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $analise = "/api/documentos/{$id}/analise";
        $this->patchJson($analise, ['status' => 'aprovado'])->assertOk()->assertJsonPath('data.status', 'EM_ANALISE');
        Queue::assertNotPushed(EnviarEmailStatusDocumentoJob::class, fn ($job) => $job->evento->template === 'aprovado');
        $this->actingAs($this->diretor, 'sanctum')->patchJson($analise, ['status' => 'aprovado'])
            ->assertOk()->assertJsonPath('data.status', 'DEFERIDO');
        Queue::assertPushed(EnviarEmailStatusDocumentoJob::class, fn ($job) => $job->evento->template === 'aprovado'
            && $job->evento->documentoId === $id && $job->evento->destinatarioId === $this->alunoUser->id);
    }

    public function test_document_catalog_separates_attachment_from_submission(): void
    {
        $stage = $this->stage();
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->alunoUser, 'sanctum');
        $this->getJson($base.'/catalogo-documentos')->assertOk()->assertJsonCount(6, 'data');
        $stage->empresa->update(['telefone' => '38999999999']);
        $stage->empresa->update(['nome_fantasia' => 'Empresa Exemplo', 'cpf_representante' => '12345678901',
            'dados_documentais' => ['complemento' => 'Sala 2', 'identidade_responsavel' => 'MG123456']]);
        $campos = $this->getJson($base.'/modelos-documentos/PLANO_ATIVIDADES')->assertOk()->json('data');
        $telefone = collect($campos)->firstWhere('rotulo', 'Telefone da concedente');
        $this->assertSame('38999999999', $telefone['valor']);
        $this->assertFalse($telefone['editavel']);
        $this->assertSame('Sala 2', collect($campos)->firstWhere('rotulo', 'Complemento da concedente')['valor']);
        $this->assertSame('MG123456', collect($campos)->firstWhere('rotulo', 'Identidade do responsável legal')['valor']);
        $this->assertFalse(collect($campos)->firstWhere('rotulo', 'CPF do responsável legal')['editavel']);
        $this->patchJson($base.'/modelos-documentos/PLANO_ATIVIDADES', [
            'campos' => ['Cidade da concedente' => 'Outro município'],
        ])->assertUnprocessable();

        $this->getJson($base.'/catalogo-documentos')->assertJsonPath('data.2.editavel', false);
        $stage->update(['meta_horas_tce' => 2]);
        $stage->frequencias()->create(['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00', 'horas_diarias' => 2, 'assinado_supervisor' => true]);
        $this->getJson($base.'/catalogo-documentos')->assertJsonPath('data.2.editavel', true);
        $avaliacaoCampos = $this->getJson($base.'/modelos-documentos/AVALIACAO_ALUNO')->assertOk()->json('data');
        $this->assertSame('Empresa', collect($avaliacaoCampos)->firstWhere('rotulo', 'Empresa concedente')['valor']);
        $this->assertSame('12345678000190', collect($avaliacaoCampos)->firstWhere('rotulo', 'CNPJ da concedente')['valor']);
        $this->get($base.'/modelos-documentos/AVALIACAO_ALUNO?pdf=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->patchJson($base.'/modelos-documentos/AVALIACAO_ALUNO', ['campos' => ['Dedicação pessoal (%)' => '90']])->assertOk();
        $avaliacaoId = $this->postJson($base.'/documentos/arquivo', [
            'tipo' => 'AVALIACAO_ALUNO', 'arquivo' => UploadedFile::fake()->create('avaliacao.pdf', 10, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('data.status', 'PENDENTE')->json('data.id');
        $this->postJson($base.'/documentos/'.$avaliacaoId.'/encaminhar')->assertOk()->assertJsonPath('data.status', 'EM_ANALISE');
        $this->actingAs($this->diretor, 'sanctum')->getJson('/api/diretor/documentos-estagio')->assertOk()
            ->assertJsonFragment(['id' => $avaliacaoId, 'tipo' => 'AVALIACAO_ALUNO']);
        $this->actingAs($this->alunoUser, 'sanctum');
        $this->patchJson($base.'/modelos-documentos/AVALIACAO_EMPRESA', ['campos' => ['Iniciativa' => 'Boa']])->assertForbidden();
        $this->patchJson($base.'/modelos-documentos/PLANO_ATIVIDADES', ['campos' => ['Horários de trabalho' => '08:00–11:00']])->assertOk();
        $this->get($base.'/modelos-documentos/PLANO_ATIVIDADES?pdf=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $id = $this->postJson($base.'/documentos/arquivo', [
            'tipo' => 'PLANO_ATIVIDADES', 'arquivo' => UploadedFile::fake()->create('plano.pdf', 10, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('data.status', 'PENDENTE')->json('data.id');
        $this->getJson($base.'/catalogo-documentos')->assertJsonPath('data.0.documento.id', $id);
        $this->postJson($base.'/documentos/'.$id.'/encaminhar')->assertOk()->assertJsonPath('data.status', 'AGUARDANDO_ORIENTADOR');
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])->assertUnprocessable();
        $uploadOrientador = $base.'/documentos/'.$id.'/arquivo-orientador';
        $this->postJson($uploadOrientador, ['arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->actingAs($this->professorUser, 'sanctum')->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])
            ->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->actingAs($this->professorUser, 'sanctum')->postJson($uploadOrientador, [
            'arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $this->assertNotNull(\App\Models\Documento::findOrFail($id)->arquivo_orientador_path);
        $this->actingAs($this->professorUser, 'sanctum')->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])->assertOk()->assertJsonPath('data.status', 'EM_ANALISE');
        $this->postJson($uploadOrientador, ['arquivo' => UploadedFile::fake()->create('tarde.pdf', 10, 'application/pdf')])->assertUnprocessable();
        $uploadDirecao = $base.'/documentos/'.$id.'/arquivo-direcao';
        $this->postJson($uploadDirecao, ['arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->actingAs($this->professorUser, 'sanctum')->postJson($uploadDirecao, ['arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->actingAs($this->diretor, 'sanctum')->postJson($uploadDirecao, [
            'arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $documento = \App\Models\Documento::findOrFail($id);
        $this->assertNotSame($documento->arquivo_path, $documento->arquivo_direcao_path);
        Storage::disk('local')->assertExists([$documento->arquivo_path, $documento->arquivo_direcao_path]);
        $this->actingAs($this->diretor, 'sanctum')->getJson('/api/diretor/documentos-estagio')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])->assertOk();

        $ficha = \App\Models\Documento::create([
            'aluno_id' => $stage->aluno_id, 'tipo' => 'FICHA_MATRICULA', 'status' => 'PENDENTE',
        ]);
        $this->getJson('/api/diretor/documentos-estagio?aluno_id='.$stage->aluno_id)
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.id', $ficha->id)
            ->assertJsonPath('data.0.pode_analisar', false);
        $this->getJson('/api/diretor/documentos-estagio?aluno_id='.($stage->aluno_id + 1))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->alunoUser, 'sanctum')->getJson('/api/diretor/documentos-estagio')->assertForbidden();

    }

    public function test_complete_workflow_preserves_fractional_hours_and_audit(): void
    {
        $stage = $this->stage();
        $stage->update(['meta_horas_tce' => 2.5]);
        $base = '/api/estagios/'.$stage->id;
        $this->assertSame(StatusEstagio::RASCUNHO, $stage->status);
        $this->prepare($stage);
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $frequency = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/frequencias', ['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:30'])->assertCreated()->json('data.id');
        $this->assertEquals(0, $stage->horasCumpridas());
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias/'.$frequency.'/assinatura')->assertOk();
        $this->assertEquals(2.5, $stage->horasCumpridas());
        $this->assertEquals(2.5, $stage->aluno->carga_horaria_cumprida);
        $this->assertEquals(0, $stage->aluno->cargaHorariaRestante());
        $this->actingAs($this->alunoUser, 'sanctum')->putJson($base.'/frequencias/'.$frequency, ['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '09:00'])->assertUnprocessable();
        $this->putJson($base.'/complementos/relatorio', ['resumo_atividades' => 'Atividades', 'relacao_teoria_pratica' => 'Aplicação'])->assertOk();
        $this->actingAs($this->professorUser, 'sanctum')->postJson($base.'/relatorio/aprovacao')->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum')->patchJson($base.'/status', ['status' => 'CONCLUIDO'])->assertUnprocessable();
        $relatorio = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/documentos/arquivo', ['tipo' => 'RELATORIO_ESTAGIO', 'arquivo' => UploadedFile::fake()->create('relatorio.pdf', 10, 'application/pdf')])->assertCreated()->json('data.id');
        $this->postJson($base.'/documentos/'.$relatorio.'/encaminhar')->assertOk()->assertJsonPath('data.status', 'AGUARDANDO_ORIENTADOR');
        $this->actingAs($this->professorUser, 'sanctum')->patchJson($base.'/documentos/'.$relatorio.'/analise', ['status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Revisar introdução'])->assertOk()->assertJsonPath('data.etapa', 'aluno');
        $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/catalogo-documentos')->assertOk()->assertJsonPath('data.4.editavel', true);
        $this->postJson($base.'/documentos/arquivo', ['tipo' => 'RELATORIO_ESTAGIO', 'arquivo' => UploadedFile::fake()->create('relatorio-corrigido.pdf', 10, 'application/pdf')])->assertCreated()->assertJsonPath('data.id', $relatorio);
        $this->postJson($base.'/documentos/'.$relatorio.'/encaminhar')->assertOk();
        $this->actingAs($this->professorUser, 'sanctum')->postJson($base.'/documentos/'.$relatorio.'/arquivo-orientador', ['arquivo' => UploadedFile::fake()->create('revisado.pdf', 10, 'application/pdf')])->assertOk();
        $this->patchJson($base.'/documentos/'.$relatorio.'/analise', ['status' => 'DEFERIDO'])->assertOk()->assertJsonPath('data.status', 'EM_ANALISE');
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$relatorio.'/analise', [
            'status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Rever conclusão', 'destinatario' => 'orientador',
        ])->assertOk()->assertJsonPath('data.etapa', 'orientador');
        $this->actingAs($this->professorUser, 'sanctum')->postJson($base.'/documentos/'.$relatorio.'/arquivo-orientador', ['arquivo' => UploadedFile::fake()->create('revisao-final.pdf', 10, 'application/pdf')])->assertOk();
        $this->patchJson($base.'/documentos/'.$relatorio.'/analise', ['status' => 'DEFERIDO'])->assertOk()->assertJsonPath('data.etapa', 'diretor');
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$relatorio.'/analise', ['status' => 'DEFERIDO'])->assertOk();
        foreach (['AVALIACAO_ALUNO' => $this->alunoUser, 'AVALIACAO_EMPRESA' => $this->supervisorUser] as $tipo => $autor) {
            $doc = $this->actingAs($autor, 'sanctum')->postJson($base.'/documentos/arquivo', ['tipo' => $tipo, 'arquivo' => UploadedFile::fake()->create('avaliacao.pdf', 10, 'application/pdf')])->assertCreated()->json('data.id');
            $this->postJson($base.'/documentos/'.$doc.'/encaminhar')->assertOk()->assertJsonPath('data.etapa', $tipo === 'AVALIACAO_EMPRESA' ? 'aluno' : null);
            if ($tipo === 'AVALIACAO_EMPRESA') {
                $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$doc.'/analise', ['status' => 'DEFERIDO'])->assertUnprocessable();
                $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/catalogo-documentos')->assertOk()->assertJsonPath('data.3.pode_encaminhar', false);
                $this->postJson($base.'/documentos/'.$doc.'/encaminhar')->assertUnprocessable()->assertJsonValidationErrors('arquivo');
                $this->postJson($base.'/documentos/arquivo', ['tipo' => $tipo, 'arquivo' => UploadedFile::fake()->create('avaliacao-aluno.pdf', 10, 'application/pdf')])->assertCreated()->assertJsonPath('data.id', $doc);
                $this->getJson($base.'/catalogo-documentos')->assertOk()->assertJsonPath('data.3.pode_encaminhar', true);
                $this->postJson($base.'/documentos/'.$doc.'/encaminhar')->assertOk()->assertJsonPath('data.etapa', 'diretor');
                $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$doc.'/analise', ['status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Corrigir dados', 'destinatario' => 'aluno'])->assertOk()->assertJsonPath('data.etapa', 'aluno');
                $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/catalogo-documentos')->assertOk()->assertJsonPath('data.3.editavel', true);
                $this->postJson($base.'/documentos/arquivo', ['tipo' => $tipo, 'arquivo' => UploadedFile::fake()->create('avaliacao-corrigida.pdf', 10, 'application/pdf')])->assertCreated()->assertJsonPath('data.id', $doc);
                $this->postJson($base.'/documentos/'.$doc.'/encaminhar')->assertOk()->assertJsonPath('data.etapa', 'diretor');
            }
            $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$doc.'/analise', ['status' => 'DEFERIDO'])->assertOk();
        }
        $this->actingAs($this->alunoUser, 'sanctum')->patchJson($base.'/status', ['status' => 'CONCLUIDO'])->assertUnprocessable();
        $controle = $this->postJson($base.'/controle-frequencia/enviar-empresa')->assertCreated()->json('data.id');
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/documentos/arquivo', ['tipo' => 'CONTROLE_FREQUENCIA', 'arquivo' => UploadedFile::fake()->create('controle.pdf', 10, 'application/pdf')])->assertCreated();
        $this->postJson($base.'/documentos/'.$controle.'/encaminhar')->assertOk();
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$controle.'/analise', ['status' => 'DEFERIDO'])->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum')->patchJson($base.'/status', ['status' => 'CONCLUIDO'])->assertOk();
        $this->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertForbidden();
        $this->assertDatabaseHas('historico_estagios', ['estagio_id' => $stage->id, 'status_novo' => 'CONCLUIDO', 'usuario_id' => $this->alunoUser->id]);
        $this->assertDatabaseHas('diarios_frequencia', ['id' => $frequency, 'assinado_por' => $this->supervisorUser->id]);
        $this->assertDatabaseHas('documentos', ['estagio_id' => $stage->id, 'tipo' => 'RELATORIO_ESTAGIO', 'status' => 'DEFERIDO']);
    }

    public function test_login_logout_and_revoked_token(): void
    {
        $login = $this->postJson('/api/auth/login', ['email' => $this->diretor->email, 'password' => 'SenhaDeTeste123!'])->assertOk()->assertJsonMissingPath('data.usuario.password');
        $token = $login->json('data.token');
        $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_inactive_user_cannot_login_or_use_an_existing_token(): void
    {
        $token = $this->alunoUser->createToken('test')->plainTextToken;
        $this->alunoUser->update(['status' => 'inativo']);
        $this->postJson('/api/auth/login', ['email' => $this->alunoUser->email, 'password' => 'SenhaDeTeste123!'])->assertUnprocessable();
        $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'missing@example.test', 'password' => 'invalid'])->assertUnprocessable();
        }
        $this->postJson('/api/auth/login', ['email' => 'missing@example.test', 'password' => 'invalid'])->assertStatus(429)->assertJsonPath('success', false);
    }

    public function test_anonymous_and_wrong_role_cannot_access_administration(): void
    {
        $this->getJson('/api/usuarios')->assertUnauthorized()->assertJsonPath('success', false);
        $this->actingAs($this->alunoUser, 'sanctum')->getJson('/api/usuarios')->assertForbidden();
        $this->post('/api/estagios', $this->payload)->assertForbidden();
    }

    public function test_unrelated_users_cannot_read_or_mutate_another_stage(): void
    {
        $stage = $this->stage();
        foreach ([UserRole::ALUNO, UserRole::PROFESSOR, UserRole::EMPRESA] as $role) {
            $outsider = Usuario::factory()->create(['perfil' => $role]);
            $this->actingAs($outsider, 'sanctum')->getJson('/api/estagios/'.$stage->id)->assertForbidden();
            $listagem = $this->getJson('/api/estagios');
            if ($role === UserRole::EMPRESA) {
                $listagem->assertForbidden();
            } else {
                $listagem->assertOk()->assertJsonPath('meta.total', 0);
            }
            $this->postJson('/api/estagios/'.$stage->id.'/documentos', [])->assertForbidden();
        }
    }

    public function test_creation_rejects_invalid_company_supervisor_dates_and_status(): void
    {
        $this->actingAs($this->diretor, 'sanctum');
        $this->post('/api/estagios', $this->payload + ['status' => 'CONCLUIDO'])->assertUnprocessable();
        $this->post('/api/estagios', array_replace($this->payload, ['data_termino' => '2000-01-01']))->assertUnprocessable();
        EmpresaConcedente::first()->update(['status_convenio' => 'EXPIRADO']);
        EmpresaConcedente::first()->convenio()->update(['status' => 'EXPIRADO']);
        $this->post('/api/estagios', $this->payload)->assertUnprocessable();
        EmpresaConcedente::first()->update(['status_convenio' => 'ATIVO']);
        EmpresaConcedente::first()->convenio()->update(['status' => 'ATIVO']);
        $other = EmpresaConcedente::create(['cnpj' => '99999999000199', 'razao_social' => 'Outra', 'endereco_completo' => 'Rua', 'representante_legal' => 'Outro', 'status_convenio' => 'ATIVO']);
        $this->post('/api/estagios', array_replace($this->payload, ['empresa_concedente_id' => $other->id]))->assertUnprocessable();
    }

    public function test_activation_requires_documents_and_rechecks_professor_capacity(): void
    {
        $first = $this->stage();
        $second = $this->stage();
        $this->patchJson('/api/estagios/'.$first->id.'/status', ['status' => 'EM_ANDAMENTO'])->assertUnprocessable();
        $this->prepare($first);
        $this->prepare($second);
        $this->actingAs($this->diretor, 'sanctum')->patchJson('/api/estagios/'.$first->id.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $this->patchJson('/api/estagios/'.$second->id.'/status', ['status' => 'EM_ANDAMENTO'])->assertUnprocessable();
        $this->patchJson('/api/estagios/'.$first->id.'/status', ['status' => 'CONCLUIDO'])->assertUnprocessable();
    }

    public function test_document_adjustments_create_new_version_and_download_is_private(): void
    {
        $stage = $this->stage();
        $base = '/api/estagios/'.$stage->id;
        $id = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/documentos', ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 5, 'application/pdf')])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('documentos', ['id' => $id, 'status' => 'AGUARDANDO_ORIENTADOR']);
        $this->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])->assertForbidden();
        $this->actingAs($this->professorUser, 'sanctum')->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'NECESSITA_AJUSTES'])->assertUnprocessable();
        $this->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Corrigir datas'])->assertOk();
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])->assertUnprocessable();
        $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/documentos', ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 5, 'application/pdf')])->assertCreated();
        $this->getJson($base.'/documentos/'.$id.'/download')->assertOk();
        $outsider = Usuario::factory()->create();
        $this->actingAs($outsider, 'sanctum')->getJson($base.'/documentos/'.$id.'/download')->assertForbidden();
        $this->assertDatabaseCount('documentos', 2);
    }

    public function test_invalid_upload_and_duplicate_pending_document_leave_no_orphan_file(): void
    {
        $stage = $this->stage();
        $base = '/api/estagios/'.$stage->id.'/documentos';
        $this->actingAs($this->alunoUser, 'sanctum')->postJson($base, ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('malware.exe', 5, 'application/octet-stream')])->assertUnprocessable();
        $this->postJson($base, ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 5, 'application/pdf')])->assertCreated();
        $this->postJson($base, ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 5, 'application/pdf')])->assertUnprocessable();
        $this->assertCount(1, Storage::disk('local')->allFiles('documentos'));
    }

    public function test_frequency_rejects_outside_period_excess_and_duplicates(): void
    {
        $stage = $this->stage();
        $this->prepare($stage);
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum');
        $data = ['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00'];
        foreach ([['data' => now()->addDays(11)->toDateString()], ['data' => '2000-01-01'], ['hora_saida' => '18:00'], ['hora_saida' => '07:00'], ['horas_diarias' => 20], ['assinado_supervisor' => true]] as $invalid) {
            $this->postJson($base.'/frequencias', array_replace($data, $invalid))->assertUnprocessable();
        }
        $id = $this->postJson($base.'/frequencias', $data)->assertCreated()->json('data.id');
        $this->postJson($base.'/frequencias', $data)->assertUnprocessable();
        $this->postJson($base.'/frequencias/'.$id.'/assinatura')->assertForbidden();
    }

    public function test_empresa_registra_presenca_diaria_e_aluno_consulta_controle_em_pdf(): void
    {
        $stage = $this->stage();
        $this->prepare($stage);
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias', [
            'data' => now()->subDay()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00',
        ])->assertCreated()->assertJsonPath('data.assinado_supervisor', true);
        $this->postJson($base.'/frequencias', [
            'data' => now()->subDays(11)->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '09:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->postJson($base.'/frequencias', [
            'data' => now()->addDays(11)->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '09:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias', [
            'data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00',
            'segunda_entrada' => '13:00', 'segunda_saida' => '14:00',
        ])->assertCreated()->assertJsonPath('data.assinado_supervisor', true);
        $this->postJson($base.'/frequencias', [
            'data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '09:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->assertEquals(5, $stage->horasCumpridas());
        $this->assertEquals(5, $stage->aluno->carga_horaria_cumprida);
        $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/frequencias')
            ->assertOk()->assertJsonPath('data.horas_cumpridas', 5);
        $this->getJson('/api/dashboard/aluno')->assertOk()->assertJsonPath('data.progresso_horas.horas_cumpridas', 5);
        $this->get($base.'/controle-frequencia')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias', [
            'data' => now()->addDay()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '09:00',
        ])->assertCreated();
        $folha = $stage->frequenciasMensais()->create([
            'mes_competencia' => (int) now()->month, 'ano_competencia' => (int) now()->year,
            'total_horas_mes' => 3, 'arquivo_path' => 'folhas/exemplo.pdf', 'status' => 'PENDENTE',
        ]);
        $this->actingAs($this->professorUser, 'sanctum')->postJson('/api/frequencias-mensais/'.$folha->id.'/aprovar')
            ->assertUnprocessable()->assertJsonValidationErrors('frequencia');
    }

    public function test_frequencia_informa_em_portugues_a_ordem_dos_horarios(): void
    {
        $estagio = $this->stage();
        $rota = "/api/estagios/{$estagio->id}/frequencias";
        $dados = ['data' => today()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00'];
        $this->actingAs($this->supervisorUser, 'sanctum');

        $this->postJson($rota, [...$dados, 'hora_saida' => '07:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.hora_saida.0', 'O horário de saída deve ser posterior ao horário de entrada.');
        $this->postJson($rota, [...$dados, 'segunda_entrada' => '09:00', 'segunda_saida' => '11:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.segunda_entrada.0', 'A segunda entrada deve ser no mesmo horário da primeira saída ou depois.');
        $this->postJson($rota, [...$dados, 'segunda_entrada' => '13:00', 'segunda_saida' => '12:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.segunda_saida.0', 'A segunda saída deve ser posterior à segunda entrada.');
    }

    public function test_controle_com_meta_cumprida_passa_pela_empresa_e_pode_ser_corrigido_apos_devolucao(): void
    {
        $stage = $this->stage();
        $stage->update(['meta_horas_tce' => 2]);
        $this->prepare($stage);
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/controle-frequencia/enviar-empresa')->assertUnprocessable();
        $frequencia = $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias', [
            'data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00',
        ])->assertCreated();
        $this->assertTrue($frequencia->json('data.assinado_supervisor'));
        $documento = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/controle-frequencia/enviar-empresa')
            ->assertCreated()->assertJsonPath('data.etapa', 'empresa')->json('data.id');
        $this->postJson($base.'/controle-frequencia/enviar-empresa')->assertUnprocessable();
        $this->actingAs($this->supervisorUser, 'sanctum')->getJson($base.'/documentos/'.$documento.'/download')->assertOk();
        $this->postJson($base.'/documentos/'.$documento.'/encaminhar')->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->postJson($base.'/documentos/arquivo', ['tipo' => 'CONTROLE_FREQUENCIA', 'arquivo' => UploadedFile::fake()->create('controle-assinado.pdf', 10, 'application/pdf')])
            ->assertCreated()->assertJsonPath('data.id', $documento);
        $this->postJson($base.'/documentos/'.$documento.'/encaminhar')->assertOk()->assertJsonPath('data.etapa', 'diretor');
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$documento.'/analise', [
            'status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Corrigir assinatura',
        ])->assertOk()->assertJsonPath('data.etapa', 'empresa');
        $this->actingAs($this->supervisorUser, 'sanctum')->getJson($base.'/catalogo-documentos')
            ->assertOk()->assertJsonPath('data.4.editavel', true);
        $this->postJson($base.'/documentos/arquivo', ['tipo' => 'CONTROLE_FREQUENCIA', 'arquivo' => UploadedFile::fake()->create('controle-corrigido.pdf', 10, 'application/pdf')])->assertCreated();
        $this->postJson($base.'/documentos/'.$documento.'/encaminhar')->assertOk();
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$documento.'/analise', [
            'status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Atualizar dados', 'destinatario' => 'aluno',
        ])->assertOk()->assertJsonPath('data.etapa', 'aluno');
        $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/catalogo-documentos')->assertOk()->assertJsonPath('data.5.pode_iniciar', true);
        $this->postJson($base.'/controle-frequencia/enviar-empresa')->assertCreated()->assertJsonPath('data.id', $documento);
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/documentos/'.$documento.'/encaminhar')->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->postJson($base.'/documentos/arquivo', ['tipo' => 'CONTROLE_FREQUENCIA', 'arquivo' => UploadedFile::fake()->create('controle-final.pdf', 10, 'application/pdf')])->assertCreated();
        $this->postJson($base.'/documentos/'.$documento.'/encaminhar')->assertOk();
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/documentos/'.$documento.'/analise', ['status' => 'DEFERIDO'])->assertOk();
        $this->assertDatabaseHas('documentos', ['id' => $documento, 'tipo' => 'CONTROLE_FREQUENCIA', 'status' => 'DEFERIDO']);
    }

    public function test_avaliacao_da_empresa_so_pode_ser_enviada_apos_cumprir_as_horas_do_tce(): void
    {
        $stage = $this->stage();
        $stage->update(['status' => StatusEstagio::EM_ANDAMENTO, 'meta_horas_tce' => 2]);
        $base = '/api/estagios/'.$stage->id;
        $avaliacao = fn () => [
            'tipo' => 'AVALIACAO_EMPRESA',
            'arquivo' => UploadedFile::fake()->create('avaliacao.pdf', 10, 'application/pdf'),
        ];
        $catalogo = fn () => collect($this->getJson($base.'/catalogo-documentos')->assertOk()->json('data'))
            ->firstWhere('tipo', 'AVALIACAO_EMPRESA');

        $this->actingAs($this->supervisorUser, 'sanctum');
        $this->assertFalse($catalogo()['editavel']);
        $this->patchJson($base.'/modelos-documentos/AVALIACAO_EMPRESA', [
            'campos' => ['Iniciativa' => 'Atendeu às expectativas'],
        ])->assertForbidden();
        $this->postJson($base.'/documentos/arquivo', $avaliacao())->assertForbidden();

        $frequencia = $stage->frequencias()->create([
            'data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00',
            'horas_diarias' => 2, 'assinado_supervisor' => false,
        ]);
        $this->assertFalse($catalogo()['editavel']);
        $frequencia->forceFill(['assinado_supervisor' => true])->save();
        $this->assertTrue($catalogo()['editavel']);
        $id = $this->postJson($base.'/documentos/arquivo', $avaliacao())->assertCreated()->json('data.id');

        $stage->update(['meta_horas_tce' => 3]);
        $this->postJson($base.'/documentos/'.$id.'/encaminhar')->assertForbidden();
        $stage->update(['meta_horas_tce' => 2]);
        $this->postJson($base.'/documentos/'.$id.'/encaminhar')->assertOk()->assertJsonPath('data.etapa', 'aluno');
    }

    public function test_avaliacao_antiga_sem_etapa_pode_ser_devolvida_ao_aluno_para_novo_upload(): void
    {
        $stage = $this->stage();
        $stage->update(['status' => StatusEstagio::EM_ANDAMENTO, 'meta_horas_tce' => 2]);
        $stage->frequencias()->create(['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00', 'horas_diarias' => 2, 'assinado_supervisor' => true]);
        Storage::disk('local')->put('documentos/avaliacao-legada.pdf', '%PDF-1.4 teste');
        $documento = $stage->documentos()->create(['tipo' => 'AVALIACAO_EMPRESA', 'status' => 'EM_ANALISE']);
        $documento->forceFill(['arquivo_path' => 'documentos/avaliacao-legada.pdf', 'enviado_por' => $this->supervisorUser->id, 'etapa' => null])->save();
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->diretor, 'sanctum')->getJson('/api/diretor/documentos-estagio?aluno_id='.$stage->aluno_id)
            ->assertOk()->assertJsonFragment(['id' => $documento->id, 'tipo' => 'AVALIACAO_EMPRESA']);
        $this->patchJson($base.'/documentos/'.$documento->id.'/analise', [
            'status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Corrigir assinatura', 'destinatario' => 'aluno',
        ])->assertOk()->assertJsonPath('data.etapa', 'aluno');
        $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/catalogo-documentos')
            ->assertOk()->assertJsonPath('data.3.editavel', true)->assertJsonPath('data.3.pode_encaminhar', false);
        $this->postJson($base.'/documentos/arquivo', ['tipo' => 'AVALIACAO_EMPRESA',
            'arquivo' => UploadedFile::fake()->create('avaliacao-corrigida.pdf', 10, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('data.id', $documento->id);
        $this->postJson($base.'/documentos/'.$documento->id.'/encaminhar')->assertOk()->assertJsonPath('data.etapa', 'diretor');
    }

    public function test_relatorio_supervisionado_abre_apos_cumprir_meta_de_horas(): void
    {
        $stage = $this->stage();
        $base = '/api/estagios/'.$stage->id;
        $stage->update(['status' => StatusEstagio::EM_ANDAMENTO, 'data_termino' => now()->addDays(15)->toDateString()]);
        $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/catalogo-documentos')
            ->assertOk()->assertJsonPath('data.4.tipo', 'RELATORIO_ESTAGIO')->assertJsonPath('data.4.editavel', false);
        $this->patchJson($base.'/modelos-documentos/RELATORIO_ESTAGIO', ['campos' => ['Introdução' => 'Meu estágio']])->assertForbidden();

        $stage->update(['meta_horas_tce' => 2]);
        $stage->frequencias()->create(['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:00', 'horas_diarias' => 2, 'assinado_supervisor' => true]);
        $this->getJson($base.'/catalogo-documentos')->assertJsonPath('data.4.editavel', true);
        $this->patchJson($base.'/modelos-documentos/RELATORIO_ESTAGIO', ['campos' => ['Introdução' => 'Meu estágio']])->assertOk();
        $this->getJson($base.'/modelos-documentos/RELATORIO_ESTAGIO')->assertOk()->assertJsonFragment(['rotulo' => 'Introdução', 'valor' => 'Meu estágio', 'editavel' => true, 'opcoes' => [], 'percentual' => false]);
        $this->get($base.'/modelos-documentos/RELATORIO_ESTAGIO?pdf=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $stage->update(['status' => StatusEstagio::CONCLUIDO]);
        $this->getJson($base.'/catalogo-documentos')->assertJsonPath('data.4.editavel', false);
    }

    public function test_admin_crud_validation_and_token_revocation(): void
    {
        $this->actingAs($this->diretor, 'sanctum');
        $turma = Turma::firstOrFail();
        $id = $this->postJson('/api/usuarios', ['nome' => 'Novo', 'email' => 'novo@example.test', 'password' => 'SenhaSegura1234', 'perfil' => 'ALUNO', 'curso_id' => $turma->curso_id, 'turma_id' => $turma->id])->assertCreated()->assertJsonMissingPath('data.password')->json('data.id');
        $user = Usuario::find($id);
        $user->createToken('test');
        $this->patchJson('/api/usuarios/'.$id, ['status' => 'inativo'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->patchJson('/api/usuarios/'.$this->diretor->id, ['status' => 'inativo'])->assertUnprocessable();
        $this->patchJson('/api/usuarios/'.$id, ['perfil' => 'DIRETOR'])->assertUnprocessable();
        $this->getJson('/api/cursos?per_page=101')->assertUnprocessable();
        $this->postJson('/api/alunos', ['usuario_id' => $this->diretor->id, 'turma_id' => Turma::first()->id, 'matricula' => 'X', 'cpf' => '00000000000'])->assertUnprocessable();
        $this->getJson('/api/cursos')->assertOk();
    }

    public function test_terminal_stage_requires_reason_and_prevents_mutation(): void
    {
        $stage = $this->stage();
        $base = '/api/estagios/'.$stage->id;
        $this->patchJson($base.'/status', ['status' => 'ENCERRADO'])->assertUnprocessable();
        $this->patchJson($base.'/status', ['status' => 'ENCERRADO', 'motivo' => 'Desistência'])->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum')->putJson($base.'/complementos/apolice', ['numero_apolice' => 'x', 'nome_seguradora' => 'y'])->assertUnprocessable();
        $this->postJson($base.'/documentos', ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 5, 'application/pdf')])->assertUnprocessable();
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_error_envelope_for_missing_route_and_method(): void
    {
        $this->getJson('/api/nao-existe')->assertNotFound()->assertJsonPath('success', false);
        $this->postJson('/api/status')->assertStatus(405)->assertJsonPath('success', false);
    }

    public function test_seeder_is_idempotent_and_does_not_create_default_admin(): void
    {
        $this->seed();
        $this->seed();
        $this->assertDatabaseMissing('usuarios', ['email' => 'admin@sage.test']);
    }

    public function test_document_id_cannot_be_accessed_through_another_stage(): void
    {
        $first = $this->stage();
        $second = $this->stage();
        $id = $this->actingAs($this->alunoUser, 'sanctum')->postJson('/api/estagios/'.$first->id.'/documentos', ['tipo' => 'TCE', 'arquivo' => UploadedFile::fake()->create('tce.pdf', 5, 'application/pdf')])->assertCreated()->json('data.id');
        $this->getJson('/api/estagios/'.$second->id.'/documentos/'.$id.'/download')->assertNotFound();
        $this->actingAs($this->professorUser, 'sanctum')->patchJson('/api/estagios/'.$second->id.'/documentos/'.$id.'/analise', ['status' => 'DEFERIDO'])->assertNotFound();
        $this->getJson('/api/estagios/'.$first->id.'/documentos/'.$id.'/historico')->assertOk()->assertJsonPath('data.total', 1);
    }

    public function test_administrative_registrations_and_immutable_relationships(): void
    {
        $this->actingAs($this->diretor, 'sanctum');
        $course = $this->postJson('/api/cursos', ['nome' => 'Novo curso', 'carga_horaria_estagio' => 300])->assertCreated()->json('data.id');
        $this->postJson('/api/turmas', ['nome' => 'Turma sem curso', 'ano' => 2026, 'semestre' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('curso_id');
        $class = $this->postJson('/api/turmas', ['curso_id' => $course, 'nome' => 'Nova turma', 'ano' => 2026, 'semestre' => 2])->assertCreated()->json('data.id');
        $this->patchJson('/api/turmas/'.$class, ['nome' => 'Turma 2026.2', 'turno' => 'noturno'])
            ->assertOk()->assertJsonPath('data.curso_id', $course)->assertJsonPath('data.nome', 'Turma 2026.2');
        $user = Usuario::factory()->create();
        $student = $this->postJson('/api/alunos', ['usuario_id' => $user->id, 'turma_id' => $class, 'matricula' => 'NOVO', 'cpf' => '529.982.247-25'])->assertCreated()->assertJsonPath('data.cpf', '52998224725')->json('data.id');
        $this->patchJson('/api/alunos/'.$student, ['turma_id' => Turma::first()->id])->assertUnprocessable();
        $company = $this->postJson('/api/empresas', ['cnpj' => '12.abc.345/01de-35', 'razao_social' => 'Nova empresa', 'endereco_completo' => 'Rua', 'representante_legal' => 'Representante'])->assertCreated()->assertJsonPath('data.cnpj', '12ABC34501DE35')->json('data.id');
        $this->patchJson('/api/empresas/'.$company, ['status_convenio' => 'ATIVO'])->assertOk();
        $prof = Usuario::factory()->create(['perfil' => UserRole::PROFESSOR]);
        $this->postJson('/api/professores', ['usuario_id' => $prof->id, 'siape_matricula' => '7654321', 'departamento_area' => 'TI', 'max_orientados' => 2])->assertCreated();
        $supervisor = $this->postJson('/api/supervisores', ['empresa_concedente_id' => $company, 'nome' => 'Novo supervisor', 'cargo' => 'Supervisor', 'formacao' => 'TI', 'telefone' => '123', 'email' => 'novo@example.test'])->assertCreated()->json('data.id');
        $this->patchJson('/api/supervisores/'.$supervisor, ['usuario_id' => $this->supervisorUser->id])->assertOk();
        $this->getJson('/api/alunos/'.$student)->assertOk();
    }

    public function test_expired_stage_and_inactive_academic_records_are_rejected(): void
    {
        $stage = $this->stage();
        $this->prepare($stage);
        $stage->update(['data_termino' => now()->subDay()]);
        $this->actingAs($this->diretor, 'sanctum')->patchJson('/api/estagios/'.$stage->id.'/status', ['status' => 'EM_ANDAMENTO'])->assertUnprocessable();
        Turma::first()->update(['status' => 'encerrada']);
        $this->post('/api/estagios', $this->payload)->assertUnprocessable();
    }

    public function test_report_approval_and_evaluations_follow_roles_and_lock_after_approval(): void
    {
        $stage = $this->stage();
        $this->prepare($stage);
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum')->putJson($base.'/avaliacao', ['auto_avaliacao' => 'Aprendi'])->assertOk();
        $report = ['resumo_atividades' => 'Atividades', 'relacao_teoria_pratica' => 'Aplicação'];
        $this->putJson($base.'/complementos/relatorio', $report + ['aprovado' => true])->assertUnprocessable();
        $this->putJson($base.'/complementos/relatorio', $report)->assertOk();
        $this->postJson($base.'/relatorio/aprovacao')->assertForbidden();
        $this->actingAs($this->supervisorUser, 'sanctum')->putJson($base.'/avaliacao', ['nota_desempenho' => 11, 'conceito_atitude' => 'Bom', 'parecer_final' => 'Bom'])->assertUnprocessable();
        $this->putJson($base.'/avaliacao', ['nota_desempenho' => 9, 'conceito_atitude' => 'Bom', 'parecer_final' => 'Bom'])->assertOk();
        $this->actingAs($this->professorUser, 'sanctum')->postJson($base.'/relatorio/aprovacao')->assertOk();
        $this->actingAs($this->alunoUser, 'sanctum')->putJson($base.'/complementos/relatorio', $report)->assertUnprocessable();
    }

    public function test_professor_can_list_a_draft_without_supervisor_or_dates(): void
    {
        $estagio = $this->stage();
        $estagio->update(['supervisor_empresa_id' => null, 'data_inicio' => null, 'data_termino' => null]);

        $this->actingAs($this->professorUser, 'sanctum')->getJson('/api/orientador/meus-discentes')
            ->assertOk()
            ->assertJsonPath('data.0.estagios.0.id', $estagio->id)
            ->assertJsonPath('data.0.estagios.0.supervisor', null)
            ->assertJsonPath('data.0.estagios.0.data_inicio', null)
            ->assertJsonPath('data.0.estagios.0.data_termino', null);
    }

    public function test_director_assigns_and_transfers_orientation_and_access_follows_the_current_link(): void
    {
        $diretor = User::findOrFail($this->diretor->id);
        $primeiro = User::findOrFail($this->professorUser->id);
        $this->actingAs($diretor, 'sanctum');
        $usuarioId = $this->postJson('/api/usuarios', [
            'nome' => 'Professor Integração', 'email' => 'professor-integracao@ifnmg.edu.br',
            'password' => 'SenhaDeTeste123', 'perfil' => 'PROFESSOR', 'siape' => '9000101',
            'departamento' => 'Pesquisa', 'titulacao' => 'Mestre', 'maximoOrientandos' => 1,
        ])->assertCreated()->assertJsonPath('data.titulacao', 'Mestre')->json('data.id');
        $segundo = User::findOrFail($usuarioId);
        $novo = $segundo->professor()->firstOrFail();
        $this->assertNotSame($usuarioId, $novo->id);
        $this->putJson('/api/usuarios/'.$usuarioId, [
            'titulacao' => 'Doutor', 'departamento' => 'Pesquisa Aplicada',
        ])->assertOk()->assertJsonPath('data.titulacao', 'Doutor');
        $this->getJson('/api/orientadores')->assertOk()->assertJsonFragment([
            'id' => $novo->id, 'usuario_id' => $usuarioId, 'titulacao' => 'Doutor',
            'departamento' => 'Pesquisa Aplicada',
        ]);
        $id = $this->postJson('/api/estagios', array_diff_key($this->payload, ['professor_orientador_id' => true]))
            ->assertCreated()->json('data.id');
        $base = '/api/estagios/'.$id;

        $this->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertUnprocessable()
            ->assertJsonValidationErrors('professor_orientador_id');
        $this->getJson('/api/orientadores')->assertOk()
            ->assertJsonPath('data.discentes_sem_orientador.0.estagios.0.id', $id);
        $this->actingAs($primeiro, 'sanctum')->getJson($base)->assertForbidden();
        $this->patchJson($base.'/orientador', ['professor_orientador_id' => $novo->id])->assertForbidden();
        $this->getJson('/api/orientadores')->assertForbidden();

        $this->actingAs($diretor, 'sanctum')->patchJson($base.'/orientador', [
            'professor_orientador_id' => $this->payload['professor_orientador_id'],
        ])->assertOk()->assertJsonPath('data.professor_orientador_id', $this->payload['professor_orientador_id']);
        $this->getJson('/api/orientadores')->assertOk()->assertJsonCount(0, 'data.discentes_sem_orientador');

        $outroEstagio = $this->stage();
        $this->actingAs($primeiro, 'sanctum')->getJson('/api/orientador/meus-discentes')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonCount(2, 'data.0.estagios');
        $this->getJson($base)->assertOk();
        $this->actingAs($segundo, 'sanctum')->getJson($base)->assertForbidden();

        $documento = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/documentos', [
            'tipo' => 'RELATORIO_PARCIAL', 'arquivo' => UploadedFile::fake()->create('relatorio.pdf', 5, 'application/pdf'),
        ])->assertCreated()->json('data.id');
        $analise = $base.'/documentos/'.$documento.'/analise';
        $this->patchJson($base.'/orientador', ['professor_orientador_id' => $novo->id])->assertForbidden();
        $this->getJson('/api/orientador/meus-discentes')->assertForbidden();
        $this->actingAs($this->supervisorUser, 'sanctum')
            ->patchJson($base.'/orientador', ['professor_orientador_id' => $novo->id])->assertForbidden();

        $this->actingAs($diretor, 'sanctum')->patchJson($base.'/orientador', [
            'professor_orientador_id' => $novo->id,
        ])->assertOk();
        $this->getJson('/api/orientador/meus-discentes')->assertForbidden();
        $this->assertDatabaseHas('estagios', ['id' => $id, 'professor_orientador_id' => $novo->id]);

        $this->deleteJson($base.'/orientador')->assertOk()
            ->assertJsonPath('data.professor_orientador_id', null);
        $this->assertDatabaseHas('estagios', ['id' => $id, 'professor_orientador_id' => null]);
        $this->getJson('/api/orientadores')->assertOk()
            ->assertJsonPath('data.discentes_sem_orientador.0.estagios.0.id', $id);

        $this->patchJson($base.'/orientador', [
            'professor_orientador_id' => $novo->id,
        ])->assertOk();

        $this->actingAs($primeiro, 'sanctum')->getJson($base)->assertForbidden();
        $this->getJson($base.'/documentos')->assertForbidden();
        $this->patchJson($analise, ['status' => 'DEFERIDO'])->assertForbidden();
        $this->postJson($base.'/relatorio/aprovacao')->assertForbidden();
        $this->getJson('/api/orientador/meus-discentes?professor_orientador_id='.$novo->id)->assertOk()
            ->assertJsonCount(1, 'data.0.estagios')->assertJsonPath('data.0.estagios.0.id', $outroEstagio->id);

        $this->actingAs($segundo, 'sanctum')->getJson($base)->assertOk();
        $this->putJson('/api/usuarios/'.$usuarioId, ['titulacao' => 'Sem permissão'])->assertForbidden();
        $this->getJson('/api/orientador/meus-discentes')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'data.0.estagios')->assertJsonPath('data.0.estagios.0.id', $id)
            ->assertJsonPath('data.0.estagios.0.documentos.0.tem_arquivo', true)
            ->assertJsonMissingPath('data.0.estagios.0.documentos.0.arquivo_path');
        $this->patchJson($analise, ['status' => 'DEFERIDO'])->assertOk()->assertJsonPath('data.status', 'DEFERIDO');
    }

    public function test_orientation_validates_the_target_account_capacity_and_stage_state(): void
    {
        $this->getJson('/api/orientadores')->assertUnauthorized();
        $this->getJson('/api/orientador/meus-discentes')->assertUnauthorized();
        $cheio = $this->stage();
        $cheio->update(['status' => StatusEstagio::EM_ANDAMENTO]);
        $origem = User::factory()->create(['perfil' => UserRole::PROFESSOR]);
        $orientador = $origem->professor()->create(['siape_matricula' => 'P2', 'departamento_area' => 'Pesquisa', 'max_orientados' => 2]);
        $estagio = Estagio::create(array_replace($this->payload, ['professor_orientador_id' => $orientador->id, 'status' => StatusEstagio::RASCUNHO]));
        $estagio->update(['status' => StatusEstagio::EM_ANALISE]);
        $url = '/api/estagios/'.$estagio->id.'/orientador';
        $this->actingAs($this->diretor, 'sanctum');

        foreach ([[], ['professor_orientador_id' => 'abc'], ['professor_orientador_id' => 99999], [
            'professor_orientador_id' => $this->payload['professor_orientador_id'],
        ]] as $dados) {
            $this->patchJson($url, $dados)->assertUnprocessable()->assertJsonValidationErrors('professor_orientador_id');
        }
        $this->patchJson('/api/estagios/'.$cheio->id.'/orientador', [
            'professor_orientador_id' => $this->payload['professor_orientador_id'],
        ])->assertOk();
        $this->getJson('/api/orientadores')->assertOk()->assertJsonFragment([
            'departamento' => 'TI', 'disponivel' => false, 'estagios_ativos' => 1,
        ]);
        $this->assertDatabaseHas('estagios', ['id' => $estagio->id, 'professor_orientador_id' => $orientador->id]);

        $cheio->update(['status' => StatusEstagio::CONCLUIDO]);
        $this->patchJson('/api/estagios/'.$cheio->id.'/orientador', [
            'professor_orientador_id' => $orientador->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('estagio');
        $primeiro = User::findOrFail($this->professorUser->id);
        $primeiro->update(['status' => 'inativo', 'is_active' => false]);
        $this->patchJson($url, ['professor_orientador_id' => $this->payload['professor_orientador_id']])
            ->assertUnprocessable()->assertJsonValidationErrors('professor_orientador_id');
        $this->actingAs($primeiro, 'sanctum')->getJson('/api/orientador/meus-discentes')->assertForbidden();

        $semVinculo = User::factory()->professor()->create();
        $this->actingAs($semVinculo, 'sanctum')->getJson('/api/orientador/meus-discentes')->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Operação realizada com sucesso.', 'data' => [], 'errors' => []]);
    }

    public function test_cancellation_for_misconduct_preserves_stage_hours_and_blocks_frequency_changes(): void
    {
        Event::fake([EstagioCanceladoDesvioFuncaoEvent::class]);
        $stage = $this->stage();
        $this->prepare($stage);
        $base = '/api/estagios/'.$stage->id;
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'EM_ANDAMENTO'])->assertOk();
        $id = $this->actingAs($this->alunoUser, 'sanctum')->postJson($base.'/frequencias', ['data' => now()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '10:30'])->assertCreated()->json('data.id');
        $ontem = ['data' => today()->subDay()->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '09:00'];
        $pendente = $this->postJson($base.'/frequencias', $ontem)->assertCreated()->json('data.id');
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias/'.$id.'/assinatura')->assertOk();
        $this->postJson($base.'/frequencias/'.$id.'/assinatura')->assertUnprocessable();
        $this->assertEquals(2.5, $stage->aluno->carga_horaria_cumprida);
        $this->actingAs($this->diretor, 'sanctum')->patchJson($base.'/status', ['status' => 'CANCELADO_DESVIO_FUNCAO', 'motivo' => 'Atividade incompatível'])->assertOk();
        $this->assertSame(2.5, $stage->horasCumpridas());
        $this->assertSame(0.0, $stage->aluno->carga_horaria_cumprida);
        $this->assertDatabaseHas('diarios_frequencia', ['id' => $id, 'assinado_supervisor' => true]);
        $this->actingAs($this->alunoUser, 'sanctum')->getJson($base.'/frequencias')
            ->assertOk()->assertJsonPath('data.horas_cumpridas', 2.5);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.progresso.horas_cumpridas', 0);
        $this->postJson($base.'/frequencias', array_replace($ontem, ['data' => today()->subDays(2)->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors('frequencia');
        $this->putJson($base.'/frequencias/'.$pendente, $ontem)
            ->assertUnprocessable()->assertJsonValidationErrors('frequencia');
        $this->actingAs($this->supervisorUser, 'sanctum')->postJson($base.'/frequencias/'.$pendente.'/assinatura')
            ->assertUnprocessable()->assertJsonValidationErrors('frequencia');
        $this->assertDatabaseHas('diarios_frequencia', ['id' => $pendente, 'assinado_supervisor' => false]);
        Event::assertDispatchedTimes(EstagioCanceladoDesvioFuncaoEvent::class, 1);
    }
}
