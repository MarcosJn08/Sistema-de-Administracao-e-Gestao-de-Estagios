<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusConvenio;
use App\Models\EmpresaConcedente;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class ValidacaoCadastroEmpresaTest extends CasoEmpresa
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public static function camposInvalidos(): iterable
    {
        yield 'tipo ausente' => ['tipo', null];
        yield 'tipo desconhecido' => ['tipo', 'publica'];
        yield 'razão curta' => ['razao_social', 'AB'];
        yield 'razão longa' => ['razao_social', str_repeat('á', 121)];
        yield 'nome fantasia longo' => ['nome_fantasia', str_repeat('a', 121)];
        yield 'nome fantasia não escalar' => ['nome_fantasia', ['nome']];
        yield 'ramo curto' => ['ramo_atividade', 'A'];
        yield 'ramo longo' => ['ramo_atividade', str_repeat('a', 121)];
        yield 'endereço em branco' => ['endereco', '   '];
        yield 'endereço curto' => ['endereco', 'Rua'];
        yield 'endereço longo' => ['endereco', str_repeat('a', 256)];
        yield 'cidade curta' => ['cidade', 'A'];
        yield 'cidade longa' => ['cidade', str_repeat('a', 101)];
        yield 'UF inválida' => ['estado', 'XX'];
        yield 'UF omitida' => ['estado', null];
        yield 'CEP curto' => ['cep', '39900-00'];
        yield 'CEP com letra' => ['cep', '39900-0A0'];
        yield 'CEP longo' => ['cep', '39900-0000'];
        yield 'telefone curto' => ['telefone', '(33) 333-1234'];
        yield 'telefone longo' => ['telefone', '(033) 99999-1234'];
        yield 'telefone com letras' => ['telefone', 'SAC: 3333333333'];
        yield 'CNPJ com dígito inválido' => ['cnpj_cpf', '11.222.333/0001-82'];
        yield 'CNPJ alfanumérico com dígito inválido' => ['cnpj_cpf', '12.ABC.345/01DE-36'];
        yield 'CNPJ todo repetido' => ['cnpj_cpf', '00.000.000/0000-00'];
        yield 'CPF apresentado como CNPJ' => ['cnpj_cpf', '529.982.247-25'];
        yield 'CNPJ de tipo numérico no JSON' => ['cnpj_cpf', 11222333000181];
        yield 'representante omitido' => ['representante_legal', null];
        yield 'representante curto' => ['representante_legal', 'AB'];
        yield 'CPF do representante com dígito inválido' => ['cpf_representante', '529.982.247-24'];
        yield 'CPF do representante repetido' => ['cpf_representante', '111.111.111-11'];
        yield 'e-mail sem domínio' => ['email', 'empresa@'];
        yield 'e-mail como lista' => ['email', ['empresa@example.test']];
        yield 'senha menor que o mínimo' => ['password', 'Aa12345'];
        yield 'senha sem minúscula' => ['password', 'EMPRESA12345'];
        yield 'senha sem maiúscula' => ['password', 'empresa12345'];
        yield 'senha sem número' => ['password', 'EmpresaForte'];
        yield 'senha além de 72 bytes ASCII' => ['password', 'Aa1'.str_repeat('b', 70)];
        yield 'senha multibyte além de 72 bytes' => ['password', 'Aa1'.str_repeat('á', 35)];
        yield 'byte nulo na senha' => ['password', "Empresa\0Forte123"];
        yield 'declaração falsa' => ['declaracao', false];
        yield 'declaração ausente' => ['declaracao', null];
        yield 'declaração fora dos aceitos' => ['declaracao', 'talvez'];
        yield 'não aceita conta escolhida' => ['user_id', 101];
        yield 'não aceita perfil escolhido' => ['role', 'diretor'];
        yield 'não aceita convênio pré-aprovado' => ['status_convenio', 'ATIVO'];
    }

    #[DataProvider('camposInvalidos')]
    public function test_dado_invalido_nao_cria_conta_proposta_ou_documentos(string $campo, mixed $valor): void
    {
        $this->post('/api/empresas/cadastro', [...$this->dados(), $campo => $valor])
            ->assertUnprocessable()->assertJsonValidationErrors($campo);
        $this->semCadastro();
    }

    public static function arquivosInvalidos(): iterable
    {
        yield 'PJ sem contrato' => ['juridica', 'contrato_social', 'ausente'];
        yield 'PJ sem certidão' => ['juridica', 'certidao_receita', 'ausente'];
        yield 'PJ sem comprovante' => ['juridica', 'comprovante_endereco', 'ausente'];
        yield 'PF sem identificação' => ['fisica', 'registro_profissional', 'ausente'];
        yield 'PF sem comprovante' => ['fisica', 'comprovante_endereco', 'ausente'];
        yield 'PJ com documento exclusivo de PF' => ['juridica', 'registro_profissional', 'pdf'];
        yield 'PF com contrato social' => ['fisica', 'contrato_social', 'pdf'];
        yield 'PF com certidão de PJ' => ['fisica', 'certidao_receita', 'pdf'];
        yield 'campo preenchido com texto' => ['juridica', 'contrato_social', 'string'];
        yield 'texto disfarçado de PDF' => ['juridica', 'contrato_social', 'texto'];
        yield 'PDF com extensão incorreta' => ['juridica', 'certidao_receita', 'extensao'];
        yield 'PJ acima de 5 MiB' => ['juridica', 'comprovante_endereco', 'grande'];
        yield 'PF acima de 5 MiB' => ['fisica', 'registro_profissional', 'grande'];
    }

    #[DataProvider('arquivosInvalidos')]
    public function test_validacao_de_documentos_por_tipo(string $tipo, string $campo, string $entrada): void
    {
        $dados = $this->dados($tipo);
        $dados[$campo] = match ($entrada) {
            'ausente' => null,
            'pdf' => $this->pdf(),
            'extensao' => $this->pdf('arquivo.txt'),
            'string' => 'caminho/arquivo.pdf',
            'grande' => UploadedFile::fake()->create('grande.pdf', 5121, 'application/pdf'),
            'texto' => $this->arquivoComConteudo('texto.pdf', 'Este arquivo contém apenas texto.'),
        };
        $this->post('/api/empresas/cadastro', $dados)->assertUnprocessable()->assertJsonValidationErrors($campo);
        $this->semCadastro();
    }

    public static function documentosValidos(): iterable
    {
        yield 'PJ numérico com máscara' => ['juridica', '11.222.333/0001-81', '11222333000181', '11.222.333/0001-81'];
        yield 'PJ numérico sem máscara' => ['juridica', '11222333000181', '11222333000181', 'empresa@cadastro.example'];
        yield 'PJ alfanumérico com máscara' => ['juridica', '12.abc.345/01de-35', '12ABC34501DE35', '12.abc.345/01de-35'];
        yield 'PJ alfanumérico sem máscara' => ['juridica', '12ABC34501DE35', '12ABC34501DE35', 'empresa@cadastro.example'];
        yield 'PF com máscara' => ['fisica', '529.982.247-25', '52998224725', 'empresa@cadastro.example'];
        yield 'PF sem máscara' => ['fisica', '11144477735', '11144477735', 'empresa@cadastro.example'];
    }

    #[DataProvider('documentosValidos')]
    public function test_normaliza_cadastro_preserva_integridade_dos_arquivos_e_autentica(string $tipo, string $documento, string $normalizado, string $identifier): void
    {
        $senhaLimite = 'Aa1'.str_repeat('b', 69);
        $id = $this->post('/api/empresas/cadastro', [
            ...$this->dados($tipo), 'cnpj_cpf' => $documento, 'password' => $senhaLimite,
        ])->assertCreated()->assertJsonPath('data.tipo', $tipo)->assertJsonPath('data.cnpj_cpf', $normalizado)
            ->assertJsonPath('data.convenio.status', 'PENDENTE_ANALISE')->assertJsonPath('data.convenio.data_vencimento', null)
            ->assertJsonMissingPath('data.cpf_representante')->assertJsonMissingPath('data.user_id')->json('data.id');
        $empresa = EmpresaConcedente::findOrFail($id);
        $this->assertSame('MG', $empresa->estado);
        $this->assertSame('39900000', $empresa->cep);
        $this->assertSame('33999990000', $empresa->telefone);
        $this->assertSame('empresa@cadastro.example', $empresa->user->email);
        $this->assertSame($tipo === 'juridica' ? $normalizado : null, $empresa->user->cnpj);
        $this->assertTrue(Hash::check($senhaLimite, $empresa->user->password));
        $this->assertNotSame($senhaLimite, $empresa->user->password);
        $this->assertCount($tipo === 'juridica' ? 5 : 4, $empresa->documentosCadastro);
        foreach ($empresa->documentosCadastro as $arquivo) {
            $bytes = Storage::disk('local')->get($arquivo->path);
            $this->assertStringStartsWith("documentos_empresa/{$id}/", $arquivo->path);
            $this->assertNotSame('prova.pdf', basename($arquivo->path));
            $this->assertSame(hash('sha256', $bytes), $arquivo->sha256);
            $this->assertSame(strlen($bytes), $arquivo->tamanho);
        }
        $this->postJson('/api/auth/login', ['identifier' => $identifier, 'password' => $senhaLimite])
            ->assertOk()->assertJsonPath('data.role', 'empresa');
    }

    public static function camposImutaveis(): iterable
    {
        yield 'tipo' => ['tipo', 'fisica'];
        yield 'documento' => ['cnpj_cpf', '11144477735'];
        yield 'razão social' => ['razao_social', 'Outra empresa'];
        yield 'e-mail' => ['email', 'novo@example.test'];
        yield 'senha' => ['password', 'SenhaNova123'];
        yield 'usuário' => ['user_id', 123];
        yield 'perfil' => ['role', 'diretor'];
        yield 'status' => ['status_convenio', 'ATIVO'];
    }

    #[DataProvider('camposImutaveis')]
    public function test_edicao_nao_altera_identidade_nem_aplica_edicao_parcial_em_erro(string $campo, string|int $valor): void
    {
        $empresa = $this->empresa(['telefone' => '3333331111']);
        $convenio = $this->convenio($empresa, 'pendente');
        $this->autenticar($empresa->user);
        $this->putJson('/api/empresas/me', ['telefone' => '3333331234', $campo => $valor])
            ->assertUnprocessable()->assertJsonValidationErrors($campo);
        $this->assertSame('3333331111', $empresa->fresh()->telefone);
        $this->assertSame(StatusConvenio::PENDENTE_ANALISE, $convenio->fresh()->status);
        $this->assertDatabaseEmpty('historicos_convenio');
    }

    public function test_colisao_de_email_normalizado_nao_modifica_a_conta_existente(): void
    {
        $user = User::factory()->empresa()->create(['email' => 'empresa@cadastro.example']);
        $this->post('/api/empresas/cadastro', $this->dados())->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('usuarios', 1);
        $this->assertNull($user->fresh()->empresaConcedente);
        $this->assertDatabaseEmpty('convenios');
    }

    public function test_colisao_com_documento_legado_mascarado_nao_vincula_a_empresa(): void
    {
        $empresa = EmpresaConcedente::create([
            'cnpj' => '11.222.333/0001-81', 'razao_social' => 'Empresa sem conta',
            'endereco_completo' => 'Rua de teste, 12', 'representante_legal' => 'Representante Teste',
        ]);
        $this->post('/api/empresas/cadastro', $this->dados())->assertUnprocessable()->assertJsonValidationErrors('cnpj_cpf');
        $this->assertNull($empresa->fresh()->user_id);
        $this->assertDatabaseCount('empresas_concedentes', 1);
        $this->assertDatabaseEmpty('convenios');
    }

    public function test_limite_do_cadastro_publico_por_ip_sem_persistir_tentativas_invalidas(): void
    {
        foreach (range(1, 5) as $_tentativa) {
            $this->postJson('/api/empresas/cadastro')->assertUnprocessable();
        }
        $this->post('/api/empresas/cadastro', $this->dados())->assertTooManyRequests()->assertHeader('Retry-After');
        $this->semCadastro();
    }

    private function dados(string $tipo = 'juridica'): array
    {
        return [
            'tipo' => $tipo, 'razao_social' => 'Concedente Teste', 'nome_fantasia' => 'Concedente',
            'cnpj_cpf' => $tipo === 'juridica' ? '11.222.333/0001-81' : '529.982.247-25',
            'ramo_atividade' => 'Tecnologia', 'email' => 'EMPRESA@CADASTRO.EXAMPLE',
            'password' => 'SenhaDaEmpresa2026', 'telefone' => '(33) 99999-0000', 'endereco' => 'Rua Norte, 10',
            'cidade' => 'Almenara', 'estado' => 'mg', 'cep' => '39900-000', 'declaracao' => '1',
            'numero' => '10', 'bairro' => 'Centro', 'identidade_responsavel' => 'MG123456',
            'remuneracao' => false, 'alimentacao' => false, 'hospedagem' => false, 'transporte' => false,
            'inicio_pretendido' => now()->addDay()->toDateString(), 'fim_pretendido' => now()->addYear()->toDateString(),
            'solicitacao_assinada' => $this->pdf('solicitacao.pdf'),
            'salubridade_assinada' => $this->pdf('salubridade.pdf'),
            'comprovante_endereco' => $this->pdf('endereco.pdf'),
            ...($tipo === 'juridica' ? [
                'representante_legal' => 'Pessoa Teste', 'cpf_representante' => '529.982.247-25', 'cargo_representante' => 'Diretor',
                'contrato_social' => $this->pdf('contrato.pdf'), 'certidao_receita' => $this->pdf('certidao.pdf'),
            ] : [
                'registro_profissional' => $this->pdf('identificacao.pdf'),
                'habilitacao' => 'Informática', 'conselho_fiscalizacao' => 'Conselho Teste', 'numero_registro' => '12345',
                'cursos_ofertados' => ['Técnico em Informática'], 'limite_estagiarios' => 1, 'periodo_oferta' => 'Semestral',
            ]),
        ];
    }

    private function semCadastro(): void
    {
        foreach (['usuarios', 'empresas_concedentes', 'convenios', 'documentos_empresa', 'historicos_convenio'] as $tabela) {
            $this->assertDatabaseEmpty($tabela);
        }
        $this->assertSame([], Storage::disk('local')->allFiles('documentos_empresa'));
    }
}
