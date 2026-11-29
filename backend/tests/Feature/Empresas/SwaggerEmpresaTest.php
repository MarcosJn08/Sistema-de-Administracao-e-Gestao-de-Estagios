<?php

namespace Tests\Feature\Empresas;

use App\Http\Controllers\Api\CandidaturaController;
use App\Http\Controllers\Api\ConvenioAprovacaoController;
use App\Http\Controllers\Api\ConvenioController;
use App\Http\Controllers\Api\EmpresaCadastroController;
use App\Http\Controllers\Api\TriagemCandidatoController;
use App\Http\Controllers\Api\VagaAlunoController;
use App\Http\Controllers\Api\VagaEmpresaController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('empresa')]
class SwaggerEmpresaTest extends TestCase
{
    private const TAG_POR_CONTROLLER = [
        EmpresaCadastroController::class => 'Empresas',
        ConvenioController::class => 'Convênios',
        ConvenioAprovacaoController::class => 'Convênios',
        VagaEmpresaController::class => 'Vagas da empresa',
        VagaAlunoController::class => 'Vitrine de vagas',
        CandidaturaController::class => 'Candidaturas',
        TriagemCandidatoController::class => 'Triagem de candidatos',
    ];

    private string $diretorioDocs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->diretorioDocs = storage_path('framework/testing/swagger-empresa-'.Str::uuid());
        config([
            'l5-swagger.enabled' => true,
            'l5-swagger.defaults.paths.docs' => $this->diretorioDocs,
            'l5-swagger.defaults.generate_always' => false,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->diretorioDocs)) {
            File::deleteDirectory($this->diretorioDocs);
        }

        parent::tearDown();
    }

    public function test_swagger_serves_all_company_routes_with_their_authentication_and_path_parameters(): void
    {
        $this->artisan('l5-swagger:generate')->assertSuccessful();
        $this->get('/api/documentation')->assertOk()->assertSee('SAGE — Documentação da API');
        $spec = $this->getJson('/api/docs')->assertOk()->assertJsonPath('openapi', '3.0.3')->json();
        $this->assertSame('bearer', $spec['components']['securitySchemes']['bearerAuth']['scheme']);
        $this->assertArrayHasKey('post', $spec['paths']['/api/auth/login']);

        $operacoesEsperadas = [];
        foreach (Route::getRoutes() as $rota) {
            $tag = self::TAG_POR_CONTROLLER[$rota->getControllerClass()] ?? null;
            if ($tag === null) {
                continue;
            }

            $path = '/'.$rota->uri();
            foreach (array_diff($rota->methods(), ['HEAD']) as $metodo) {
                $operacao = $spec['paths'][$path][strtolower($metodo)] ?? null;
                $this->assertIsArray($operacao, "Operação não documentada: {$metodo} {$path}");
                $this->assertSame([$tag], $operacao['tags']);
                $this->assertSame(in_array('auth:sanctum', $rota->gatherMiddleware(), true)
                    ? [['bearerAuth' => []]]
                    : [], $operacao['security'], "{$metodo} {$path}");
                $this->assertParametrosDaRota($spec, $path, $operacao['parameters'] ?? []);
                $operacoesEsperadas[] = "{$metodo} {$path}";
            }
        }

        $operacoesDocumentadas = [];
        $ids = [];
        foreach ($spec['paths'] as $path => $metodos) {
            foreach ($metodos as $metodo => $operacao) {
                if (array_intersect(self::TAG_POR_CONTROLLER, $operacao['tags'] ?? []) === []) {
                    continue;
                }

                $operacoesDocumentadas[] = strtoupper($metodo)." {$path}";
                $ids[] = $operacao['operationId'];
            }
        }

        $this->assertCount(34, $operacoesEsperadas);
        $this->assertEqualsCanonicalizing($operacoesEsperadas, $operacoesDocumentadas);
        $this->assertSame($ids, array_unique($ids), 'IDs de operação devem ser únicos.');
    }

    public function test_swagger_describes_official_pdf_downloads_and_public_validation(): void
    {
        $this->artisan('l5-swagger:generate')->assertSuccessful();
        $spec = $this->getJson('/api/docs')->assertOk()->json();
        $paths = $spec['paths'];
        foreach (['gerar-certidao-pdf', 'gerar-tce-pdf'] as $rota) {
            $download = $paths["/api/estagios/{id}/{$rota}"]['get'];
            $this->assertSame([['bearerAuth' => []]], $download['security']);
            $this->assertSame('#/components/responses/DocumentoOficialPdf', $download['responses'][200]['$ref']);
            $this->assertArrayHasKey(422, $download['responses']);
        }
        $pdf = $spec['components']['responses']['DocumentoOficialPdf'];
        $this->assertSame('binary', $pdf['content']['application/pdf']['schema']['format']);
        $this->assertArrayHasKey('X-Documento-SHA256', $pdf['headers']);
        $tce = $paths['/api/estagios/{id}/gerar-tce-pdf']['get'];
        $this->assertSame('query', collect($tce['parameters'])->firstWhere('name', 'comprovante')['in']);
        $validacao = $paths['/api/public/validar-documento/{hash}']['get'];
        $this->assertSame([], $validacao['security']);
        $this->assertSame('#/components/schemas/ValidacaoDocumentoGerado',
            $validacao['responses'][200]['content']['application/json']['schema']['$ref']);
    }

    public function test_swagger_describes_the_uploads_downloads_and_status_contracts(): void
    {
        $this->artisan('l5-swagger:generate')->assertSuccessful();
        $spec = $this->getJson('/api/docs')->assertOk()->json();
        $paths = $spec['paths'];
        $schemas = $spec['components']['schemas'];

        $this->assertSame('#/components/schemas/EmpresaCadastroRequest',
            $paths['/api/empresas/cadastro']['post']['requestBody']['content']['multipart/form-data']['schema']['$ref']);
        $this->assertArrayHasKey(201, $paths['/api/empresas/cadastro']['post']['responses']);
        $this->assertSame('binary', $paths['/api/empresas/cadastro/previa']['post']['responses'][200]['content']['application/pdf']['schema']['format']);
        $this->assertSame('#/components/schemas/EmpresaDocumentosUpload',
            $paths['/api/empresas/me/reenviar']['post']['requestBody']['content']['multipart/form-data']['schema']['$ref']);
        $this->assertStringContainsString('Não existe consulta pública por CNPJ/CPF.',
            $paths['/api/empresas/me']['get']['description']);
        $this->assertStringContainsString('outra empresa recebe 404',
            strtolower($paths['/api/convenios/{convenio}']['get']['description']));
        foreach (['contrato_social', 'certidao_receita', 'registro_profissional', 'comprovante_endereco', 'solicitacao_assinada', 'salubridade_assinada'] as $campo) {
            $this->assertSame('binary', $schemas['EmpresaDocumentosUpload']['properties'][$campo]['format']);
        }

        $this->assertSame('binary', $paths['/api/convenios/{convenio}/renovar']['post']['requestBody']['content']['multipart/form-data']['schema']['properties']['termo_renovacao']['format']);
        $camposCandidatura = $paths['/api/vagas/{vaga}/candidatar']['post']['requestBody']['content']['multipart/form-data']['schema']['properties'];
        $this->assertSame('binary', $camposCandidatura['curriculo']['format']);
        $this->assertSame('binary', $camposCandidatura['anexos']['items']['format']);
        $this->assertSame(5, $camposCandidatura['anexos']['maxItems']);
        $this->assertArrayHasKey(409, $paths['/api/vagas/{vaga}/candidatar']['post']['responses']);
        $tipos = $paths['/api/convenios/{convenio}/documentos/{documento}/download']['get']['responses'][200]['content'];
        $this->assertEqualsCanonicalizing(['application/pdf', 'image/png', 'image/jpeg'], array_keys($tipos));
        foreach ($tipos as $tipo) {
            $this->assertSame('binary', $tipo['schema']['format']);
        }

        $this->assertSame('binary', $paths['/api/empresa/candidatos/{candidatura}/curriculo']['get']['responses'][200]['content']['application/pdf']['schema']['format']);
        $this->assertSame('binary', $paths['/api/aluno/candidaturas/{candidatura}/curriculo']['get']['responses'][200]['content']['application/pdf']['schema']['format']);
        foreach (['/api/empresa/candidatos', '/api/aluno/candidaturas'] as $prefixo) {
            $tiposAnexo = $paths[$prefixo.'/{candidatura}/anexos/{anexo}/download']['get']['responses'][200]['content'];
            $this->assertEqualsCanonicalizing(['application/pdf', 'image/png', 'image/jpeg'], array_keys($tiposAnexo));
        }
        $this->assertSame(['em_analise', 'aprovado', 'reprovado'],
            $paths['/api/empresa/candidaturas/{candidatura}/status']['patch']['requestBody']['content']['application/json']['schema']['properties']['status']['enum']);
        $this->assertSame(['rascunho', 'ativa', 'pausada', 'encerrada'],
            $paths['/api/empresa/vagas/{vaga}/status']['patch']['requestBody']['content']['application/json']['schema']['properties']['status']['enum']);
    }

    private function assertParametrosDaRota(array $spec, string $path, array $parametros): void
    {
        preg_match_all('/\{([^}]+)\}/', $path, $nomes);
        $parametrosDaRota = [];
        foreach ($parametros as $parametro) {
            if (isset($parametro['$ref'])) {
                $chave = Str::afterLast($parametro['$ref'], '/');
                $this->assertArrayHasKey($chave, $spec['components']['parameters']);
                $parametro = $spec['components']['parameters'][$chave];
            }
            if ($parametro['in'] === 'path') {
                $this->assertTrue($parametro['required']);
                $parametrosDaRota[] = $parametro['name'];
            }
        }

        $this->assertEqualsCanonicalizing($nomes[1], $parametrosDaRota, "Parâmetros incorretos: {$path}");
    }
}
