<?php

namespace Tests\Feature;

use App\Enums\StatusConvenio;
use App\Enums\StatusCurso;
use App\Models\Aluno;
use App\Models\Candidatura;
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

    public function test_empresa_so_triage_suas_vagas_e_baixa_curriculo_privado(): void
    {
        Storage::fake('local');
        $vaga = $this->vaga();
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
        $this->patchJson($status, ['status' => 'outro'])->assertUnprocessable()->assertJsonValidationErrors('status');
        foreach (['aprovado', 'em_analise', 'reprovado'] as $novo) {
            $this->patchJson($status, ['status' => $novo])->assertOk()->assertJsonPath('data.status', $novo);
        }
        $this->autenticar($aluno->usuario);
        $this->getJson('/api/aluno/candidaturas')->assertOk()->assertJsonPath('data.items.0.status', 'reprovado');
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

        return $user->aluno()->create([
            'turma_id' => $turma->id, 'matricula' => $user->matricula, 'cpf' => fake()->unique()->numerify('###########'),
        ]);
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
