<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CandidaturaController;
use App\Http\Controllers\Api\ConvenioAprovacaoController;
use App\Http\Controllers\Api\ConvenioController;
use App\Http\Controllers\Api\CursoController;
use App\Http\Controllers\Api\DocumentoGeradoController;
use App\Http\Controllers\Api\DashboardMetricsController;
use App\Http\Controllers\Api\EmpresaCadastroController;
use App\Http\Controllers\Api\CicloDocumentoController;
use App\Http\Controllers\Api\FichaMatriculaController;
use App\Http\Controllers\Api\FrequenciaCampoController;
use App\Http\Controllers\Api\FrequenciaMensalController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PerfilAlunoController;
use App\Http\Controllers\Api\SolicitacaoOrientacaoController;
use App\Http\Controllers\Api\TriagemCandidatoController;
use App\Http\Controllers\Api\VagaAlunoController;
use App\Http\Controllers\Api\VagaEmpresaController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\AproveitamentoProjetoController;
use App\Http\Controllers\CadastroController;
use App\Http\Controllers\ComplementoEstagioController;
use App\Http\Controllers\ContratoEstagioController;
use App\Http\Controllers\DocumentoController;
use App\Http\Controllers\EncerramentoEstagioController;
use App\Http\Controllers\EstagioController;
use App\Http\Controllers\FrequenciaController;
use App\Http\Controllers\OrientadorEstagioController;
use App\Http\Middleware\ExigeConvenioEmpresaVigente;
use Illuminate\Support\Facades\Route;

Route::get('/status', fn () => response()->json(['success' => true, 'message' => 'API funcionando corretamente.', 'data' => ['version' => '1.0.0'], 'errors' => []]));

Route::get('/cursos', [CursoController::class, 'index']);
Route::get('/cursos/{curso}', [CursoController::class, 'show']);

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login')->name('login');

    Route::prefix('google')->name('google.')->group(function (): void {
        Route::get('/redirect', [GoogleAuthController::class, 'redirect'])->name('redirect');
        Route::match(['get', 'post'], '/callback', [GoogleAuthController::class, 'callback'])->name('callback');
    });

    Route::middleware('throttle:10,1')->name('password.')->group(function (): void {
        Route::post('/esqueci-senha', [PasswordResetController::class, 'esqueciSenha'])->name('forgot');
        Route::post('/redefinir-senha', [PasswordResetController::class, 'redefinirSenha'])->name('reset');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])
            ->middleware('account.active')->name('me');
    });
});

Route::post('/empresas/cadastro', [EmpresaCadastroController::class, 'store'])->middleware('throttle:empresa-cadastro');
Route::post('/empresas/cadastro/previa', [EmpresaCadastroController::class, 'previaConvenio'])->middleware('throttle:10,1');
Route::post('/empresas/cadastro/previa-salubridade', [EmpresaCadastroController::class, 'previaSalubridade'])->middleware('throttle:10,1');

Route::get('/public/validar-documento/{hash}', [DocumentoGeradoController::class, 'validar'])
    ->where('hash', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('documentos-gerados.validar');

Route::middleware(['auth:sanctum', 'account.active', 'ativo', 'throttle:api', ExigeConvenioEmpresaVigente::class.':estagios'])
    ->prefix('estagios/{estagio}')->where(['estagio' => '[0-9]+'])->group(function (): void {
        Route::get('/gerar-certidao-pdf', [DocumentoGeradoController::class, 'certidao']);
        Route::get('/gerar-tce-pdf', [DocumentoGeradoController::class, 'tce']);
    });

Route::middleware('throttle:api')->group(function (): void {
    Route::get('/public/estatisticas', [LandingPageController::class, 'estatisticas']);
    Route::get('/public/vagas-recentes', [LandingPageController::class, 'vagasRecentes']);
    Route::get('/vagas', [VagaAlunoController::class, 'index']);
    Route::get('/vagas/cursos', [VagaAlunoController::class, 'cursos']);
    Route::get('/vagas/{vaga}', [VagaAlunoController::class, 'show'])->whereNumber('vaga');
    Route::get('/documentos/{documento}/verificar-hash', [\App\Http\Controllers\AssinaturaController::class, 'verificarHash'])->whereNumber('documento');
    Route::get('/documentos/{documento}/docusign/callback', [\App\Http\Controllers\AssinaturaController::class, 'callback'])->whereNumber('documento');
    Route::post('/docusign/webhook', [\App\Http\Controllers\AssinaturaController::class, 'webhook']);
});

Route::middleware(['auth:sanctum', 'account.active', 'ativo', 'throttle:api'])->group(function (): void {
    Route::middleware('role:aluno')->group(function (): void {
        Route::get('/aluno/perfil', [PerfilAlunoController::class, 'show']);
        Route::patch('/aluno/perfil', [PerfilAlunoController::class, 'update']);
        Route::post('/vagas/{vaga}/candidatar', [CandidaturaController::class, 'store'])->whereNumber('vaga');
        Route::delete('/aluno/candidaturas/{candidatura}', [CandidaturaController::class, 'retirar'])->whereNumber('candidatura');
        Route::get('/aluno/candidaturas', [CandidaturaController::class, 'index']);
        Route::get('/aluno/candidaturas/{candidatura}/curriculo', [CandidaturaController::class, 'download'])
            ->whereNumber('candidatura')->name('aluno.candidaturas.curriculo');
        Route::get('/aluno/candidaturas/{candidatura}/anexos/{anexo}/download', [CandidaturaController::class, 'downloadAnexo'])
            ->whereNumber(['candidatura', 'anexo'])->name('aluno.candidaturas.anexos.download');
    });

    Route::middleware('role:empresa')->group(function (): void {
        Route::get('/empresas/me', [EmpresaCadastroController::class, 'show']);
        Route::put('/empresas/me', [EmpresaCadastroController::class, 'update']);
        Route::post('/empresas/me/reenviar', [EmpresaCadastroController::class, 'reenviar']);
    });

    Route::middleware(['role:empresa', ExigeConvenioEmpresaVigente::class])->group(function (): void {
        Route::get('/empresa/candidatos/{candidatura}', [TriagemCandidatoController::class, 'show'])->whereNumber('candidatura');
        Route::get('/empresa/candidatos/{candidatura}/curriculo', [TriagemCandidatoController::class, 'download'])
            ->whereNumber('candidatura')->name('empresa.candidatos.curriculo');
        Route::get('/empresa/candidatos/{candidatura}/anexos/{anexo}/download', [TriagemCandidatoController::class, 'downloadAnexo'])
            ->whereNumber(['candidatura', 'anexo'])->name('empresa.candidatos.anexos.download');
        Route::patch('/empresa/candidaturas/{candidatura}/status', [TriagemCandidatoController::class, 'status'])->whereNumber('candidatura');

        Route::prefix('empresa/vagas')->group(function (): void {
            Route::get('/', [VagaEmpresaController::class, 'index']);
            Route::post('/', [VagaEmpresaController::class, 'store']);
            Route::get('/cursos', [VagaEmpresaController::class, 'cursos']);
            Route::get('/supervisores', [VagaEmpresaController::class, 'supervisores']);
            Route::get('/{vaga}', [VagaEmpresaController::class, 'show'])->whereNumber('vaga');
            Route::put('/{vaga}', [VagaEmpresaController::class, 'update'])->whereNumber('vaga');
            Route::patch('/{vaga}/status', [VagaEmpresaController::class, 'status'])->whereNumber('vaga');
            Route::get('/{vaga}/candidatos', [TriagemCandidatoController::class, 'index'])->whereNumber('vaga');
        });
    });

    Route::get('/convenios', [ConvenioController::class, 'index']);
    Route::prefix('convenios/{convenio}')->where(['convenio' => '[0-9]+'])->group(function (): void {
        Route::get('/', [ConvenioController::class, 'show']);
        Route::get('/documentos/{documento}/download', [ConvenioController::class, 'download'])->whereNumber('documento');
        Route::post('/documentos', [ConvenioController::class, 'anexarDocumento']);
        Route::put('/', [ConvenioController::class, 'update']);
        Route::post('/homologar', [ConvenioAprovacaoController::class, 'homologar']);
        Route::post('/devolver', [ConvenioAprovacaoController::class, 'devolver']);
        Route::post('/rejeitar', [ConvenioAprovacaoController::class, 'rejeitar']);
        Route::post('/renovar', [ConvenioAprovacaoController::class, 'renovar']);
    });
});

Route::middleware(['auth:sanctum', 'ativo', 'throttle:api', ExigeConvenioEmpresaVigente::class.':estagios'])->group(function () {
    Route::prefix('aluno/ficha-matricula')->middleware('account.active')->group(function (): void {
        Route::get('/', [FichaMatriculaController::class, 'show']);
        Route::patch('/', [FichaMatriculaController::class, 'update']);
        Route::post('/', [FichaMatriculaController::class, 'upload']);
        Route::post('/previa', [FichaMatriculaController::class, 'pdf']);
        Route::get('/pdf', [FichaMatriculaController::class, 'pdf']);
        Route::post('/enviar', [FichaMatriculaController::class, 'submit']);
        Route::get('/arquivo', [FichaMatriculaController::class, 'download']);
    });
    Route::get('/diretor/fichas-matricula', [FichaMatriculaController::class, 'pending']);
    Route::patch('/diretor/fichas-matricula/{documento}', [FichaMatriculaController::class, 'review'])->name('diretor.ficha-matricula.analise');
    Route::post('/diretor/fichas-matricula/{documento}/arquivo', [FichaMatriculaController::class, 'directorUpload']);
    Route::get('/diretor/fichas-matricula/{documento}/arquivo', [FichaMatriculaController::class, 'directorDownload']);
    Route::post('/cursos', [CursoController::class, 'store']);
    Route::put('/cursos/{curso}', [CursoController::class, 'update']);
    Route::delete('/cursos/{curso}', [CursoController::class, 'destroy']);

    Route::apiResource('usuarios', UsuarioController::class)->except(['index', 'store']);
    Route::get('/usuarios', [UsuarioController::class, 'index']);
    Route::post('/usuarios', [UsuarioController::class, 'store']);

    Route::middleware('account.active')->group(function (): void {
        Route::get('/aluno/orientadores-disponiveis', [SolicitacaoOrientacaoController::class, 'orientadores']);
        Route::get('/estagios/{estagio}/solicitacao-orientador', [SolicitacaoOrientacaoController::class, 'atual'])->whereNumber('estagio');
        Route::post('/estagios/{estagio}/solicitacao-orientador', [SolicitacaoOrientacaoController::class, 'solicitar'])->whereNumber('estagio');
        Route::post('/estagios/{estagio}/aproveitamento-projetos', [AproveitamentoProjetoController::class, 'store'])->whereNumber('estagio');
        Route::get('/alunos/{aluno}/aproveitamento-projetos', [AproveitamentoProjetoController::class, 'index'])->whereNumber('aluno');
        Route::post('/aproveitamento-projetos/{aproveitamento}/analisar', [AproveitamentoProjetoController::class, 'analisar'])->whereNumber('aproveitamento');
        Route::get('/aproveitamento-projetos/{aproveitamento}/anexos/{anexo}', [AproveitamentoProjetoController::class, 'download'])
            ->whereNumber('aproveitamento')->whereIn('anexo', ['certificado', 'declaracao-horas']);
        Route::get('/orientador/solicitacoes', [SolicitacaoOrientacaoController::class, 'pendentes']);
        Route::patch('/orientador/solicitacoes/{solicitacao}', [SolicitacaoOrientacaoController::class, 'responder'])->whereNumber('solicitacao');
        Route::get('/orientadores', [OrientadorEstagioController::class, 'index'])->middleware('perfil:DIRETOR');
        Route::patch('/estagios/{estagio}/orientador', [OrientadorEstagioController::class, 'vincular'])->whereNumber('estagio');
        Route::delete('/estagios/{estagio}/orientador', [OrientadorEstagioController::class, 'desvincular'])->whereNumber('estagio');
        Route::get('/orientador/meus-discentes', [OrientadorEstagioController::class, 'meusDiscentes'])->middleware('perfil:PROFESSOR');
    });

    Route::prefix('dashboard')->group(function (): void {
        Route::get('/diretor', [DashboardMetricsController::class, 'diretor'])->middleware('perfil:DIRETOR');
        Route::get('/empresa', [DashboardMetricsController::class, 'empresa'])->middleware('perfil:EMPRESA');
        Route::get('/professor', [DashboardMetricsController::class, 'professor'])->middleware('perfil:PROFESSOR');
        Route::get('/aluno', [DashboardMetricsController::class, 'aluno'])->middleware('perfil:ALUNO');
    });

    Route::apiResource('estagios', ContratoEstagioController::class)->only(['index', 'store', 'show', 'update']);
    Route::patch('/estagios/{estagio}/status', [EstagioController::class, 'status']);
    Route::post('/estagios/{estagio}/cancelar-desvio-funcao', [EncerramentoEstagioController::class, 'cancelarDesvioFuncao'])->whereNumber('estagio');
    Route::post('/estagios/{estagio}/encerrar', [EncerramentoEstagioController::class, 'encerrar'])->whereNumber('estagio');
    Route::get('/diretor/documentos-estagio', [DocumentoController::class, 'recebidos']);
    Route::middleware('account.active')->group(function (): void {
        Route::post('/documentos', [CicloDocumentoController::class, 'store']);
        Route::patch('/documentos/{documento}/analise', [CicloDocumentoController::class, 'review'])->whereNumber('documento')->name('documentos.analise');
        Route::get('/documentos/{documento}/reenvio', [CicloDocumentoController::class, 'correcao'])->whereNumber('documento');
        Route::post('/documentos/{documento}/reenvio', [CicloDocumentoController::class, 'reenvio'])->whereNumber('documento');
    });
    Route::get('/estagios/{estagio}/catalogo-documentos', [DocumentoController::class, 'catalogo']);
    Route::post('/estagios/{estagio}/controle-frequencia/enviar-empresa', [DocumentoController::class, 'iniciarControle']);
    Route::match(['get', 'patch'], '/estagios/{estagio}/modelos-documentos/{tipo}', [DocumentoController::class, 'modelo']);
    Route::post('/estagios/{estagio}/documentos/arquivo', [DocumentoController::class, 'anexar']);
    Route::post('/estagios/{estagio}/documentos/{documento}/encaminhar', [DocumentoController::class, 'encaminhar']);
    Route::get('/estagios/{estagio}/documentos', [DocumentoController::class, 'index']);
    Route::post('/estagios/{estagio}/documentos', [DocumentoController::class, 'store']);
    Route::post('/estagios/{estagio}/documentos/{documento}/arquivo-direcao', [DocumentoController::class, 'atualizarArquivoDirecao']);
    Route::post('/estagios/{estagio}/documentos/{documento}/arquivo-orientador', [DocumentoController::class, 'atualizarArquivoOrientador']);
    Route::patch('/estagios/{estagio}/documentos/{documento}/analise', [DocumentoController::class, 'review']);
    Route::get('/estagios/{estagio}/documentos/{documento}/historico', [DocumentoController::class, 'history']);
    Route::get('/estagios/{estagio}/documentos/{documento}/download', [DocumentoController::class, 'download']);

    Route::post('/documentos/{documento}/assinar', [\App\Http\Controllers\AssinaturaController::class, 'assinar'])->whereNumber('documento');
    Route::get('/documentos/{documento}/assinaturas', [\App\Http\Controllers\AssinaturaController::class, 'assinaturas'])->whereNumber('documento');
    Route::post('/documentos/{documento}/docusign/enviar', [\App\Http\Controllers\AssinaturaController::class, 'enviarDocuSign'])->whereNumber('documento');
    Route::post('/documentos/{documento}/docusign/sessao', [\App\Http\Controllers\AssinaturaController::class, 'obterSessaoDocuSign'])->whereNumber('documento');
    Route::get('/estagios/{estagio}/frequencias', [FrequenciaController::class, 'index']);
    Route::get('/estagios/{estagio}/controle-frequencia', [FrequenciaController::class, 'controle']);
    Route::post('/estagios/{estagio}/frequencias', [FrequenciaController::class, 'store']);
    Route::put('/estagios/{estagio}/frequencias/{frequencia}', [FrequenciaController::class, 'update']);
    Route::post('/estagios/{estagio}/frequencias/{frequencia}/assinatura', [FrequenciaController::class, 'sign']);

    Route::prefix('supervisao-campo')->name('supervisao-campo.')->group(function () {
        Route::get('/turmas', [FrequenciaCampoController::class, 'turmas'])->name('turmas');
        Route::post('/frequencia-diaria', [FrequenciaCampoController::class, 'lancarLote'])->name('frequencia-diaria');
        Route::get('/historico-aluno/{alunoId}', [FrequenciaCampoController::class, 'historicoAluno'])->name('historico-aluno');
    });

    Route::get('/estagios/{estagio}/frequencias-mensais', [FrequenciaMensalController::class, 'index'])->name('estagios.frequencias-mensais.index');
    Route::post('/estagios/{estagio}/frequencias-mensais', [FrequenciaMensalController::class, 'store'])->name('estagios.frequencias-mensais.store');
    Route::post('/frequencias-mensais/{frequenciaMensal}/aprovar', [FrequenciaMensalController::class, 'aprovar'])->name('frequencias-mensais.aprovar');
    Route::put('/estagios/{estagio}/complementos/{tipo}', [ComplementoEstagioController::class, 'save'])->whereIn('tipo', ['apolice', 'plano', 'salubridade', 'relatorio']);
    Route::post('/estagios/{estagio}/relatorio/aprovacao', [ComplementoEstagioController::class, 'approveReport']);
    Route::put('/estagios/{estagio}/avaliacao', [ComplementoEstagioController::class, 'avaliacao']);
    Route::middleware('perfil:DIRETOR')->group(function () {
        $recursos = ['turmas', 'alunos', 'empresas', 'professores', 'supervisores'];
        Route::get('/{recurso}', [CadastroController::class, 'index'])->whereIn('recurso', $recursos);
        Route::post('/{recurso}', [CadastroController::class, 'store'])->whereIn('recurso', $recursos);
        Route::get('/{recurso}/{id}', [CadastroController::class, 'show'])->whereIn('recurso', $recursos)->whereNumber('id');
        Route::patch('/{recurso}/{id}', [CadastroController::class, 'update'])->whereIn('recurso', $recursos)->whereNumber('id');
    });
});
