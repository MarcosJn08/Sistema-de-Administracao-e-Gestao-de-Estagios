<?php

namespace Tests\Feature\Empresas;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class PerfilAlunoTest extends CasoEmpresa
{
    private const FOTO_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aCy8AAAAASUVORK5CYII=';

    public function test_perfil_e_triagem_usam_os_mesmos_dados_e_nao_expoem_endereco_nem_cep(): void
    {
        Storage::fake('local');
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $aluno = $this->aluno($curso);
        $aluno->turma->update(['nome' => 'SI 2026.1']);
        $vaga = $this->vaga($empresa, $curso);
        // A empresa deve ver o contato também em uma candidatura enviada antes do primeiro salvamento do perfil.
        $inscricao = $this->candidatura($vaga, $aluno);
        $inscricao->update(['habilidades' => ['Java'], 'resumo' => 'Resumo enviado.']);
        $outroAluno = $this->aluno($this->curso('Outro curso'));
        $this->getJson('/api/aluno/perfil')->assertUnauthorized();
        $this->autenticar($aluno->usuario);

        $formacao = [
            'instituicao' => 'IFNMG – Campus Almenara', 'matricula' => $aluno->matricula,
            'email' => $aluno->usuario->email, 'curso' => $curso->nome, 'turma' => 'SI 2026.1', 'turno' => 'noturno',
        ];
        $this->getJson('/api/aluno/perfil')->assertOk()
            ->assertJsonPath('data.perfil', null)->assertJsonPath('data.formacao', $formacao);
        $this->patchJson('/api/aluno/perfil', [
            'telefone' => '(33) 99999-0001', 'foto' => self::FOTO_PNG, 'endereco' => 'Endereço privado', 'cep' => '39900-000',
            'habilidades' => ['PHP'], 'resumo' => 'Resumo atual.', 'experiencia' => 'Experiência atual.',
            'usuario_id' => $outroAluno->usuario_id, 'formacao' => ['curso' => 'Curso não oficial'],
        ])->assertOk()->assertJsonPath('data.formacao', $formacao)->assertJsonPath('data.perfil.foto', self::FOTO_PNG);
        $this->assertDatabaseHas('perfis_aluno', ['usuario_id' => $aluno->usuario_id, 'telefone' => '(33) 99999-0001']);
        $this->assertDatabaseMissing('perfis_aluno', ['usuario_id' => $outroAluno->usuario_id]);
        $this->getJson('/api/aluno/perfil')->assertOk()->assertJsonPath('data.perfil.endereco', 'Endereço privado')
            ->assertJsonPath('data.perfil.habilidades', ['PHP'])->assertJsonPath('data.perfil.experiencia', 'Experiência atual.');
        $this->getJson('/api/aluno/candidaturas')->assertOk()->assertJsonPath('data.items.0.formacao', $formacao)
            ->assertJsonPath('data.items.0.habilidades', ['Java'])->assertJsonPath('data.items.0.resumo', 'Resumo enviado.');

        $this->autenticar($outroAluno->usuario);
        $this->getJson('/api/aluno/perfil')->assertOk()->assertJsonPath('data.perfil', null)
            ->assertJsonPath('data.formacao.curso', 'Outro curso');
        $url = "/api/empresa/candidatos/{$inscricao->id}";
        $this->autenticar($this->empresaVigente()->user);
        $this->getJson($url)->assertNotFound();

        $this->autenticar($empresa->user);
        $this->getJson('/api/aluno/perfil')->assertForbidden();
        $this->patchJson('/api/aluno/perfil', ['telefone' => '33999990002'])->assertForbidden();
        $this->getJson($url)->assertOk()->assertJsonPath('data.formacao', $formacao)
            ->assertJsonPath('data.telefone', '(33) 99999-0001')->assertJsonPath('data.foto', self::FOTO_PNG)
            ->assertJsonPath('data.habilidades', ['Java'])->assertJsonMissingPath('data.endereco')->assertJsonMissingPath('data.cep');
        $this->getJson("/api/empresa/vagas/{$vaga->id}/candidatos")->assertOk()
            ->assertJsonMissingPath('data.items.0.foto')->assertJsonMissingPath('data.items.0.telefone');

        $this->autenticar($aluno->usuario);
        $this->patchJson('/api/aluno/perfil', ['foto' => null, 'telefone' => null])->assertOk()
            ->assertJsonPath('data.perfil.habilidades', ['PHP']);
        $this->autenticar($empresa->user);
        $this->getJson($url)->assertOk()->assertJsonPath('data.foto', null)->assertJsonPath('data.telefone', null);
    }

    public function test_valida_foto_telefone_e_retorna_formacao_vazia_sem_vinculo(): void
    {
        $usuario = User::factory()->create();
        $this->autenticar($usuario);
        $this->getJson('/api/aluno/perfil')->assertOk()->assertJsonPath('data.formacao.email', $usuario->email)
            ->assertJsonPath('data.formacao.curso', null)->assertJsonPath('data.formacao.turma', null);
        $this->patchJson('/api/aluno/perfil', [
            'telefone' => '1234', 'foto' => str_replace('image/png', 'image/jpeg', self::FOTO_PNG), 'cep' => '999',
        ])->assertUnprocessable()->assertJsonValidationErrors(['telefone', 'foto', 'cep']);
        $this->assertDatabaseEmpty('perfis_aluno');
    }
}
