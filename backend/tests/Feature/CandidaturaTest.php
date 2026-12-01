<?php

namespace Tests\Feature;

use App\Enums\StatusConvenio;
use App\Enums\StatusCurso;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Estagio;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\User;
use App\Models\Vaga;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('empresa')]
class CandidaturaTest extends TestCase
{
    use RefreshDatabase;

    public function test_vitrine_so_exibe_vagas_publicadas_e_aplica_filtros(): void
    {
        $vaga = $this->vaga();
        $outra = $this->vaga(['titulo' => 'Design', 'modalidade' => 'remoto']);
        $rascunho = $this->vaga();
        $rascunho->forceFill(['status' => 'rascunho'])->save();
        $pausada = $this->vaga();
        $pausada->forceFill(['status' => 'pausada'])->save();
        $encerrada = $this->vaga();
        $encerrada->forceFill(['status' => 'encerrada'])->save();
        $vencida = $this->vaga();
        $vencida->empresa->convenio->update(['data_vencimento' => Convenio::hoje()->subDay()]);
        $inativa = $this->vaga();
        $inativa->curso->update(['status' => StatusCurso::INATIVO]);

        $this->getJson('/api/vagas')->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonMissingPath('data.items.0.candidaturas')->assertJsonMissingPath('data.items.0.empresa_id');
        $this->getJson('/api/vagas?modalidade=remoto&busca=DESIGN')->assertOk()->assertJsonPath('data.items.0.id', $outra->id);
        $this->getJson('/api/vagas?curso_id='.$vaga->curso_id.'&busca=parceira')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $vaga->id);
        $this->getJson('/api/vagas?busca=%25')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/vagas/cursos')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/vagas/{$vaga->id}")->assertOk()->assertJsonPath('data.requisitos.0', 'PHP')
            ->assertJsonPath('data.status', 'ativa')->assertJsonPath('data.inscricoes_abertas', true);
        foreach ([$rascunho, $pausada, $encerrada, $vencida, $inativa] as $oculta) {
            $this->getJson("/api/vagas/{$oculta->id}")->assertNotFound();
        }
    }

    public function test_aluno_aplica_uma_vez_somente_ao_proprio_curso_e_consulta_o_historico(): void
    {
        Storage::fake('local');
        $vaga = $this->vaga();
        $aluno = $this->aluno($vaga->curso);
        $url = "/api/vagas/{$vaga->id}/candidatar";

        $this->postJson($url)->assertUnauthorized();
        $this->autenticar($vaga->empresa->user);
        $this->postJson($url)->assertForbidden();
        $this->autenticar(User::factory()->create());
        $this->post($url, $this->inscricao())->assertUnprocessable()->assertJsonValidationErrors('vaga');
        $this->autenticar($this->aluno($this->vaga()->curso)->usuario);
        $this->post($url, $this->inscricao())->assertUnprocessable()->assertJsonValidationErrors('vaga');

        $this->autenticar($aluno->usuario);
        $texto = UploadedFile::fake()->createWithContent('curriculo.pdf', 'texto');
        $this->post($url, ['curriculo' => new UploadedFile($texto->getPathname(), 'curriculo.pdf', 'application/pdf', UPLOAD_ERR_OK, true)])
            ->assertUnprocessable()->assertJsonValidationErrors(['curriculo', 'carta_apresentacao']);
        $this->post($url, $this->inscricao())->assertCreated()
            ->assertJsonPath('data.status', 'em_analise')->assertJsonPath('data.vaga.id', $vaga->id)
            ->assertJsonMissingPath('data.curriculo_path');
        $this->post($url, $this->inscricao())->assertConflict();
        $candidatura = Candidatura::sole();
        Storage::disk('local')->assertExists($candidatura->curriculo_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('curriculos'));

        $vaga->forceFill(['status' => 'pausada'])->save();
        $this->post($url, $this->inscricao())->assertNotFound();
        $this->getJson('/api/aluno/candidaturas?vaga_id='.$vaga->id)->assertOk()
            ->assertJsonPath('data.items.0.vaga.publicada', false)->assertJsonPath('data.curso.id', $vaga->curso_id);
        $this->autenticar($this->aluno($vaga->curso)->usuario);
        $this->getJson('/api/aluno/candidaturas')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_aluno_pode_concorrer_a_varias_vagas_retirar_uma_e_ser_aprovado_em_outra(): void
    {
        Storage::fake('local');
        $primeira = $this->vaga(['quantidade' => 2]);
        $segunda = $this->vaga(['curso_id' => $primeira->curso_id]);
        $terceira = $this->vaga(['curso_id' => $primeira->curso_id]);
        $aluno = $this->aluno($primeira->curso);
        $outro = $this->aluno($primeira->curso);
        $this->autenticar($aluno->usuario);
        foreach ([$primeira, $segunda, $terceira] as $vaga) {
            $ids[$vaga->id] = $this->post("/api/vagas/{$vaga->id}/candidatar", $this->inscricao())
                ->assertCreated()->json('data.id');
        }
        $this->getJson('/api/aluno/candidaturas')->assertOk()->assertJsonPath('data.total', 3);
        $retirada = '/api/aluno/candidaturas/'.$ids[$terceira->id];
        $this->autenticar($outro->usuario);
        $this->deleteJson($retirada)->assertNotFound();
        $idOutro = $this->post("/api/vagas/{$primeira->id}/candidatar", $this->inscricao())->assertCreated()->json('data.id');
        $this->autenticar($aluno->usuario);
        $this->deleteJson($retirada)->assertOk();
        $this->assertDatabaseHas('candidaturas', ['id' => $ids[$terceira->id], 'status' => 'retirada']);

        $this->autenticar($primeira->empresa->user);
        $this->patchJson('/api/empresa/candidaturas/'.$ids[$primeira->id].'/status', ['status' => 'aprovado'])->assertOk();
        $this->assertDatabaseHas('candidaturas', ['id' => $ids[$segunda->id], 'status' => 'retirada']);
        $this->autenticar($aluno->usuario);
        $this->getJson('/api/aluno/candidaturas?priorizar_aprovacao=1')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $ids[$primeira->id]);
        $this->getJson('/api/aluno/candidaturas?priorizar_aprovacao=1&status=retirada')->assertOk()
            ->assertJsonPath('data.total', 0);
        $this->autenticar($primeira->empresa->user);
        $this->getJson("/api/vagas/{$primeira->id}")->assertOk()->assertJsonPath('data.vagas_disponiveis', 1);
        $this->patchJson("/api/empresa/candidaturas/$idOutro/status", ['status' => 'aprovado'])->assertOk();
        $this->getJson("/api/vagas/{$primeira->id}")->assertNotFound();
        $this->getJson('/api/vagas')->assertOk()->assertJsonPath('data.total', 2);
        $this->autenticar($segunda->empresa->user);
        $this->patchJson('/api/empresa/candidaturas/'.$ids[$segunda->id].'/status', ['status' => 'aprovado'])->assertUnprocessable();
    }

    public function test_aluno_pode_reenviar_candidatura_retirada(): void
    {
        Storage::fake('local');
        $vaga = $this->vaga();
        $this->autenticar($this->aluno($vaga->curso)->usuario);
        $url = "/api/vagas/{$vaga->id}/candidatar";
        $id = $this->post($url, $this->inscricao())->assertCreated()->json('data.id');
        $this->deleteJson("/api/aluno/candidaturas/$id")->assertOk();
        $this->postJson($url, ['carta_apresentacao' => 'Nova inscrição'])->assertCreated()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.status', 'em_analise')
            ->assertJsonPath('data.carta_apresentacao', 'Nova inscrição')->assertJsonPath('data.curriculo', null);
        $this->assertDatabaseCount('candidaturas', 1);
        $this->post($url, $this->inscricao())->assertConflict();
    }

    public function test_candidatura_exige_perfil_completo_e_ficha_aprovada_pela_direcao(): void
    {
        Storage::fake('local');
        $vaga = $this->vaga();
        $aluno = $this->aluno($vaga->curso);
        $url = "/api/vagas/{$vaga->id}/candidatar";
        $this->autenticar($aluno->usuario);
        $dadosPerfil = $aluno->dados_perfil;
        $aluno->forceFill(['dados_perfil' => []])->save();
        $this->post($url, $this->inscricao())->assertUnprocessable()->assertJsonValidationErrors('vaga');
        $aluno->forceFill(['dados_perfil' => $dadosPerfil])->save();
        $aluno->hasMany(\App\Models\Documento::class)->where('tipo', 'FICHA_MATRICULA')->delete();
        $this->post($url, $this->inscricao())->assertUnprocessable()->assertJsonValidationErrors('vaga');

        $fichaId = $this->post('/api/aluno/ficha-matricula', [
            'arquivo' => UploadedFile::fake()->createWithContent('ficha.pdf', "%PDF-1.4\n%%EOF\n"),
        ])->assertCreated()->assertJsonPath('data.status', 'PENDENTE')->json('data.id');
        $this->post($url, $this->inscricao())->assertUnprocessable()->assertJsonValidationErrors('vaga');
        $this->postJson('/api/aluno/ficha-matricula/enviar')->assertOk()->assertJsonPath('data.status', 'EM_ANALISE');
        $mensagem = 'A ficha de matrícula precisa ser aprovada pela direção antes de você se candidatar.';
        $this->getJson('/api/aluno/candidaturas?vaga_id='.$vaga->id)->assertOk()
            ->assertJsonPath('data.impedimento_matricula', $mensagem);
        $this->post($url, $this->inscricao())->assertUnprocessable()->assertJsonPath('errors.vaga.0', $mensagem);
        $this->assertDatabaseCount('candidaturas', 0);

        $this->autenticar(User::factory()->diretor()->create());
        $this->patchJson("/api/diretor/fichas-matricula/{$fichaId}", ['status' => 'DEFERIDO'])
            ->assertOk()->assertJsonPath('data.status', 'DEFERIDO');
        $this->autenticar($aluno->usuario);
        $this->getJson('/api/aluno/candidaturas?vaga_id='.$vaga->id)->assertOk()
            ->assertJsonPath('data.impedimento_matricula', null);
        $this->post($url, $this->inscricao())->assertCreated();
        $this->post($url, $this->inscricao())->assertConflict();
    }

    public function test_aluno_com_estagio_em_andamento_nao_pode_se_candidatar_a_outra_vaga(): void
    {
        Storage::fake('local');
        $vaga = $this->vaga();
        $aluno = $this->aluno($vaga->curso);
        $estagio = Estagio::factory()->create(['aluno_id' => $aluno->id, 'status' => 'EM_ANDAMENTO']);
        $this->autenticar($aluno->usuario);

        $this->post("/api/vagas/{$vaga->id}/candidatar", $this->inscricao())
            ->assertUnprocessable()->assertJsonValidationErrors('vaga');
        $this->assertDatabaseCount('candidaturas', 0);

        $estagio->update(['status' => 'CONCLUIDO']);
        $this->post("/api/vagas/{$vaga->id}/candidatar", $this->inscricao())->assertCreated();
    }

    public function test_empresa_so_triage_suas_vagas_e_baixa_curriculo_privado(): void
    {
        Storage::fake('local');
        $vaga = $this->vaga();
        $vaga->update(['horario' => '08:00 às 12:00']);
        $aluno = $this->aluno($vaga->curso);
        $this->autenticar($aluno->usuario);
        $id = $this->post("/api/vagas/{$vaga->id}/candidatar", $this->inscricao())->assertCreated()->json('data.id');
        $lista = "/api/empresa/vagas/{$vaga->id}/candidatos";
        $detalhe = "/api/empresa/candidatos/{$id}";
        $status = "/api/empresa/candidaturas/{$id}/status";

        $this->getJson("$detalhe/curriculo")->assertForbidden();
        $this->autenticar(User::factory()->empresa()->create());
        $this->getJson($lista)->assertForbidden();
        $this->getJson($detalhe)->assertForbidden();
        $this->getJson("$detalhe/curriculo")->assertForbidden();
        $this->patchJson($status, ['status' => 'aprovado'])->assertForbidden();

        $this->autenticar($vaga->empresa->user);
        $this->getJson("$lista?busca=Nome&status=em_analise")->assertOk()
            ->assertJsonPath('data.items.0.id', $id)->assertJsonPath('data.metricas.em_analise', 1)
            ->assertJsonMissingPath('data.items.0.carta_apresentacao')->assertJsonMissingPath('data.items.0.curriculo');
        $this->getJson("$lista?status=reprovado")->assertOk()
            ->assertJsonPath('data.total', 0)->assertJsonPath('data.metricas.total', 1);
        $this->getJson($detalhe)->assertOk()->assertJsonPath('data.matricula', $aluno->matricula)
            ->assertJsonPath('data.carta_apresentacao', 'Gostaria de contribuir para a equipe.')
            ->assertJsonPath('data.curriculo.url', "$detalhe/curriculo")
            ->assertJsonMissingPath('data.curriculo_path')->assertJsonMissingPath('data.cpf');
        $this->getJson("$detalhe/curriculo")->assertOk()->assertDownload('curriculo.pdf')
            ->assertHeader('Content-Type', 'application/pdf');
        $this->putJson('/api/empresa/vagas/'.$vaga->id, [
            'data_inicio_prevista' => now()->addDay()->toDateString(),
            'data_termino_prevista' => now()->addMonths(2)->toDateString(),
            'carga_horaria_diaria' => 4,
            'meta_horas_tce' => 160,
            'supervisor' => ['nome' => 'Supervisora', 'cargo' => 'Analista', 'formacao' => 'TI',
                'telefone' => '38999999999', 'email' => 'supervisora@example.test'],
        ])->assertOk()->assertJsonPath('data.supervisor.nome', 'Supervisora');
        $this->patchJson($status, ['status' => 'outro'])->assertUnprocessable()->assertJsonValidationErrors('status');
        foreach (['aprovado', 'em_analise', 'reprovado'] as $novo) {
            $this->patchJson($status, ['status' => $novo])->assertOk()->assertJsonPath('data.status', $novo);
            if ($novo === 'aprovado') {
                $estagio = Estagio::where('candidatura_id', $id)->sole();
                $this->assertSame('RASCUNHO', $estagio->status->value);
                $this->assertSame($vaga->id, $estagio->candidatura->vaga_id);
                $this->assertSame('Supervisora', $estagio->supervisor->nome);
                $this->assertSame('ORIENTADO', $estagio->modalidade->value);
                $this->assertSame(now()->addDay()->toDateString(), $estagio->data_inicio->toDateString());
                $this->autenticar($aluno->usuario);
                $this->getJson('/api/estagios/'.$estagio->id)->assertOk()
                    ->assertJsonPath('data.candidatura_id', $id)->assertJsonPath('data.status', 'RASCUNHO');
                $this->getJson('/api/estagios/'.$estagio->id.'/catalogo-documentos')->assertOk()->assertJsonCount(6, 'data');
                $campos = $this->getJson('/api/estagios/'.$estagio->id.'/modelos-documentos/TCE')->assertOk()->json('data');
                $this->assertSame('08:00 às 12:00', collect($campos)->firstWhere('rotulo', 'Horários de trabalho')['valor']);
                $this->getJson('/api/aluno/candidaturas?excluir_aprovadas=1')->assertOk()->assertJsonPath('data.total', 0);
                $this->getJson('/api/aluno/candidaturas?status=aprovado')->assertOk()
                    ->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $id);
                $this->autenticar($vaga->empresa->user);
                $this->getJson('/api/estagios')->assertOk()->assertJsonPath('data.0.id', $estagio->id);
                $this->getJson('/api/estagios/'.$estagio->id)->assertOk()->assertJsonPath('data.aluno.id', $aluno->id);
                $this->autenticar($aluno->usuario);
                $campos = $this->getJson('/api/estagios/'.$estagio->id.'/modelos-documentos/TCE')->assertOk()->json('data');
                $this->assertSame('Empresa Parceira', collect($campos)->firstWhere('rotulo', 'Empresa concedente')['valor']);
                $this->assertSame('Supervisora', collect($campos)->firstWhere('rotulo', 'Supervisor')['valor']);
                $this->autenticar($vaga->empresa->user);
                $this->patchJson($status, ['status' => 'aprovado'])->assertOk();
                $this->assertSame(1, Estagio::where('candidatura_id', $id)->count());
            }
        }
        $this->autenticar($aluno->usuario);
        $this->getJson('/api/aluno/candidaturas')->assertOk()->assertJsonPath('data.items.0.status', 'reprovado');
    }

    public function test_nova_vaga_leva_dados_faltantes_para_o_estagio_aprovado(): void
    {
        Storage::fake('local');
        $base = $this->vaga();
        $base->curso->update(['modalidade_estagio' => 'supervisionado_campo']);
        $this->autenticar($base->empresa->user);
        $supervisor = $base->empresa->supervisores()->create([
            'nome' => 'Supervisora', 'cargo' => 'Analista', 'formacao' => 'TI',
            'telefone' => '38999999999', 'email' => 'supervisora@example.test',
        ]);
        $this->getJson('/api/empresa/vagas/supervisores')->assertOk()->assertJsonPath('data.0.id', $supervisor->id);
        $vagaId = $this->postJson('/api/empresa/vagas', [
            'curso_id' => $base->curso_id, 'titulo' => 'Estágio em tecnologia', 'area' => 'TI',
            'modalidade' => 'presencial', 'tipo_estagio' => 'obrigatorio', 'localizacao' => 'Almenara',
            'carga_horaria_semanal' => 20, 'horario' => '08:00 às 12:00', 'quantidade' => 1,
            'descricao' => 'Apoio à equipe.', 'atividades_principais' => 'Apoiar a equipe de desenvolvimento.',
            'numero_apolice' => 'AP-789', 'nome_seguradora' => 'Seguradora Teste',
            'requisitos' => ['PHP'], 'beneficios' => [],
            'data_inicio_prevista' => now()->addDay()->toDateString(),
            'data_termino_prevista' => now()->addMonths(2)->toDateString(),
            'carga_horaria_diaria' => 4, 'meta_horas_tce' => 160,
            'supervisor_empresa_id' => $supervisor->id,
        ])->assertCreated()->assertJsonPath('data.modalidade_estagio', 'SUPERVISIONADO_CAMPO')
            ->assertJsonPath('data.supervisor.nome', 'Supervisora')->json('data.id');
        $outraEmpresa = $this->vaga()->empresa;
        $outroSupervisor = $outraEmpresa->supervisores()->create([
            'nome' => 'Outro supervisor', 'cargo' => 'Analista', 'formacao' => 'TI',
            'telefone' => '38988887777', 'email' => 'outro@example.test',
        ]);
        $this->putJson('/api/empresa/vagas/'.$vagaId, ['supervisor_empresa_id' => $outroSupervisor->id])
            ->assertUnprocessable()->assertJsonValidationErrors('supervisor_empresa_id');
        $this->patchJson('/api/empresa/vagas/'.$vagaId.'/status', ['status' => 'ativa'])->assertOk();

        $aluno = $this->aluno($base->curso);
        $this->autenticar($aluno->usuario);
        $candidaturaId = $this->post('/api/vagas/'.$vagaId.'/candidatar', $this->inscricao())->assertCreated()->json('data.id');
        $this->autenticar($base->empresa->user);
        $this->patchJson('/api/empresa/candidaturas/'.$candidaturaId.'/status', ['status' => 'aprovado'])->assertOk();

        $estagio = Estagio::where('candidatura_id', $candidaturaId)->sole();
        $this->assertSame('SUPERVISIONADO_CAMPO', $estagio->modalidade->value);
        $this->assertSame('Supervisora', $estagio->supervisor->nome);
        $this->assertSame('AP-789', $estagio->apolice->numero_apolice);
        $this->assertSame('Apoiar a equipe de desenvolvimento.', $estagio->plano->atividades_previstas);
        $diasUteis = collect(\Carbon\CarbonPeriod::create(now()->addDay()->startOfDay(), now()->addMonths(2)->startOfDay()))->filter(fn ($dia) => $dia->isWeekday())->count();
        $this->assertSame(number_format($diasUteis * 4, 2, '.', ''), $estagio->meta_horas_tce);
        $this->assertSame(now()->addDay()->toDateString(), $estagio->data_inicio->toDateString());
        $baseDocumentos = "/api/estagios/{$estagio->id}";
        $arquivo = fn () => UploadedFile::fake()->createWithContent('documento.pdf', "%PDF-1.4\n%%EOF\n");
        $this->autenticar($aluno->usuario);
        $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => 'TCE', 'arquivo' => $arquivo()])->assertUnprocessable()->assertJsonValidationErrors('orientador');
        $this->putJson($baseDocumentos.'/complementos/plano', ['objetivos' => 'Aprender', 'atividades_previstas' => 'Programar', 'cronograma' => 'Semanal'])
            ->assertUnprocessable()->assertJsonValidationErrors('orientador');
        $this->getJson($baseDocumentos.'/catalogo-documentos')->assertOk()->assertJsonPath('data.0.editavel', false);
        $professor = User::factory()->professor()->create();
        $orientador = \App\Models\ProfessorOrientador::create(['usuario_id' => $professor->id, 'siape_matricula' => 'P99', 'departamento_area' => 'TI', 'max_orientados' => 10]);
        $pedido = $this->postJson($baseDocumentos.'/solicitacao-orientador', ['professor_orientador_id' => $orientador->id])
            ->assertCreated()->assertJsonPath('data.status', 'PENDENTE')->json('data.id');
        $this->postJson($baseDocumentos.'/solicitacao-orientador', ['professor_orientador_id' => $orientador->id])
            ->assertUnprocessable()->assertJsonValidationErrors('orientador');
        $this->patchJson('/api/orientador/solicitacoes/'.$pedido, ['decisao' => 'aceitar'])->assertForbidden();
        $this->autenticar($professor);
        $this->getJson('/api/orientador/solicitacoes')->assertOk()->assertJsonPath('data.0.id', $pedido);
        $this->patchJson('/api/orientador/solicitacoes/'.$pedido, ['decisao' => 'recusar'])->assertOk()->assertJsonPath('data.status', 'RECUSADA');
        $this->autenticar($aluno->usuario);
        $this->getJson($baseDocumentos.'/solicitacao-orientador')->assertOk()->assertJsonPath('data.status', 'RECUSADA');
        $pedido = $this->postJson($baseDocumentos.'/solicitacao-orientador', ['professor_orientador_id' => $orientador->id])
            ->assertCreated()->json('data.id');
        $this->autenticar($professor);
        $this->patchJson('/api/orientador/solicitacoes/'.$pedido, ['decisao' => 'aceitar'])->assertOk()->assertJsonPath('data.status', 'ACEITA');
        $this->autenticar($aluno->usuario);
        $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => 'TCE', 'arquivo' => $arquivo()])->assertForbidden();
        $this->autenticar($base->empresa->user);
        $this->getJson($baseDocumentos.'/catalogo-documentos')->assertOk()->assertJsonPath('data.1.tipo', 'TCE')
            ->assertJsonPath('data.1.editavel', true);
        $documentoId = $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => 'TCE', 'arquivo' => $arquivo()])->assertCreated()->json('data.id');
        $this->postJson("$baseDocumentos/documentos/$documentoId/encaminhar")->assertOk()->assertJsonPath('data.etapa', 'aluno');
        $this->autenticar($aluno->usuario);
        $this->getJson($baseDocumentos.'/catalogo-documentos')->assertOk()->assertJsonPath('data.1.editavel', true);
        $this->postJson("$baseDocumentos/documentos/$documentoId/encaminhar")->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => 'TCE', 'arquivo' => $arquivo()])->assertCreated()->assertJsonPath('data.id', $documentoId);
        $this->postJson("$baseDocumentos/documentos/$documentoId/encaminhar")->assertOk()->assertJsonPath('data.etapa', 'orientador');
        $this->autenticar($professor);
        $this->patchJson("$baseDocumentos/documentos/$documentoId/analise", ['status' => 'DEFERIDO'])->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->post("$baseDocumentos/documentos/$documentoId/arquivo-orientador", ['arquivo' => $arquivo()])->assertOk();
        $this->patchJson("$baseDocumentos/documentos/$documentoId/analise", ['status' => 'DEFERIDO'])->assertOk()->assertJsonPath('data.etapa', 'diretor');
        $diretor = User::factory()->create(['perfil' => \App\Enums\UserRole::DIRETOR]);
        $this->autenticar($diretor);
        $this->patchJson("$baseDocumentos/documentos/$documentoId/analise", ['status' => 'DEFERIDO'])->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->patchJson("$baseDocumentos/documentos/$documentoId/analise", ['status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Corrija a assinatura.', 'destinatario' => 'empresa'])
            ->assertOk()->assertJsonPath('data.etapa', 'empresa');
        $this->autenticar($base->empresa->user);
        $this->getJson($baseDocumentos.'/catalogo-documentos')->assertOk()->assertJsonPath('data.1.editavel', true);
        $this->postJson("$baseDocumentos/documentos/$documentoId/encaminhar")->assertUnprocessable()->assertJsonValidationErrors('arquivo');
        $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => 'TCE', 'arquivo' => $arquivo()])->assertCreated()->assertJsonPath('data.id', $documentoId);
        $this->postJson("$baseDocumentos/documentos/$documentoId/encaminhar")->assertOk();
        $this->autenticar($aluno->usuario);
        $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => 'TCE', 'arquivo' => $arquivo()])->assertCreated();
        $this->postJson("$baseDocumentos/documentos/$documentoId/encaminhar")->assertOk();
        foreach (['TCE' => $documentoId, 'PLANO_ATIVIDADES' => null] as $tipo => $id) {
            if ($id === null) {
                $this->autenticar($base->empresa->user);
                $id = $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => $tipo, 'arquivo' => $arquivo()])->assertCreated()->json('data.id');
                $this->postJson("$baseDocumentos/documentos/$id/encaminhar")->assertOk();
                $this->autenticar($aluno->usuario);
                $this->post($baseDocumentos.'/documentos/arquivo', ['tipo' => $tipo, 'arquivo' => $arquivo()])->assertCreated();
                $this->postJson("$baseDocumentos/documentos/$id/encaminhar")->assertOk();
            }
            $this->autenticar($professor);
            $this->post("$baseDocumentos/documentos/$id/arquivo-orientador", ['arquivo' => $arquivo()])->assertOk();
            $this->patchJson("$baseDocumentos/documentos/$id/analise", ['status' => 'DEFERIDO'])->assertOk();
            $this->autenticar($diretor);
            $this->post("$baseDocumentos/documentos/$id/arquivo-direcao", ['arquivo' => $arquivo()])->assertOk();
            $this->patchJson("$baseDocumentos/documentos/$id/analise", ['status' => 'DEFERIDO'])->assertOk();
        }
        $this->assertSame('EM_ANDAMENTO', $estagio->fresh()->status->value);
    }

    private function vaga(array $atributos = []): Vaga
    {
        $empresa = User::factory()->empresa()->create()->empresaConcedente()->create([
            'cnpj' => fake()->unique()->numerify('##############'), 'razao_social' => 'Empresa Parceira',
            'endereco_completo' => 'Rua de teste', 'representante_legal' => 'Representante',
        ]);
        $empresa->convenio()->create([
            'status' => StatusConvenio::ATIVO, 'data_inicio' => Convenio::hoje(), 'data_vencimento' => Convenio::hoje()->addYear(),
        ]);
        $curso = Curso::create(['nome' => fake()->unique()->word(), 'carga_horaria_estagio' => 400, 'status' => StatusCurso::ATIVO]);

        $vaga = $empresa->vagas()->create([
            'curso_id' => $curso->id, 'titulo' => 'Desenvolvimento web', 'area' => 'TI', 'modalidade' => 'hibrido',
            'tipo_estagio' => 'nao_obrigatorio', 'localizacao' => 'Almenara - MG', 'carga_horaria_semanal' => 20,
            'quantidade' => 1, 'descricao' => 'Apoio à equipe.', 'requisitos' => ['PHP'], 'beneficios' => [],
            ...$atributos,
        ]);
        $vaga->forceFill(['status' => 'ativa', 'data_publicacao' => now()])->save();

        return $vaga;
    }

    private function aluno(Curso $curso): Aluno
    {
        $user = User::factory()->create(['name' => 'Nome Teste']);
        $turma = $curso->turmas()->firstOrCreate(['nome' => 'Turma teste', 'ano' => 2026, 'semestre' => 1]);

        $aluno = $user->aluno()->create([
            'turma_id' => $turma->id, 'matricula' => $user->matricula, 'cpf' => fake()->unique()->numerify('###########'),
        ]);
        $aluno->forceFill(['dados_perfil' => array_fill_keys(array_merge(...array_values(\App\Services\PerfilAlunoService::CAMPOS)), 'Teste')])->save();
        $aluno->hasMany(\App\Models\Documento::class)->create(['tipo' => 'FICHA_MATRICULA', 'status' => 'DEFERIDO']);
        return $aluno;
    }

    private function autenticar(User $user): void
    {
        Auth::forgetGuards();
        $this->withToken($user->createToken('teste')->plainTextToken);
    }

    private function inscricao(): array
    {
        return [
            'carta_apresentacao' => 'Gostaria de contribuir para a equipe.',
            'curriculo' => UploadedFile::fake()->createWithContent('curriculo.pdf', "%PDF-1.4\n%%EOF\n"),
        ];
    }
}
