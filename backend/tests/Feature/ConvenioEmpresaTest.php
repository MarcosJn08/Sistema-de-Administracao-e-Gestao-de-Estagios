<?php

namespace Tests\Feature;

use App\Enums\StatusConvenio;
use App\Jobs\NotificarDecisaoConvenioJob;
use App\Mail\DecisaoConvenioMail;
use App\Models\Convenio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('empresa')]
class ConvenioEmpresaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
    }

    public function test_listagem_filtra_paginas_e_status_efetivo_e_empresa_so_ve_o_proprio(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25T12:00:00-03:00'));
        $expirado = $this->convenio('Nova Tecnologia', [
            'status' => StatusConvenio::ATIVO, 'data_inicio' => '2020-11-25', 'data_vencimento' => '2025-11-25',
        ]);
        $ativo = $this->convenio('Nova Indústria', [
            'status' => StatusConvenio::ATIVO, 'data_inicio' => '2021-11-25', 'data_vencimento' => '2026-11-25',
        ]);
        $pendente = $this->convenio('Outro parceiro');
        $this->autenticar(User::factory()->diretor()->create());
        $this->getJson('/api/convenios?busca=Nova&per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.paginas', 2)
            ->assertJsonPath('data.items.0.id', $expirado->id)
            ->assertJsonPath('data.contadores.EXPIRADO', 1)
            ->assertJsonPath('data.contadores.ATIVO', 1)
            ->assertJsonPath('data.contadores.PENDENTE_ANALISE', 1);
        $this->getJson('/api/convenios?status=EXPIRADO')->assertOk()
            ->assertJsonPath('data.items.0.status', 'EXPIRADO')->assertJsonPath('data.total', 1);
        $this->getJson('/api/convenios?status=ATIVO')->assertOk()->assertJsonPath('data.items.0.id', $ativo->id);
        $this->autenticar($pendente->empresa->user);
        $this->getJson('/api/convenios')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $pendente->id);
        $this->getJson("/api/convenios/{$expirado->id}")->assertNotFound();
        $this->postJson("/api/convenios/{$pendente->id}/homologar")->assertForbidden();
        $this->autenticar(User::factory()->create());
        $this->getJson('/api/convenios')->assertForbidden();
    }

    public function test_empresa_autenticada_acompanha_somente_o_proprio_convenio(): void
    {
        $proprio = $this->convenio(atributos: ['status' => StatusConvenio::AJUSTES_SOLICITADOS]);
        $outro = $this->convenio();

        $this->getJson('/api/empresas/me')->assertUnauthorized();
        $this->getJson("/api/convenios/{$proprio->id}")->assertUnauthorized();

        $this->autenticar($proprio->empresa->user);
        $this->getJson('/api/empresas/me')->assertOk()
            ->assertJsonPath('data.convenio.id', $proprio->id)
            ->assertJsonPath('data.convenio.status', 'AJUSTES_SOLICITADOS');
        $this->getJson("/api/convenios/{$proprio->id}")->assertOk()
            ->assertJsonPath('data.id', $proprio->id)
            ->assertJsonPath('data.status', 'AJUSTES_SOLICITADOS')
            ->assertJsonPath('data.empresa.id', $proprio->empresa->id)
            ->assertJsonPath('data.historico', [])
            ->assertJsonMissingPath('data.documentos.0.path');
        $this->getJson("/api/convenios/{$outro->id}")->assertNotFound();
    }

    public function test_devolucao_registra_checklist_notifica_e_aceita_reenvio_da_propria_empresa(): void
    {
        $convenio = $this->convenio();
        $diretor = User::factory()->diretor()->create();
        $this->autenticar($diretor);
        $caminho = "/api/convenios/{$convenio->id}";

        $this->postJson("$caminho/devolver", ['itens_pendencia' => [], 'parecer' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['itens_pendencia', 'parecer']);
        $this->postJson("$caminho/devolver", ['itens_pendencia' => ['Endereço incompleto'], 'parecer' => 'Inclua o número.'])
            ->assertOk()->assertJsonPath('data.status', 'AJUSTES_SOLICITADOS');
        $this->postJson("$caminho/homologar")->assertUnprocessable();
        $evento = $convenio->historico()->firstOrFail();
        $this->assertSame($diretor->id, $evento->usuario_id);
        $this->assertSame(['Endereço incompleto'], $evento->itens_pendencia);
        Queue::assertPushed(NotificarDecisaoConvenioJob::class, fn ($job) => $job->historicoId === $evento->id);

        Mail::fake();
        (new NotificarDecisaoConvenioJob($evento->id))->handle();
        Mail::assertSent(DecisaoConvenioMail::class, fn ($mail) => $mail->hasTo($convenio->empresa->user->email));
        $html = (new DecisaoConvenioMail($evento, $convenio->empresa->representante_legal))->render();
        $this->assertStringContainsString('solicitou correções', $html);
        $this->assertStringNotContainsString('Inclua o número.', $html);
        $this->assertStringContainsString(config('app.frontend_url').'/sage/empresa/convenio"', $html);

        $this->autenticar($convenio->empresa->user);
        $this->getJson('/api/empresas/me')->assertOk()->assertJsonPath('data.convenio.id', $convenio->id)
            ->assertJsonPath('data.convenio.status', 'AJUSTES_SOLICITADOS');
        $this->getJson($caminho)->assertOk()->assertJsonPath('data.historico.0.parecer', 'Inclua o número.');
        $this->withHeader('Accept', 'application/json')->post('/api/empresas/me/reenviar', [
            'declaracao' => '1', 'comprovante_endereco' => $this->pdf('endereco.pdf', 'versao-2'),
            'solicitacao_assinada' => $this->pdf('solicitacao.pdf', 'solicitacao-corrigida'),
        ])->assertOk()->assertJsonPath('data.convenio.status', 'PENDENTE_ANALISE');
        $this->assertSame('reenvio', $convenio->historico()->firstOrFail()->acao);
        $documento = $convenio->empresa->documentosCadastro()->firstOrFail();
        $this->getJson("$caminho/documentos/{$documento->id}/download")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertDownload($documento->nomeDownload());
        $this->getJson($caminho)->assertJsonMissingPath('data.documentos.0.path');

        $outra = $this->convenio();
        $this->autenticar($outra->empresa->user);
        $this->getJson("$caminho/documentos/{$documento->id}/download")->assertNotFound();
        $this->getJson("/api/convenios/{$outra->id}/documentos/{$documento->id}/download")->assertNotFound();
    }

    public function test_empresa_sem_convenio_vigente_pode_acompanhar_mas_nao_operar(): void
    {
        foreach (['PENDENTE_ANALISE', 'AJUSTES_SOLICITADOS', 'REJEITADO', 'ATIVO'] as $status) {
            $convenio = $this->convenio(atributos: [
                'status' => $status,
                'data_inicio' => '2025-01-01',
                'data_vencimento' => '2025-01-02',
            ]);
            $this->autenticar($convenio->empresa->user);
            $this->getJson('/api/auth/me')->assertOk();
            $this->getJson('/api/empresas/me')->assertOk()
                ->assertJsonPath('data.convenio.status', $status === 'ATIVO' ? 'EXPIRADO' : $status);
            $this->getJson("/api/convenios/{$convenio->id}")->assertOk();
            $this->getJson('/api/empresa/vagas')->assertForbidden();
            $this->postJson('/api/empresa/vagas')->assertForbidden();
            $this->getJson('/api/empresa/vagas/cursos')->assertForbidden();
            $this->getJson('/api/estagios')->assertForbidden();
        }

        $convenio = $this->convenio(atributos: [
            'status' => 'ATIVO',
            'data_inicio' => Convenio::hoje()->toDateString(),
            'data_vencimento' => Convenio::hoje()->addDay()->toDateString(),
        ]);
        $this->autenticar($convenio->empresa->user);
        $this->getJson('/api/empresa/vagas')->assertOk()->assertJsonPath('data.pode_publicar', true);
    }

    public function test_homologacao_e_renovacoes_calculam_vigencia_e_preservam_historico(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-29T12:00:00-03:00'));
        $convenio = $this->convenio();
        $diretor = User::factory()->diretor()->create();
        $this->autenticar($diretor);
        $url = "/api/convenios/{$convenio->id}";
        $this->putJson($url, ['numero_processo' => '23200.000001/2028-01', 'data_vencimento' => '2040-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('data_vencimento');
        $this->putJson($url, ['numero_processo' => '23200.000001/2028-01'])->assertOk()
            ->assertJsonPath('data.numero_processo', '23200.000001/2028-01');
        $this->postJson("$url/homologar")->assertUnprocessable()->assertJsonValidationErrors('documentos');
        foreach (['solicitacao_direcao', 'salubridade_direcao'] as $tipo) {
            $this->withHeader('Accept', 'application/json')->post("$url/documentos", [
                'tipo' => $tipo, 'arquivo' => $this->pdf("$tipo.pdf", $tipo),
            ])->assertOk();
        }
        $this->postJson("$url/homologar")->assertOk()->assertJsonPath('data.data_inicio', '2028-02-29')
            ->assertJsonPath('data.data_vencimento', '2033-02-28')->assertJsonPath('data.homologado_por', $diretor->id);
        $eventoHomologacao = $convenio->historico()->where('acao', 'homologacao')->firstOrFail();
        Queue::assertPushed(NotificarDecisaoConvenioJob::class, fn ($job) => $job->historicoId === $eventoHomologacao->id);
        Mail::fake();
        (new NotificarDecisaoConvenioJob($eventoHomologacao->id))->handle();
        Mail::assertSent(DecisaoConvenioMail::class, fn ($mail) => $mail->hasTo($convenio->empresa->user->email));
        $html = (new DecisaoConvenioMail($eventoHomologacao, $convenio->empresa->representante_legal))->render();
        $this->assertStringContainsString('homologado', $html);
        $this->assertStringContainsString(config('app.frontend_url').'/sage/empresa/convenio"', $html);
        $this->postJson("$url/homologar")->assertUnprocessable();
        $this->postJson("$url/renovar")->assertUnprocessable()->assertJsonValidationErrors('termo_renovacao');

        $this->withHeader('Accept', 'application/json')->post("$url/renovar", ['termo_renovacao' => $this->pdf('termo.pdf', 'primeiro')])
            ->assertOk()->assertJsonPath('data.data_inicio', '2028-02-29')->assertJsonPath('data.data_vencimento', '2038-02-28');
        $this->post("$url/renovar", ['termo_renovacao' => $this->pdf('termo-nome-diferente.pdf', 'primeiro')])
            ->assertUnprocessable()->assertJsonValidationErrors('termo_renovacao');

        $this->travelTo(CarbonImmutable::parse('2038-03-06T12:00:00-03:00'));
        $this->autenticar($diretor);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'EXPIRADO');
        $this->assertFalse($convenio->empresa->fresh()->convenioAtivo());
        $this->post("$url/renovar", ['termo_renovacao' => $this->pdf('termo-2.pdf', 'segundo')])
            ->assertOk()->assertJsonPath('data.data_inicio', '2038-03-06')->assertJsonPath('data.data_vencimento', '2043-03-06');
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.historico.0.status_anterior', 'EXPIRADO')
            ->assertJsonPath('data.historico.0.dados.anterior.data_vencimento', '2038-02-28')
            ->assertJsonCount(4, 'data.documentos');
    }

    public function test_rejeicao_exige_parecer_e_so_aceita_reenvio_com_documento_corrigido(): void
    {
        $convenio = $this->convenio();
        $this->autenticar(User::factory()->diretor()->create());
        $url = "/api/convenios/{$convenio->id}";
        $this->postJson("$url/rejeitar")->assertUnprocessable()->assertJsonValidationErrors('parecer');
        $this->postJson("$url/rejeitar", ['parecer' => 'Proposta incompatível.'])->assertOk()->assertJsonPath('data.status', 'REJEITADO');
        $evento = $convenio->historico()->firstOrFail();
        Queue::assertPushed(NotificarDecisaoConvenioJob::class, fn ($job) => $job->historicoId === $evento->id);
        Mail::fake();
        (new NotificarDecisaoConvenioJob($evento->id))->handle();
        Mail::assertSent(DecisaoConvenioMail::class, fn ($mail) => $mail->hasTo($convenio->empresa->user->email));
        $html = (new DecisaoConvenioMail($evento, $convenio->empresa->representante_legal))->render();
        $this->assertStringContainsString('A Direção rejeitou a proposta.', $html);
        $this->assertStringContainsString('mesma conta', $html);
        $this->assertStringContainsString(config('app.frontend_url').'/sage/empresa/convenio-rejeitado"', $html);
        $this->assertStringContainsString('nova tentativa', $html);
        $this->assertStringNotContainsString('Proposta incompatível.', $html);
        $this->postJson("$url/homologar")->assertUnprocessable();
        $this->autenticar($convenio->empresa->user);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'REJEITADO')
            ->assertJsonPath('data.historico.0.parecer', 'Proposta incompatível.');
        $this->postJson('/api/empresas/me/reenviar', ['declaracao' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('documentos');
        $this->withHeader('Accept', 'application/json')->post('/api/empresas/me/reenviar', [
            'declaracao' => '1', 'salubridade_assinada' => $this->pdf('salubridade.pdf', 'corrigido'),
        ])->assertOk()->assertJsonPath('data.convenio.status', 'PENDENTE_ANALISE');
    }

    private function convenio(string $nome = 'Empresa de testes', array $atributos = []): Convenio
    {
        $usuario = User::factory()->empresa()->create();
        $empresa = $usuario->empresaConcedente()->create([
            'cnpj' => $usuario->cnpj, 'razao_social' => $nome,
            'endereco_completo' => 'Rua de Teste, 12', 'representante_legal' => 'Representante Teste',
        ]);

        return $empresa->convenio()->create($atributos);
    }

    private function autenticar(User $usuario): void
    {
        Auth::forgetGuards();
        $this->withToken($usuario->createToken('teste')->plainTextToken);
    }

    private function pdf(string $nome, string $conteudo): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n".$conteudo."\n%%EOF");
    }
}
