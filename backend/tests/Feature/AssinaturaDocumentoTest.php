<?php

namespace Tests\Feature;

use App\Enums\ModalidadeEstagio;
use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\TipoDocumento;
use App\Enums\UserRole;
use App\Models\Aluno;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\Documento;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\SupervisorEmpresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssinaturaDocumentoTest extends TestCase
{
    use RefreshDatabase;

    private function criarUsuario(string $perfil, string $email): User
    {
        return User::create([
            'nome' => "Usuario {$perfil}",
            'email' => $email,
            'password' => bcrypt('password123'),
            'role' => $perfil,
            'perfil' => $perfil,
            'status' => 'ativo',
            'ativo' => true,
            'is_active' => true,
        ]);
    }

    public function test_fluxo_triplice_assinatura_tce_e_verificacao_hash(): void
    {
        Storage::fake('local');

        $curso = Curso::create(['nome' => 'Informática', 'carga_horaria_estagio' => 200, 'ativo' => true]);

        $alunoUser = $this->criarUsuario(UserRole::ALUNO->value, 'aluno@aluno.ifnmg.edu.br');
        $aluno = Aluno::create([
            'usuario_id' => $alunoUser->id,
            'matricula' => '2026001',
            'cpf' => '11122233344',
            'curso_nome' => 'Informática',
        ]);

        $empresaUser = $this->criarUsuario(UserRole::EMPRESA->value, 'empresa@teste.com');
        $empresa = EmpresaConcedente::create([
            'user_id' => $empresaUser->id,
            'razao_social' => 'Tech Corp',
            'cnpj' => '12345678000199',
            'endereco_completo' => 'Rua Tech, 100',
            'representante_legal' => 'Diretor Tech',
            'ativo' => true,
        ]);
        $supervisor = SupervisorEmpresa::create([
            'usuario_id' => $empresaUser->id,
            'empresa_concedente_id' => $empresa->id,
            'nome' => 'Supervisor Tech',
            'cargo' => 'Tech Lead',
            'formacao' => 'Engenharia de Software',
            'email' => 'empresa@teste.com',
            'telefone' => '38999999999',
            'ativo' => true,
        ]);

        $diretorUser = $this->criarUsuario(UserRole::DIRETOR->value, 'diretor@ifnmg.edu.br');
        Convenio::factory()->vigente()->create([
            'empresa_id' => $empresa->id,
            'homologado_por' => $diretorUser->id,
        ]);

        $estagio = Estagio::create([
            'aluno_id' => $aluno->id,
            'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id,
            'curso_id' => $curso->id,
            'modalidade' => ModalidadeEstagio::ORIENTADO,
            'data_inicio' => Carbon::now(),
            'data_termino' => Carbon::now()->addMonths(6),
            'carga_horaria_diaria' => 4,
            'carga_horaria_semanal' => 20,
            'meta_horas_tce' => 200,
            'status' => StatusEstagio::EM_ANDAMENTO,
        ]);

        $file = UploadedFile::fake()->create('tce.pdf', 100, 'application/pdf');
        $path = $file->store('documentos', 'local');

        $documento = Documento::create([
            'estagio_id' => $estagio->id,
            'aluno_id' => $aluno->id,
            'tipo' => TipoDocumento::TCE,
            'status' => StatusDocumento::EM_ANALISE,
        ]);
        $documento->forceFill([
            'arquivo_path' => $path,
            'arquivo_nome' => 'tce.pdf',
            'arquivo_mime' => 'application/pdf',
            'arquivo_tamanho' => 1024,
            'enviado_por' => $alunoUser->id,
        ])->save();

        // 1. Aluno assina
        Sanctum::actingAs($alunoUser);
        $resAluno = $this->postJson("/api/documentos/{$documento->id}/assinar");
        $resAluno->assertCreated()
            ->assertJsonPath('data.tipo_parte', 'aluno')
            ->assertJsonPath('data.user_id', $alunoUser->id);

        $this->assertNotNull($resAluno->json('data.hash_sha256'));

        // Consulta de assinaturas
        $resStatus1 = $this->getJson("/api/documentos/{$documento->id}/assinaturas");
        $resStatus1->assertOk()
            ->assertJsonPath('data.assinaturas.aluno.assinado', true)
            ->assertJsonPath('data.assinaturas.empresa.assinado', false)
            ->assertJsonPath('data.assinaturas.ifnmg.assinado', false)
            ->assertJsonPath('data.todas_assinadas', false);

        // 2. Empresa assina
        Sanctum::actingAs($empresaUser);
        $resEmpresa = $this->postJson("/api/documentos/{$documento->id}/assinar");
        $resEmpresa->assertCreated()
            ->assertJsonPath('data.tipo_parte', 'empresa');

        // 3. Diretor / IFNMG assina
        Sanctum::actingAs($diretorUser);
        $resDiretor = $this->postJson("/api/documentos/{$documento->id}/assinar");
        $resDiretor->assertCreated()
            ->assertJsonPath('data.tipo_parte', 'ifnmg');

        // Documento deve ter sido promovido para DEFERIDO após tríplice assinatura
        $documento->refresh();
        $this->assertEquals(StatusDocumento::DEFERIDO, $documento->status);

        // Consulta de status final
        $resStatusFinal = $this->getJson("/api/documentos/{$documento->id}/assinaturas");
        $resStatusFinal->assertOk()
            ->assertJsonPath('data.todas_assinadas', true)
            ->assertJsonPath('data.pendencias', []);

        // 4. Verificação pública de hash
        $hashGerado = $resDiretor->json('data.hash_sha256');
        $resVerificar = $this->getJson("/api/documentos/{$documento->id}/verificar-hash?hash={$hashGerado}");
        $resVerificar->assertOk()
            ->assertJsonPath('data.autentico', true)
            ->assertJsonPath('data.total_assinaturas', 3);
    }
}
