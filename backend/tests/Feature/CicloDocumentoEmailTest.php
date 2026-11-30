<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\EnviarEmailConfirmacaoSubmissaoJob;
use App\Jobs\EnviarEmailStatusDocumentoJob;
use App\Mail\CicloDocumentoMail;
use App\Models\Aluno;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class CicloDocumentoEmailTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $dono;

    private Usuario $diretor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['app.frontend_url' => 'https://sage.example.test']);
        $this->dono = Usuario::factory()->create(['matricula' => '2026133001']);
        $this->diretor = Usuario::factory()->create(['perfil' => UserRole::DIRETOR]);
        Aluno::factory()->create(['usuario_id' => $this->dono->id]);
        $this->withHeaders(['Accept' => 'application/json']);
    }

    private function enviar(): int
    {
        return $this->actingAs($this->dono, 'sanctum')->post('/api/documentos', [
            'tipo' => 'FICHA_MATRICULA', 'arquivo' => UploadedFile::fake()->create('minha-ficha.pdf', 20, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('data.status', 'EM_ANALISE')->json('data.id');
    }

    private function analisar(int $id, array $dados)
    {
        return $this->actingAs($this->diretor, 'sanctum')->patchJson("/api/documentos/{$id}/analise", $dados);
    }

    public function test_rascunho_nao_notifica_e_submissao_agenda_confirmacao_somente_para_o_dono(): void
    {
        Queue::fake();
        Mail::fake();
        $id = $this->actingAs($this->dono, 'sanctum')->post('/api/aluno/ficha-matricula', [
            'arquivo' => UploadedFile::fake()->create('minha-ficha.pdf', 20, 'application/pdf'),
        ])->assertCreated()->json('data.id');
        Queue::assertNothingPushed();

        $this->postJson('/api/aluno/ficha-matricula/enviar')->assertOk();
        $job = Queue::pushed(EnviarEmailConfirmacaoSubmissaoJob::class)->sole();
        $this->assertSame('documentos', $job->connection);
        $this->assertSame($id, $job->evento->documentoId);
        $this->assertSame('submissao', $job->evento->template);
        Mail::assertNothingSent();
        $job->handle();
        Mail::assertSent(CicloDocumentoMail::class, 1);
        Mail::assertSent(CicloDocumentoMail::class, function (CicloDocumentoMail $mail) use ($id) {
            $mail->assertHasSubject('Confirmação de recebimento: Ficha de matrícula de estágio');
            $mail->assertSeeInHtml('minha-ficha.pdf');
            $mail->assertSeeInHtml('fila de análise');
            $mail->assertSeeInHtml("Documento #{$id}");

            return $mail->hasTo($this->dono->email) && ! $mail->hasTo($this->diretor->email);
        });
    }

    public function test_aprovacao_agenda_email_e_registra_historico(): void
    {
        Queue::fake();
        Mail::fake();
        $id = $this->enviar();
        $this->analisar($id, ['status' => 'aprovado'])->assertOk()->assertJsonPath('data.status', 'DEFERIDO');
        $this->assertDatabaseHas('historico_documentos', [
            'documento_id' => $id, 'usuario_id' => $this->diretor->id, 'status' => 'DEFERIDO',
        ]);
        $job = Queue::pushed(EnviarEmailStatusDocumentoJob::class)->sole();
        $job->handle();
        Mail::assertSent(CicloDocumentoMail::class, function (CicloDocumentoMail $mail) {
            $mail->assertHasSubject('Documento aprovado: Ficha de matrícula de estágio');
            $mail->assertSeeInHtml('está regular no SAGE');

            return $mail->hasTo($this->dono->email);
        });
    }

    public function test_motivo_e_obrigatorio_e_precisa_ter_no_minimo_dez_caracteres(): void
    {
        Queue::fake();
        $id = $this->enviar();
        foreach (['correcao_solicitada', 'necessita_correcao', 'rejeitado'] as $status) {
            foreach ([[], ['motivo' => '    '], ['motivo' => 'Curto']] as $campos) {
                $this->analisar($id, ['status' => $status, ...$campos])->assertUnprocessable()->assertJsonValidationErrors('motivo');
            }
        }
        $this->assertDatabaseHas('documentos', ['id' => $id, 'status' => 'EM_ANALISE']);
        Queue::assertNotPushed(EnviarEmailStatusDocumentoJob::class);
    }

    public function test_correcao_preserva_parecer_e_link_exige_dono_e_permite_reenvio(): void
    {
        Queue::fake();
        Mail::fake();
        $id = $this->enviar();
        $motivo = "O comprovante deve ter sido emitido nos últimos 90 dias.\nEnvie o PDF legível, por favor.";
        $prazo = now()->addWeek();
        $this->analisar($id, ['status' => 'correcao_solicitada', 'motivo' => $motivo, 'prazo_reenvio' => $prazo->toDateString()])
            ->assertOk()->assertJsonPath('data.observacoes', $motivo);
        $this->assertDatabaseHas('historico_documentos', ['documento_id' => $id, 'status' => 'NECESSITA_AJUSTES', 'observacoes' => $motivo]);
        Queue::pushed(EnviarEmailStatusDocumentoJob::class)->sole()->handle();
        Mail::assertSent(CicloDocumentoMail::class, function (CicloDocumentoMail $mail) use ($id, $motivo, $prazo) {
            $mail->assertHasSubject('Ação necessária: Ajustes solicitados em Ficha de matrícula de estágio');
            $this->assertStringContainsString($motivo, $mail->render());
            $mail->assertSeeInHtml($prazo->format('d/m/Y'));
            $mail->assertSeeInHtml("https://sage.example.test/sage/documentos/{$id}/reenvio");

            return $mail->hasTo($this->dono->email);
        });

        $url = "/api/documentos/{$id}/reenvio";
        $this->actingAs(Usuario::factory()->create(), 'sanctum')->getJson($url)->assertNotFound();
        $this->postJson($url)->assertNotFound();
        $this->actingAs($this->dono, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.motivo', $motivo);
        $novo = $this->post($url, ['arquivo' => UploadedFile::fake()->create('ficha-corrigida.pdf', 20, 'application/pdf')])
            ->assertCreated()->assertJsonPath('data.status', 'EM_ANALISE')->json('data.id');
        $this->assertNotSame($id, $novo);
        $this->postJson($url)->assertUnprocessable();
        $job = Queue::pushed(EnviarEmailConfirmacaoSubmissaoJob::class, fn ($job) => $job->evento->template === 'reenvio')->sole();
        $this->assertSame($novo, $job->evento->documentoId);
        $job->handle();
        Mail::assertSent(CicloDocumentoMail::class, function (CicloDocumentoMail $mail) {
            if ($mail->evento->template !== 'reenvio') {
                return false;
            }
            $mail->assertSeeInHtml('Seu reenvio foi recebido');

            return $mail->hasTo($this->dono->email);
        });
    }

    public function test_rejeicao_informa_motivo_e_bloqueia_novo_envio(): void
    {
        Queue::fake();
        Mail::fake();
        $id = $this->enviar();
        $motivo = 'O documento foi emitido por instituição não reconhecida.';
        $this->analisar($id, ['status' => 'rejeitado', 'motivo' => $motivo])->assertOk()->assertJsonPath('data.status', 'REJEITADO');
        Queue::pushed(EnviarEmailStatusDocumentoJob::class)->sole()->handle();
        Mail::assertSent(CicloDocumentoMail::class, function (CicloDocumentoMail $mail) use ($motivo) {
            $mail->assertHasSubject('Documento não aceito: Ficha de matrícula de estágio');
            $mail->assertSeeInHtml($motivo);
            $mail->assertSeeInHtml('Núcleo de Estágio');

            return $mail->hasTo($this->dono->email);
        });
        $this->actingAs($this->dono, 'sanctum')->postJson("/api/documentos/{$id}/reenvio")->assertUnprocessable();
        $this->post('/api/documentos', ['tipo' => 'FICHA_MATRICULA', 'arquivo' => UploadedFile::fake()->create('ficha.pdf', 20, 'application/pdf')])
            ->assertUnprocessable();
        Queue::assertPushed(EnviarEmailConfirmacaoSubmissaoJob::class, 1);
    }

    public function test_worker_reagenda_falha_temporaria_sem_reverter_a_api(): void
    {
        config(['queue.default' => 'sync']);
        $this->freezeSecond();
        Log::spy();
        $mailer = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->with($this->dono->email)->andThrow(new TransportException('SMTP indisponível'));
        $id = $this->enviar();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'documentos', 'attempts' => 0]);
        $queue = Queue::connection('documentos');
        $worker = app('queue.worker');
        try {
            $worker->process('documentos', $queue->pop(), new WorkerOptions);
            $this->fail('A falha SMTP deveria ser reportada ao worker.');
        } catch (TransportException) {
            $this->assertDatabaseHas('documentos', ['id' => $id, 'status' => 'EM_ANALISE']);
            $this->assertDatabaseHas('jobs', ['queue' => 'documentos', 'attempts' => 1, 'available_at' => now()->timestamp + 30]);
        }
        Log::shouldHaveReceived('warning')->with('documento.email', [
            'documento_id' => $id, 'destinatario_id' => $this->dono->id, 'template' => 'submissao',
            'status' => 'tentativa_falhou', 'tentativas' => 1, 'erro' => TransportException::class,
        ])->once();
        Mail::swap($mailer);
        Mail::fake();
        $this->travel(30)->seconds();
        $worker->process('documentos', $queue->pop(), new WorkerOptions);
        Mail::assertSent(CicloDocumentoMail::class, fn (CicloDocumentoMail $mail) => $mail->hasTo($this->dono->email));
        $this->assertDatabaseCount('jobs', 0);
    }
}
