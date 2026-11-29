<?php

namespace Tests\Feature;

use App\Enums\StatusCandidatura;
use App\Enums\StatusConvenio;
use App\Enums\StatusCurso;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\EmpresaConcedente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('empresa')]
class VagaEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function test_criar_editar_publicar_pausar_retomar_e_encerrar_vaga_propria(): void
    {
        $empresa = $this->empresa();
        $curso = $this->curso();
        $this->autenticar($empresa->user);
        $this->getJson('/api/empresa/vagas/cursos')->assertOk()->assertJsonPath('data.0.id', $curso->id);

        $id = $this->postJson('/api/empresa/vagas', $this->dados($curso))
            ->assertCreated()->assertJsonPath('data.status', 'rascunho')->assertJsonPath('data.data_publicacao', null)
            ->assertJsonPath('data.candidaturas.total', 0)->json('data.id');
        $url = "/api/empresa/vagas/{$id}";
        $this->patchJson("$url/status", ['status' => 'ativa'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->putJson($url, ['horario' => '14h às 18h', 'bolsa' => 980.50, 'requisitos' => ['PHP', 'SQL']])
            ->assertOk()->assertJsonPath('data.horario', '14h às 18h')->assertJsonPath('data.bolsa', '980.50')
            ->assertJsonPath('data.requisitos.1', 'SQL');

        $empresa->convenio->update([
            'status' => StatusConvenio::ATIVO, 'data_inicio' => Convenio::hoje()->toDateString(),
            'data_vencimento' => Convenio::hoje()->addYears(5)->toDateString(), 'homologado_em' => now(),
        ]);
        $this->patchJson("$url/status", ['status' => 'ativa'])->assertOk()
            ->assertJsonPath('data.status', 'ativa')->assertJsonPath('data.publicada', true);
        $publicadaEm = $this->getJson($url)->assertOk()->json('data.data_publicacao');
        $this->assertNotNull($publicadaEm);
        $curso->update(['status' => StatusCurso::INATIVO]);
        $this->getJson('/api/empresa/vagas')->assertOk()
            ->assertJsonPath('data.items.0.publicada', false)->assertJsonPath('data.metricas.vagas_ativas', 0);
        $curso->update(['status' => StatusCurso::ATIVO]);
        $this->patchJson("$url/status", ['status' => 'pausada'])->assertOk()->assertJsonPath('data.status', 'pausada');
        $this->patchJson("$url/status", ['status' => 'ativa'])->assertOk()->assertJsonPath('data.data_publicacao', $publicadaEm);
        $this->getJson('/api/empresa/vagas?status=ativa&busca=desenvolvimento')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.metricas.vagas_ativas', 1);
        $this->patchJson("$url/status", ['status' => 'encerrada'])->assertOk()->assertJsonPath('data.status', 'encerrada');
        $this->patchJson("$url/status", ['status' => 'ativa'])->assertUnprocessable();
        $this->putJson($url, ['titulo' => 'Troca indevida'])->assertUnprocessable();
    }

    public function test_outra_empresa_nao_lista_le_edita_nem_publica_vaga_alheia(): void
    {
        $dona = $this->empresa();
        $outra = $this->empresa();
        $curso = $this->curso();
        $this->autenticar($dona->user);
        $id = $this->postJson('/api/empresa/vagas', $this->dados($curso))->assertCreated()->json('data.id');

        $this->autenticar($outra->user);
        $this->getJson('/api/empresa/vagas')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson("/api/empresa/vagas/{$id}")->assertNotFound();
        $this->putJson("/api/empresa/vagas/{$id}", ['titulo' => 'Outra vaga'])->assertNotFound();
        $this->patchJson("/api/empresa/vagas/{$id}/status", ['status' => 'encerrada'])->assertNotFound();

        $this->autenticar(User::factory()->diretor()->create());
        $this->getJson('/api/empresa/vagas')->assertForbidden();
    }

    public function test_curso_inativo_requisitos_e_campos_controlados_sao_validados(): void
    {
        $empresa = $this->empresa();
        $curso = $this->curso();
        $inativo = Curso::create(['nome' => 'Curso inativo', 'carga_horaria_estagio' => 200, 'status' => StatusCurso::INATIVO]);
        $this->autenticar($empresa->user);
        $this->getJson('/api/empresa/vagas/cursos')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/empresa/vagas', [
            ...$this->dados($inativo), 'empresa_id' => $empresa->id, 'status' => 'ativa', 'requisitos' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['curso_id', 'empresa_id', 'status', 'requisitos']);

        $id = $this->postJson('/api/empresa/vagas', $this->dados($curso))->assertCreated()->json('data.id');
        $empresa->convenio->update([
            'status' => StatusConvenio::ATIVO, 'data_inicio' => Convenio::hoje()->subYears(5)->toDateString(),
            'data_vencimento' => Convenio::hoje()->subDay()->toDateString(), 'homologado_em' => now(),
        ]);
        $this->patchJson("/api/empresa/vagas/{$id}/status", ['status' => 'ativa'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $empresa->convenio->update(['data_vencimento' => Convenio::hoje()->addDay()->toDateString()]);
        $curso->update(['status' => StatusCurso::INATIVO]);
        $this->patchJson("/api/empresa/vagas/{$id}/status", ['status' => 'ativa'])->assertUnprocessable()->assertJsonValidationErrors('curso_id');
    }

    public function test_metricas_contam_candidaturas_reais_e_impedem_troca_do_curso(): void
    {
        $empresa = $this->empresa();
        $curso = $this->curso();
        $outroCurso = Curso::create(['nome' => 'Curso B', 'carga_horaria_estagio' => 200, 'status' => StatusCurso::ATIVO]);
        $this->autenticar($empresa->user);
        $id = $this->postJson('/api/empresa/vagas', $this->dados($curso))->assertCreated()->json('data.id');
        $turma = $curso->turmas()->create(['nome' => 'Turma 1', 'ano' => 2026, 'semestre' => 1]);
        foreach (StatusCandidatura::cases() as $i => $status) {
            $usuario = User::factory()->create();
            $aluno = Aluno::create([
                'usuario_id' => $usuario->id, 'turma_id' => $turma->id, 'matricula' => $usuario->matricula, 'cpf' => "0000000000{$i}",
            ]);
            Candidatura::create([
                'vaga_id' => $id, 'aluno_id' => $aluno->id, 'status' => $status, 'carta_apresentacao' => 'Carta de teste',
                'curriculo_path' => 'curriculos/arquivo.pdf', 'data_candidatura' => now(),
            ]);
        }

        $this->getJson("/api/empresa/vagas/{$id}")->assertOk()
            ->assertJsonPath('data.candidaturas', ['total' => 3, 'em_analise' => 1, 'aprovados' => 1, 'reprovados' => 1]);
        $this->getJson('/api/empresa/vagas?busca=nada')->assertOk()
            ->assertJsonPath('data.total', 0)->assertJsonPath('data.metricas.candidatos_totais', 3);
        $this->putJson("/api/empresa/vagas/{$id}", ['curso_id' => $outroCurso->id])
            ->assertUnprocessable()->assertJsonValidationErrors('curso_id');
    }

    private function empresa(): EmpresaConcedente
    {
        $usuario = User::factory()->empresa()->create();
        $empresa = $usuario->empresaConcedente()->create([
            'cnpj' => $usuario->cnpj, 'razao_social' => 'Empresa de teste',
            'endereco_completo' => 'Rua de Teste, 12', 'representante_legal' => 'Representante Teste',
        ]);
        $empresa->convenio()->create();

        return $empresa;
    }

    private function curso(): Curso
    {
        return Curso::create(['nome' => 'Sistemas de Informação', 'carga_horaria_estagio' => 400, 'status' => StatusCurso::ATIVO]);
    }

    private function autenticar(User $usuario): void
    {
        Auth::forgetGuards();
        $this->withToken($usuario->createToken('teste')->plainTextToken);
    }

    private function dados(Curso $curso): array
    {
        return [
            'curso_id' => $curso->id, 'titulo' => 'Desenvolvimento Web', 'area' => 'Tecnologia',
            'modalidade' => 'hibrido', 'tipo_estagio' => 'nao_obrigatorio', 'localizacao' => 'Almenara - MG',
            'bolsa' => 900, 'carga_horaria_semanal' => 20, 'quantidade' => 1,
            'descricao' => 'Apoio ao desenvolvimento em equipe.', 'atividades_principais' => 'Desenvolver sistemas.',
            'numero_apolice' => 'AP-456', 'nome_seguradora' => 'Seguradora Teste',
            'requisitos' => ['PHP'], 'beneficios' => ['Seguro de vida'],
        ];
    }
}
