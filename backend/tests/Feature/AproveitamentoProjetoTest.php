<?php

namespace Tests\Feature;

use App\Models\AproveitamentoProjeto;
use App\Models\Estagio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AproveitamentoProjetoTest extends TestCase
{
    use RefreshDatabase;

    private const PARECER = 'Documentos conferidos e carga horária compatível com o projeto.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_aluno_solicita_com_anexos_privados_que_a_direcao_pode_baixar(): void
    {
        $estagio = $this->estagioElegivel();
        $id = $this->solicitar($estagio, 12.5);
        $projeto = AproveitamentoProjeto::findOrFail($id);
        Storage::disk('local')->assertExists([$projeto->certificado_path, $projeto->declaracao_horas_path]);
        Storage::disk('public')->assertMissing([$projeto->certificado_path, $projeto->declaracao_horas_path]);
        $this->assertNotSame($projeto->certificado_path, $projeto->declaracao_horas_path);

        $lista = "/api/alunos/{$estagio->aluno_id}/aproveitamento-projetos";
        $anexos = "/api/aproveitamento-projetos/{$id}/anexos";
        $this->getJson($lista)->assertOk()
            ->assertJsonPath('data.solicitacoes.0.id', $id)
            ->assertJsonMissingPath('data.solicitacoes.0.certificado_path')
            ->assertJsonMissingPath('data.solicitacoes.0.declaracao_horas_path')
            ->assertJsonPath('data.progresso.horas_curriculares', 0);
        $this->get("{$anexos}/certificado")->assertOk()->assertDownload("certificado-projeto-{$id}.pdf");

        $outroAluno = User::factory()->create();
        $this->actingAs($outroAluno, 'sanctum')->getJson($lista)->assertForbidden();
        $this->get("{$anexos}/certificado")->assertForbidden();

        $diretor = User::factory()->diretor()->create();
        $this->actingAs($diretor, 'sanctum')->get("{$anexos}/declaracao-horas")
            ->assertOk()->assertDownload("declaracao-horas-projeto-{$id}.pdf");
    }

    public function test_solicitacao_exige_o_aluno_do_estagio_curso_elegivel_horas_validas_e_os_dois_pdfs(): void
    {
        $estagio = $this->estagioElegivel();
        $rota = "/api/estagios/{$estagio->id}/aproveitamento-projetos";
        $this->post($rota, $this->dadosSolicitacao(8))->assertUnauthorized();
        $this->actingAs(Estagio::factory()->create()->aluno->usuario, 'sanctum')
            ->post($rota, $this->dadosSolicitacao(8))->assertForbidden();
        $this->actingAs(User::factory()->diretor()->create(), 'sanctum')
            ->post($rota, $this->dadosSolicitacao(8))->assertForbidden();

        $this->actingAs($estagio->aluno->usuario, 'sanctum');
        foreach ([0, -1, 40.01] as $horasInvalidas) {
            $this->post($rota, $this->dadosSolicitacao($horasInvalidas))->assertUnprocessable()
                ->assertJsonValidationErrors('horas_solicitadas');
        }

        $this->post($rota, [
            'titulo' => 'Projeto',
            'tipo' => 'estagio',
            'horas_solicitadas' => 8,
            'certificado' => UploadedFile::fake()->create('certificado.txt', 1, 'text/plain'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['tipo', 'certificado', 'declaracao_horas']);

        $estagio->curso()->update(['permite_aproveitamento_projetos' => false]);
        $this->post($rota, $this->dadosSolicitacao(8))->assertUnprocessable()->assertJsonValidationErrors('curso');
        $this->assertDatabaseEmpty('aproveitamentos_projetos');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_analise_exige_direcao_justificativa_e_horas_ate_o_valor_solicitado(): void
    {
        $estagio = $this->estagioElegivel();
        $id = $this->solicitar($estagio, 15);
        $rota = "/api/aproveitamento-projetos/{$id}/analisar";

        $this->postJson($rota, $this->homologacao(10))->assertForbidden();
        $this->actingAs($estagio->orientador->usuario, 'sanctum')
            ->postJson($rota, $this->homologacao(10))->assertForbidden();
        $this->actingAs(User::factory()->empresa()->create(), 'sanctum')
            ->postJson($rota, $this->homologacao(10))->assertForbidden();
        $this->actingAs(User::factory()->diretor()->create(), 'sanctum');
        $this->postJson($rota, $this->homologacao(10, '   '))->assertUnprocessable()->assertJsonValidationErrors('parecer');
        $this->postJson($rota, $this->homologacao(15.01))->assertUnprocessable()
            ->assertJsonValidationErrors('horas_homologadas');
        $this->assertDatabaseHas('aproveitamentos_projetos', ['id' => $id, 'status' => 'PENDENTE', 'horas_homologadas' => 0]);
    }

    public function test_limite_de_40_horas_e_acumulado_entre_estagios_e_a_analise_nao_pode_ser_repetida(): void
    {
        $estagio = $this->estagioElegivel();
        $outroEstagio = Estagio::factory()->for($estagio->aluno)->create();
        $estagio->frequencias()->create([
            'data' => today(), 'hora_entrada' => '08:00', 'hora_saida' => '12:00',
            'horas_diarias' => 4, 'assinado_supervisor' => true,
        ]);
        $primeiro = $this->solicitar($estagio, 30);
        $segundo = $this->solicitar($outroEstagio, 15);
        $this->getJson('/api/dashboard/aluno')->assertOk()->assertJsonPath('data.progresso_horas.horas_cumpridas', 4);

        $diretor = User::factory()->diretor()->create();
        $this->actingAs($diretor, 'sanctum')
            ->postJson("/api/aproveitamento-projetos/{$primeiro}/analisar", $this->homologacao(30))
            ->assertOk()
            ->assertJsonPath('data.progresso.horas_projetos_homologadas', 30);

        $rota = "/api/aproveitamento-projetos/{$segundo}/analisar";
        $this->postJson($rota, $this->homologacao(15))->assertUnprocessable()
            ->assertJsonPath('errors.horas_homologadas.0', 'O total homologado para o aluno não pode ultrapassar 40 horas.');
        $this->assertDatabaseHas('aproveitamentos_projetos', ['id' => $segundo, 'status' => 'PENDENTE', 'horas_homologadas' => 0]);

        $resposta = $this->postJson($rota, $this->homologacao(10))->assertOk()
            ->assertJsonPath('data.solicitacao.status', 'HOMOLOGADO')
            ->assertJsonPath('data.solicitacao.parecer', self::PARECER)
            ->assertJsonPath('data.solicitacao.horas_homologadas', 10)
            ->assertJsonPath('data.solicitacao.analisado_por', $diretor->id)
            ->assertJsonPath('data.progresso.horas_projetos_homologadas', 40)
            ->assertJsonPath('data.progresso.horas_curriculares', 44);
        $this->assertNotNull($resposta->json('data.solicitacao.analisado_em'));

        $this->postJson($rota, $this->homologacao(10, 'Parecer reenviado.'))->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->assertDatabaseHas('aproveitamentos_projetos', ['id' => $segundo, 'parecer' => self::PARECER]);
        $this->assertSame(4.0, $estagio->horasCumpridas());
        $this->assertSame(40.0, $estagio->aluno->horasProjetosHomologadas());
        $this->actingAs($estagio->aluno->usuario, 'sanctum')->getJson('/api/dashboard/aluno')
            ->assertOk()->assertJsonPath('data.progresso_horas.horas_cumpridas', 44);
        $this->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('data.progresso.horas_cumpridas', 44)
            ->assertJsonPath('data.progresso.horas_projetos_homologadas', 40);
    }

    public function test_indeferimento_registra_a_analise_sem_creditar_horas(): void
    {
        $id = $this->solicitar($this->estagioElegivel(), 40);
        $diretor = User::factory()->diretor()->create();
        $this->actingAs($diretor, 'sanctum')
            ->postJson("/api/aproveitamento-projetos/{$id}/analisar", [
                'status' => 'INDEFERIDO',
                'parecer' => 'A declaração não comprova a carga horária.',
            ])->assertOk()
            ->assertJsonPath('data.solicitacao.status', 'INDEFERIDO')
            ->assertJsonPath('data.solicitacao.analisado_por', $diretor->id)
            ->assertJsonPath('data.solicitacao.horas_homologadas', 0)
            ->assertJsonPath('data.progresso.horas_curriculares', 0);
    }

    private function estagioElegivel(): Estagio
    {
        $estagio = Estagio::factory()->create();
        $estagio->curso()->update(['permite_aproveitamento_projetos' => true]);

        return $estagio;
    }

    private function solicitar(Estagio $estagio, float $horas): int
    {
        return $this->actingAs($estagio->aluno->usuario, 'sanctum')
            ->post("/api/estagios/{$estagio->id}/aproveitamento-projetos", $this->dadosSolicitacao($horas))
            ->assertCreated()
            ->assertJsonPath('data.estagio_id', $estagio->id)
            ->assertJsonPath('data.status', 'PENDENTE')
            ->assertJsonMissingPath('data.certificado_path')
            ->json('data.id');
    }

    private function dadosSolicitacao(float $horas): array
    {
        return [
            'titulo' => 'Projeto de extensão',
            'tipo' => 'extensao',
            'horas_solicitadas' => $horas,
            'certificado' => UploadedFile::fake()->create('certificado.pdf', 30, 'application/pdf'),
            'declaracao_horas' => UploadedFile::fake()->create('declaracao.pdf', 30, 'application/pdf'),
        ];
    }

    private function homologacao(float $horas, string $parecer = self::PARECER): array
    {
        return ['status' => 'HOMOLOGADO', 'horas_homologadas' => $horas, 'parecer' => $parecer];
    }
}
