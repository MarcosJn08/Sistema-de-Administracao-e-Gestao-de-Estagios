<?php

namespace Tests\Feature;

use App\Enums\ModalidadeEstagio;
use App\Enums\StatusCandidatura;
use App\Enums\StatusConvenio;
use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\StatusVaga;
use App\Enums\UserRole;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\Documento;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\ProfessorOrientador;
use App\Models\SupervisorEmpresa;
use App\Models\User;
use App\Models\Usuario;
use App\Models\Vaga;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function criarUsuarioComPerfil(string $role): User
    {
        return User::factory()->create([
            'perfil' => $role,
            'status' => 'ativo',
        ]);
    }

    private function criarEmpresa(User $user): EmpresaConcedente
    {
        return EmpresaConcedente::create([
            'user_id' => $user->id,
            'razao_social' => 'Empresa Teste LTDA',
            'cnpj' => '12345678000199',
            'endereco_completo' => 'Rua Principal, 123',
            'representante_legal' => 'Representante Teste',
            'status_convenio' => StatusConvenio::ATIVO,
        ]);
    }

    private function criarSupervisor(EmpresaConcedente $empresa): SupervisorEmpresa
    {
        return SupervisorEmpresa::create([
            'empresa_concedente_id' => $empresa->id,
            'nome' => 'Supervisor Teste',
            'cargo' => 'Gerente de TI',
            'formacao' => 'Engenharia de Software',
            'telefone' => '38999999999',
            'email' => 'supervisor@empresa.com',
        ]);
    }

    public function test_diretor_pode_obter_metricas_consolidadas(): void
    {
        $diretor = $this->criarUsuarioComPerfil(UserRole::DIRETOR->value);

        $curso = Curso::create([
            'nome' => 'Sistemas de Informação',
            'carga_horaria_estagio' => 300,
            'ativo' => true,
        ]);

        $empresaUser = $this->criarUsuarioComPerfil(UserRole::EMPRESA->value);
        $empresa = $this->criarEmpresa($empresaUser);
        $supervisor = $this->criarSupervisor($empresa);

        Convenio::create([
            'empresa_id' => $empresa->id,
            'numero_processo' => 'CONV-123',
            'data_inicio' => Carbon::now()->subMonths(6),
            'data_vencimento' => Carbon::now()->addDays(15),
            'status' => StatusConvenio::ATIVO,
        ]);

        $alunoUser = $this->criarUsuarioComPerfil(UserRole::ALUNO->value);
        $aluno = Aluno::create([
            'usuario_id' => $alunoUser->id,
            'matricula' => '2026001',
            'cpf' => '12345678900',
            'curso_nome' => 'Sistemas de Informação',
        ]);

        $estagio = Estagio::create([
            'aluno_id' => $aluno->id,
            'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id,
            'curso_id' => $curso->id,
            'modalidade' => ModalidadeEstagio::ORIENTADO,
            'data_inicio' => Carbon::now()->subMonth(),
            'data_termino' => Carbon::now()->addMonths(5),
            'carga_horaria_diaria' => 4,
            'carga_horaria_semanal' => 20,
            'meta_horas_tce' => 200,
            'status' => StatusEstagio::EM_ANDAMENTO,
        ]);

        Documento::create([
            'estagio_id' => $estagio->id,
            'aluno_id' => $aluno->id,
            'tipo' => 'TCE',
            'status' => StatusDocumento::PENDENTE,
        ]);

        Sanctum::actingAs($diretor);
        $response = $this->getJson('/api/dashboard/diretor');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'indicadores',
                    'estagios_por_status' => ['total', 'itens'],
                    'pendencias',
                    'proximos_vencimentos',
                    'atividades_recentes',
                ],
            ]);

        $this->assertEquals(1, $response->json('data.estagios_por_status.total'));
        $this->assertNotEmpty($response->json('data.pendencias'));
        $this->assertNotEmpty($response->json('data.proximos_vencimentos'));
    }

    public function test_empresa_pode_obter_metricas_das_suas_vagas_e_estagios(): void
    {
        $curso = Curso::create([
            'nome' => 'Sistemas',
            'carga_horaria_estagio' => 200,
            'ativo' => true,
        ]);

        $empresaUser = $this->criarUsuarioComPerfil(UserRole::EMPRESA->value);
        $empresa = $this->criarEmpresa($empresaUser);
        $empresa->convenio()->create([
            'status' => StatusConvenio::ATIVO,
            'data_inicio' => today()->subDay(),
            'data_vencimento' => today()->addYear(),
        ]);
        $supervisor = $this->criarSupervisor($empresa);

        $vaga = Vaga::create([
            'empresa_id' => $empresa->id,
            'curso_id' => $curso->id,
            'titulo' => 'Estágio Desenvolvedor',
            'area' => 'TI',
            'modalidade' => 'presencial',
            'tipo_estagio' => 'obrigatorio',
            'localizacao' => 'Remoto',
            'bolsa' => 1200.00,
            'carga_horaria_semanal' => 20,
            'horario' => '08:00 às 12:00',
            'quantidade' => 2,
            'descricao' => 'Descrição',
            'requisitos' => ['PHP', 'Laravel'],
            'beneficios' => ['Vale transporte'],
            'status' => StatusVaga::ATIVA,
        ]);

        $alunoUser = $this->criarUsuarioComPerfil(UserRole::ALUNO->value);
        $aluno = Aluno::create([
            'usuario_id' => $alunoUser->id,
            'matricula' => '2026002',
            'cpf' => '12345678901',
            'curso_nome' => 'Sistemas',
        ]);

        Candidatura::create([
            'vaga_id' => $vaga->id,
            'aluno_id' => $aluno->id,
            'status' => StatusCandidatura::EM_ANALISE,
            'carta_apresentacao' => 'Carta de apresentação teste',
            'data_candidatura' => Carbon::now(),
        ]);

        Estagio::create([
            'aluno_id' => $aluno->id,
            'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id,
            'curso_id' => $curso->id,
            'modalidade' => ModalidadeEstagio::ORIENTADO,
            'data_inicio' => Carbon::now()->subMonth(),
            'data_termino' => Carbon::now()->addMonths(5),
            'carga_horaria_diaria' => 4,
            'carga_horaria_semanal' => 20,
            'meta_horas_tce' => 200,
            'status' => StatusEstagio::EM_ANDAMENTO,
        ]);

        Sanctum::actingAs($empresaUser);
        $response = $this->getJson('/api/dashboard/empresa');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.vagas_ativas', 1)
            ->assertJsonPath('data.candidatos_totais', 1)
            ->assertJsonPath('data.candidatos_triagem', 1)
            ->assertJsonPath('data.estagiarios_ativos', 1);
    }

    public function test_professor_pode_obter_metricas_de_discentes_e_relatorios(): void
    {
        $curso = Curso::create([
            'nome' => 'TI',
            'carga_horaria_estagio' => 200,
            'ativo' => true,
        ]);

        $professorUser = $this->criarUsuarioComPerfil(UserRole::PROFESSOR->value);
        $professor = ProfessorOrientador::create([
            'usuario_id' => $professorUser->id,
            'siape_matricula' => '123456',
            'departamento_area' => 'TI',
            'titulacao' => 'Mestre',
            'telefone' => '38999999999',
            'max_orientados' => 10,
        ]);

        $empresaUser = $this->criarUsuarioComPerfil(UserRole::EMPRESA->value);
        $empresa = $this->criarEmpresa($empresaUser);
        $supervisor = $this->criarSupervisor($empresa);

        $alunoUser = $this->criarUsuarioComPerfil(UserRole::ALUNO->value);
        $aluno = Aluno::create([
            'usuario_id' => $alunoUser->id,
            'matricula' => '2026003',
            'cpf' => '12345678902',
            'curso_nome' => 'TI',
        ]);

        $estagio = Estagio::create([
            'aluno_id' => $aluno->id,
            'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id,
            'curso_id' => $curso->id,
            'professor_orientador_id' => $professor->id,
            'modalidade' => ModalidadeEstagio::ORIENTADO,
            'data_inicio' => Carbon::now()->subMonth(),
            'data_termino' => Carbon::now()->addMonths(5),
            'carga_horaria_diaria' => 4,
            'carga_horaria_semanal' => 20,
            'meta_horas_tce' => 200,
            'status' => StatusEstagio::EM_ANDAMENTO,
        ]);

        Documento::create([
            'estagio_id' => $estagio->id,
            'aluno_id' => $aluno->id,
            'tipo' => 'RELATORIO_PARCIAL',
            'status' => StatusDocumento::PENDENTE,
        ]);

        Sanctum::actingAs($professorUser);
        $response = $this->getJson('/api/dashboard/professor');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_discentes_orientados', 1)
            ->assertJsonPath('data.estagiarios_ativos', 1)
            ->assertJsonPath('data.pendencias_relatorios', 1);
    }

    public function test_aluno_pode_obter_metricas_pessoais_de_estagio_e_candidaturas(): void
    {
        $curso = Curso::create([
            'nome' => 'TI',
            'carga_horaria_estagio' => 200,
            'ativo' => true,
        ]);

        $alunoUser = $this->criarUsuarioComPerfil(UserRole::ALUNO->value);
        $aluno = Aluno::create([
            'usuario_id' => $alunoUser->id,
            'matricula' => '2026004',
            'cpf' => '12345678903',
            'curso_nome' => 'TI',
        ]);

        $empresaUser = $this->criarUsuarioComPerfil(UserRole::EMPRESA->value);
        $empresa = $this->criarEmpresa($empresaUser);
        $supervisor = $this->criarSupervisor($empresa);

        Estagio::create([
            'aluno_id' => $aluno->id,
            'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id,
            'curso_id' => $curso->id,
            'modalidade' => ModalidadeEstagio::ORIENTADO,
            'data_inicio' => Carbon::now()->subMonth(),
            'data_termino' => Carbon::now()->addMonths(5),
            'carga_horaria_diaria' => 4,
            'carga_horaria_semanal' => 20,
            'meta_horas_tce' => 200,
            'status' => StatusEstagio::EM_ANDAMENTO,
        ]);

        Documento::create([
            'aluno_id' => $aluno->id,
            'tipo' => 'TCE',
            'status' => StatusDocumento::NECESSITA_AJUSTES,
        ]);

        $vaga = Vaga::create([
            'empresa_id' => $empresa->id,
            'curso_id' => $curso->id,
            'titulo' => 'Vaga Dev',
            'area' => 'TI',
            'modalidade' => 'remoto',
            'tipo_estagio' => 'obrigatorio',
            'localizacao' => 'Remoto',
            'bolsa' => 1000,
            'carga_horaria_semanal' => 20,
            'horario' => '08:00',
            'quantidade' => 1,
            'descricao' => 'Desc',
            'requisitos' => ['PHP'],
            'beneficios' => ['VT'],
            'status' => StatusVaga::ATIVA,
        ]);

        Candidatura::create([
            'vaga_id' => $vaga->id,
            'aluno_id' => $aluno->id,
            'status' => StatusCandidatura::EM_ANALISE,
            'carta_apresentacao' => 'Carta de apresentação teste',
            'data_candidatura' => Carbon::now(),
        ]);

        Sanctum::actingAs($alunoUser);
        $response = $this->getJson('/api/dashboard/aluno');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pendencias_envio', 1)
            ->assertJsonPath('data.candidaturas_andamento', 1);

        $this->assertNotNull($response->json('data.estagio_ativo'));
    }
}
