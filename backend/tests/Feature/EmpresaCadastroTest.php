<?php

namespace Tests\Feature;

use App\Enums\StatusConvenio;
use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

#[Group('empresa')]
class EmpresaCadastroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_supervisor_informado_no_cadastro_fica_disponivel_para_vagas(): void
    {
        $dados = [
            ...$this->dados(false),
            'numero' => '10', 'bairro' => 'Centro', 'identidade_responsavel' => 'MG12345',
            'cargo_representante' => 'Diretora', 'remuneracao' => true, 'alimentacao' => false,
            'hospedagem' => false, 'transporte' => false,
            'inicio_pretendido' => now()->addDay()->toDateString(),
            'fim_pretendido' => now()->addYear()->toDateString(),
            'comprovante_endereco' => UploadedFile::fake()->create('endereco.pdf', 10, 'application/pdf'),
            'solicitacao_assinada' => UploadedFile::fake()->create('solicitacao.pdf', 10, 'application/pdf'),
            'salubridade_assinada' => UploadedFile::fake()->create('salubridade.pdf', 10, 'application/pdf'),
        ];
        $resposta = $this->post('/api/empresas/cadastro', $dados)->assertCreated();
        $empresa = EmpresaConcedente::findOrFail($resposta->json('data.id'));
        $this->assertSame('Supervisora Exemplo', $empresa->supervisores()->sole()->nome);
        $this->assertSame('Sistemas de Informação', $empresa->supervisores()->sole()->formacao);
    }

    public function test_gera_previa_sem_cadastrar_e_envia_a_solicitacao_assinada_para_analise(): void
    {
        $dados = $this->dados();
        $camposPdf = array_filter($dados, fn ($valor, $campo) => ! ($valor instanceof UploadedFile)
            && ! in_array($campo, ['password', 'declaracao'], true), ARRAY_FILTER_USE_BOTH);
        $camposPdf += [
            'inicio_pretendido' => '2026-12-01',
            'fim_pretendido' => '2027-12-01',
            'supervisor_nome' => 'Supervisor de Teste',
            'supervisor_cargo' => 'Supervisor',
            'supervisor_email' => 'supervisor@nova.example',
        ];
        $this->postJson('/api/empresas/cadastro/previa', [...$camposPdf, 'password' => $dados['password']])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $pdf = $this->postJson('/api/empresas/cadastro/previa', $camposPdf)
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertDatabaseEmpty('empresas_concedentes');
        $this->assertDatabaseEmpty('documentos_empresa');

        $this->withHeader('Accept', 'application/json')->post('/api/empresas/cadastro', [
            ...$dados, 'solicitacao_assinada' => UploadedFile::fake()->image('solicitacao.png'),
        ])->assertUnprocessable()->assertJsonValidationErrors('solicitacao_assinada');
        $resposta = $this->post('/api/empresas/cadastro', [
            ...$dados, 'solicitacao_assinada' => UploadedFile::fake()->createWithContent('solicitacao.pdf', $pdf->getContent()),
        ])->assertCreated()->assertJsonPath('data.convenio.status', StatusConvenio::PENDENTE_ANALISE->value);

        $convenio = $resposta->json('data.convenio.id');
        $documento = DocumentoEmpresa::where('tipo', 'solicitacao_assinada')->sole();
        $this->assertSame($pdf->getContent(), Storage::disk('local')->get($documento->path));
        $diretor = User::factory()->diretor()->create();
        $this->actingAs($diretor, 'sanctum')->get("/api/convenios/$convenio/documentos/{$documento->id}/download")
            ->assertOk()->assertDownload($documento->nomeDownload());
    }

    public function test_cadastro_publico_de_pessoa_juridica_cria_conta_convenio_e_arquivos_privados(): void
    {
        $resposta = $this->withHeader('Accept', 'application/json')->post('/api/empresas/cadastro', $this->dados())
            ->assertCreated()
            ->assertJsonPath('data.cnpj_cpf', '12ABC34501DE35')
            ->assertJsonPath('data.convenio.status', StatusConvenio::PENDENTE_ANALISE->value)
            ->assertJsonPath('data.convenio.data_vencimento', null)
            ->assertJsonMissingPath('data.cpf_representante')
            ->assertJsonMissingPath('data.password');

        $empresa = EmpresaConcedente::findOrFail($resposta->json('data.id'));
        $this->assertSame('Supervisora Exemplo', $empresa->supervisores()->sole()->nome);
        $this->assertSame('empresa', $empresa->user->role);
        $this->assertSame('empresa@nova.example', $empresa->user->email);
        $this->assertTrue(Hash::check('SenhaDeEmpresa2026!', $empresa->user->password));
        $this->assertDatabaseCount('documentos_empresa', 5);
        $this->assertDatabaseHas('historicos_convenio', ['convenio_id' => $empresa->convenio->id, 'acao' => 'cadastro']);
        foreach ($empresa->documentosCadastro as $documento) {
            $this->assertStringStartsWith('documentos_empresa/', $documento->path);
            Storage::disk('local')->assertExists($documento->path);
        }

        $token = $this->postJson('/api/auth/login', ['identifier' => '12.ABC.345/01DE-35', 'password' => 'SenhaDeEmpresa2026!'])
            ->assertOk()->assertJsonPath('data.role', 'empresa')->json('token');
        $this->withToken($token)->getJson('/api/empresas/me')->assertOk()
            ->assertJsonPath('data.id', $empresa->id)->assertJsonPath('data.cpf_representante', '52998224725');
    }

    public function test_pessoa_fisica_envia_documentos_proprios_e_pode_editar_contato(): void
    {
        $dados = $this->dados();
        unset($dados['contrato_social'], $dados['certidao_receita'], $dados['representante_legal'], $dados['cpf_representante'], $dados['cargo_representante']);
        $id = $this->withHeader('Accept', 'application/json')->post('/api/empresas/cadastro', [
            ...$dados, 'tipo' => 'fisica', 'cnpj_cpf' => '529.982.247-25', 'razao_social' => 'Pessoa Teste',
            'habilitacao' => 'Informática', 'conselho_fiscalizacao' => 'Conselho Teste', 'numero_registro' => '12345',
            'cursos_ofertados' => ['Técnico em Informática'], 'limite_estagiarios' => 1, 'periodo_oferta' => 'Semestral',
            'registro_profissional' => UploadedFile::fake()->image('documento.png'),
        ])->assertCreated()->assertJsonPath('data.representante_legal', 'Pessoa Teste')->json('data.id');
        $empresa = EmpresaConcedente::findOrFail($id);
        $this->assertNull($empresa->user->cnpj);
        $this->assertSame('52998224725', $empresa->cpf_representante);
        $this->assertDatabaseCount('documentos_empresa', 4);
        $this->withToken($empresa->user->createToken('teste')->plainTextToken)
            ->putJson('/api/empresas/me', ['endereco' => 'Rua Nova, 22', 'telefone' => '(33) 90000-1100'])
            ->assertOk()->assertJsonPath('data.endereco', 'Rua Nova, 22')->assertJsonPath('data.telefone', '33900001100');
        $this->putJson('/api/empresas/me', ['cnpj_cpf' => '123', 'role' => 'diretor', 'email' => 'outro@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors(['cnpj_cpf', 'role', 'email']);
    }

    public function test_validacao_rejeita_documento_fiscal_upload_e_campos_de_autorizacao(): void
    {
        $dados = $this->dados();
        unset($dados['solicitacao_assinada']);
        $this->withHeader('Accept', 'application/json')->post('/api/empresas/cadastro', [
            ...$dados, 'cnpj_cpf' => '11.111.111/1111-11', 'declaracao' => '0', 'role' => 'diretor',
            'contrato_social' => UploadedFile::fake()->create('contrato.pdf', 10, 'text/plain'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['cnpj_cpf', 'declaracao', 'role', 'contrato_social', 'solicitacao_assinada']);
        $this->assertDatabaseCount('usuarios', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('documentos_empresa'));
    }

    public function test_cadastro_duplicado_nao_vincula_nem_substitui_conta_existente(): void
    {
        $usuario = User::factory()->empresa()->create(['cnpj' => '12ABC34501DE35']);

        $this->withHeader('Accept', 'application/json')->post('/api/empresas/cadastro', $this->dados())
            ->assertUnprocessable()->assertJsonValidationErrors('cnpj_cpf');
        $this->assertNull($usuario->empresaConcedente);
        $this->assertDatabaseCount('usuarios', 1);
        $this->assertDatabaseCount('empresas_concedentes', 0);
    }

    public function test_falha_no_banco_desfaz_cadastro_e_remove_arquivos_ja_gravados(): void
    {
        DocumentoEmpresa::creating(static function (): void {
            throw new RuntimeException('Falha simulada ao gravar documento.');
        });

        $this->withHeader('Accept', 'application/json')->post('/api/empresas/cadastro', $this->dados())->assertServerError();
        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('empresas_concedentes', 0);
        $this->assertDatabaseCount('convenios', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('documentos_empresa'));
    }

    public function test_perfil_exige_autenticacao_e_role_empresa(): void
    {
        $this->getJson('/api/empresas/me')->assertUnauthorized();
        $usuario = User::factory()->diretor()->create();
        $this->withToken($usuario->createToken('teste')->plainTextToken)->getJson('/api/empresas/me')->assertForbidden();
    }

    private function dados(bool $imagem = true): array
    {
        return [
            'tipo' => 'juridica', 'razao_social' => 'Concedente de Teste Ltda', 'nome_fantasia' => 'Concedente teste',
            'cnpj_cpf' => '12.abc.345/01de-35', 'ramo_atividade' => 'Tecnologia',
            'representante_legal' => 'Representante Teste', 'cpf_representante' => '529.982.247-25',
            'email' => 'EMPRESA@NOVA.EXAMPLE', 'password' => 'SenhaDeEmpresa2026!', 'telefone' => '(33) 90000-2222',
            'supervisor_nome' => 'Supervisora Exemplo', 'supervisor_cargo' => 'Analista',
            'supervisor_formacao' => 'Sistemas de Informação', 'supervisor_telefone' => '33988887777',
            'supervisor_email' => 'supervisora@nova.example',
            'endereco' => 'Rua Exemplo, 10', 'cidade' => 'Almenara', 'estado' => 'mg', 'cep' => '39900-000', 'declaracao' => '1',
            'numero' => '10', 'bairro' => 'Centro', 'identidade_responsavel' => 'MG123456', 'cargo_representante' => 'Diretor',
            'remuneracao' => false, 'alimentacao' => false, 'hospedagem' => false, 'transporte' => false,
            'inicio_pretendido' => now()->addDay()->toDateString(), 'fim_pretendido' => now()->addYear()->toDateString(),
            'solicitacao_assinada' => UploadedFile::fake()->create('solicitacao.pdf', 20, 'application/pdf'),
            'salubridade_assinada' => UploadedFile::fake()->create('salubridade.pdf', 20, 'application/pdf'),
            'contrato_social' => UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf'),
            'certidao_receita' => UploadedFile::fake()->create('certidao.pdf', 20, 'application/pdf'),
            'comprovante_endereco' => $imagem ? UploadedFile::fake()->image('endereco.jpg') : UploadedFile::fake()->create('endereco.pdf', 20, 'application/pdf'),
        ];
    }
}
