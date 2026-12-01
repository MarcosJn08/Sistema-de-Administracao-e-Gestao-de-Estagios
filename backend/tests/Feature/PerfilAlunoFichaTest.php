<?php

namespace Tests\Feature;

use App\Models\Aluno;
use App\Models\Curso;
use App\Models\Turma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PerfilAlunoFichaTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_reconhece_dados_salvos_sem_visitar_etapas_e_usa_a_turma_atual(): void
    {
        $user = User::factory()->create();
        $curso = Curso::create(['nome' => 'Curso do aluno', 'modalidade' => 'superior', 'carga_horaria_estagio' => 200]);
        $turma = Turma::create(['curso_id' => $curso->id, 'nome' => 'Turma atual', 'ano' => 2026, 'semestre' => 2, 'turno' => 'noturno']);
        $aluno = Aluno::create([
            'usuario_id' => $user->id, 'turma_id' => $turma->id, 'matricula' => $user->matricula, 'cpf' => $user->cpf,
            'dados_perfil' => [
                'naturalidade' => 'Almenara', 'uf_naturalidade' => 'MG', 'data_nascimento' => '2004-01-01',
                'filiacao' => 'Família Exemplo', 'estado_civil' => 'Solteiro(a)', 'sexo' => 'Feminino',
                'identidade' => '12345', 'orgao_expedidor' => 'SSP',
                'serie_modulo_periodo' => '', 'turno' => '',
                'logradouro' => 'Rua das Flores', 'numero' => '12', 'bairro' => 'Centro',
                'cidade' => 'Almenara', 'uf' => 'MG', 'cep' => '39900000',
            ],
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/aluno/ficha-matricula')->assertOk()
            ->assertJsonPath('data.perfil.serie_modulo_periodo', '2')
            ->assertJsonPath('data.perfil.turno', 'Noturno')
            ->assertJsonPath('data.checklist.etapas.0.concluida', true)
            ->assertJsonPath('data.checklist.etapas.1.concluida', true)
            ->assertJsonPath('data.checklist.etapas.2.concluida', false)
            ->assertJsonPath('data.checklist.percentual', 67);

        $aluno->update(['dados_perfil' => [...$aluno->dados_perfil, 'bairro' => '   ']]);
        $this->getJson('/api/aluno/ficha-matricula')->assertOk()
            ->assertJsonPath('data.checklist.etapas.1.concluida', false)
            ->assertJsonPath('data.checklist.etapas.1.pendentes', ['bairro'])
            ->assertJsonPath('data.checklist.percentual', 33);
    }

    public function test_progresso_da_ficha_pdf_e_analise_sem_alterar_o_portfolio(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $curso = Curso::create(['nome' => 'Sistemas de Informação', 'carga_horaria_estagio' => 200]);
        $turma = Turma::create(['curso_id' => $curso->id, 'nome' => 'SI', 'ano' => 2026, 'semestre' => 2, 'turno' => 'noturno']);
        $aluno = Aluno::create(['usuario_id' => $user->id, 'turma_id' => $turma->id, 'matricula' => $user->matricula, 'cpf' => $user->cpf]);
        Sanctum::actingAs($user);

        $rota = '/api/aluno/ficha-matricula';
        $this->getJson($rota)->assertOk()->assertJsonPath('data.checklist.percentual', 0)
            ->assertJsonPath('data.perfil.serie_modulo_periodo', '2')->assertJsonPath('data.perfil.turno', 'Noturno');
        $this->patchJson($rota, ['serie_modulo_periodo' => '4', 'turno' => 'Matutino'])
            ->assertUnprocessable()->assertJsonValidationErrors(['serie_modulo_periodo', 'turno']);
        $this->patchJson('/api/aluno/perfil', ['telefone' => '(33) 99999-0001', 'habilidades' => ['PHP']])->assertOk();

        $dados = [
            'naturalidade' => 'Almenara', 'uf_naturalidade' => 'MG', 'data_nascimento' => '2004-01-01', 'filiacao' => 'Família Exemplo',
            'estado_civil' => 'Solteiro(a)', 'sexo' => 'Feminino', 'identidade' => 'MG12.345.678-X', 'orgao_expedidor' => 'SSP',
            'telefone' => '(33) 99999-0002',
        ];
        $this->patchJson($rota, $dados)->assertOk()->assertJsonPath('data.checklist.percentual', 33)
            ->assertJsonPath('data.perfil.identidade', 'MG12.345.678-X');
        $this->patchJson($rota, [
            'logradouro' => 'Rua das Flores', 'numero' => '12', 'bairro' => 'Centro', 'cidade' => 'Almenara', 'uf' => 'MG', 'cep' => '39900000',
        ])->assertOk()->assertJsonPath('data.checklist.percentual', 67);
        $this->assertSame('Rua das Flores', $aluno->fresh()->dados_perfil['logradouro']);
        $pdf = $this->get('/api/aluno/ficha-matricula/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $arquivo = fn () => UploadedFile::fake()->create('ficha.pdf', 30, 'application/pdf');
        $id = $this->post('/api/aluno/ficha-matricula', ['arquivo' => $arquivo()])->assertCreated()->json('data.id');
        $this->postJson('/api/aluno/ficha-matricula/enviar')->assertOk()->assertJsonPath('data.status', 'EM_ANALISE');
        $this->getJson($rota)->assertJsonPath('data.checklist.completo', false);
        $diretor = User::factory()->diretor()->create();
        Sanctum::actingAs($diretor);
        $this->patchJson("/api/diretor/fichas-matricula/{$id}", ['status' => 'NECESSITA_AJUSTES', 'observacoes' => 'Corrija o endereço.'])->assertOk();
        Sanctum::actingAs($user);
        $this->getJson($rota)->assertJsonPath('data.ficha.observacoes', 'Corrija o endereço.');
        $id = $this->post('/api/aluno/ficha-matricula', ['arquivo' => $arquivo()])->assertCreated()->json('data.id');
        $this->postJson('/api/aluno/ficha-matricula/enviar')->assertOk();
        Sanctum::actingAs($diretor);
        $this->patchJson("/api/diretor/fichas-matricula/{$id}", ['secretaria' => ['situacao' => 'MATRICULADO']])
            ->assertOk()->assertJsonPath('data.secretaria.situacao', 'MATRICULADO');
        $this->get("/api/diretor/fichas-matricula/{$id}/arquivo?gerado=1")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post("/api/diretor/fichas-matricula/{$id}/arquivo", ['arquivo' => $arquivo()])
            ->assertCreated()->assertJsonPath('data.tem_arquivo_direcao', true);
        $ficha = \App\Models\Documento::findOrFail($id);
        $this->assertNotSame($ficha->arquivo_path, $ficha->arquivo_direcao_path);
        Storage::disk('local')->assertExists([$ficha->arquivo_path, $ficha->arquivo_direcao_path]);
        $this->get("/api/diretor/fichas-matricula/{$id}/arquivo?direcao=1")->assertOk();
        $this->patchJson("/api/diretor/fichas-matricula/{$id}", ['status' => 'DEFERIDO'])->assertOk();
        Sanctum::actingAs($user);
        $this->getJson($rota)->assertJsonPath('data.checklist.percentual', 100)->assertJsonPath('data.checklist.completo', true);
        $this->patchJson($rota, ['logradouro' => 'Outra rua'])->assertUnprocessable();
        $this->post('/api/aluno/ficha-matricula', ['arquivo' => $arquivo()])->assertUnprocessable();
        $this->getJson('/api/aluno/perfil')->assertOk()
            ->assertJsonPath('data.perfil.telefone', '(33) 99999-0001')->assertJsonPath('data.perfil.habilidades', ['PHP'])
            ->assertJsonMissingPath('data.perfil.logradouro');
        $this->patchJson('/api/aluno/perfil', ['resumo' => 'Portfólio atualizado depois da aprovação.'])->assertOk();
        $this->getJson($rota)->assertJsonPath('data.perfil.telefone', '(33) 99999-0002')->assertJsonPath('data.checklist.percentual', 100);
    }
}
