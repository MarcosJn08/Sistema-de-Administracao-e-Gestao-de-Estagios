<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CandidaturaController;
use App\Http\Controllers\Api\ConvenioAprovacaoController;
use App\Http\Controllers\Api\ConvenioController;
use App\Http\Controllers\Api\EmpresaCadastroController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PerfilAlunoController;
use App\Http\Controllers\Api\TriagemCandidatoController;
use App\Http\Controllers\Api\VagaAlunoController;
use App\Http\Controllers\Api\VagaEmpresaController;
use App\Http\Controllers\CadastroController;
use App\Http\Controllers\ComplementoEstagioController;
use App\Http\Controllers\DocumentoController;
use App\Http\Controllers\EstagioController;
use App\Http\Controllers\FrequenciaController;
use Illuminate\Support\Facades\Route;

Route::get('/status', fn () => response()->json(['success' => true, 'message' => 'API funcionando corretamente.', 'data' => ['version' => '1.0.0'], 'errors' => []]));

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login')->name('login');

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

Route::middleware('throttle:api')->group(function (): void {
    Route::get('/vagas', [VagaAlunoController::class, 'index']);
    Route::get('/vagas/cursos', [VagaAlunoController::class, 'cursos']);
    Route::get('/vagas/{vaga}', [VagaAlunoController::class, 'show'])->whereNumber('vaga');
});

Route::middleware(['auth:sanctum', 'account.active', 'ativo', 'throttle:api'])->group(function (): void {
    Route::middleware('role:aluno')->group(function (): void {
        Route::get('/aluno/perfil', [PerfilAlunoController::class, 'show']);
        Route::patch('/aluno/perfil', [PerfilAlunoController::class, 'update']);
        Route::post('/vagas/{vaga}/candidatar', [CandidaturaController::class, 'store'])->whereNumber('vaga');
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
        Route::put('/', [ConvenioController::class, 'update']);
        Route::post('/homologar', [ConvenioAprovacaoController::class, 'homologar']);
        Route::post('/devolver', [ConvenioAprovacaoController::class, 'devolver']);
        Route::post('/rejeitar', [ConvenioAprovacaoController::class, 'rejeitar']);
        Route::post('/renovar', [ConvenioAprovacaoController::class, 'renovar']);
    });
});

Route::middleware(['auth:sanctum', 'ativo', 'throttle:api'])->group(function () {
    Route::get('/estagios', [EstagioController::class, 'index']);
    Route::post('/estagios', [EstagioController::class, 'store']);
    Route::get('/estagios/{estagio}', [EstagioController::class, 'show']);
    Route::patch('/estagios/{estagio}/status', [EstagioController::class, 'status']);
    Route::get('/estagios/{estagio}/documentos', [DocumentoController::class, 'index']);
    Route::post('/estagios/{estagio}/documentos', [DocumentoController::class, 'store']);
    Route::patch('/estagios/{estagio}/documentos/{documento}/analise', [DocumentoController::class, 'review']);
    Route::get('/estagios/{estagio}/documentos/{documento}/historico', [DocumentoController::class, 'history']);
    Route::get('/estagios/{estagio}/documentos/{documento}/download', [DocumentoController::class, 'download']);
    Route::get('/estagios/{estagio}/frequencias', [FrequenciaController::class, 'index']);
    Route::post('/estagios/{estagio}/frequencias', [FrequenciaController::class, 'store']);
    Route::put('/estagios/{estagio}/frequencias/{frequencia}', [FrequenciaController::class, 'update']);
    Route::post('/estagios/{estagio}/frequencias/{frequencia}/assinatura', [FrequenciaController::class, 'sign']);
    Route::put('/estagios/{estagio}/complementos/{tipo}', [ComplementoEstagioController::class, 'save'])->whereIn('tipo', ['apolice', 'plano', 'salubridade', 'relatorio']);
    Route::post('/estagios/{estagio}/relatorio/aprovacao', [ComplementoEstagioController::class, 'approveReport']);
    Route::put('/estagios/{estagio}/avaliacao', [ComplementoEstagioController::class, 'avaliacao']);
    Route::middleware('perfil:DIRETOR')->group(function () {
        $recursos = ['usuarios', 'cursos', 'turmas', 'alunos', 'empresas', 'professores', 'supervisores'];
        Route::get('/{recurso}', [CadastroController::class, 'index'])->whereIn('recurso', $recursos);
        Route::post('/{recurso}', [CadastroController::class, 'store'])->whereIn('recurso', $recursos);
        Route::get('/{recurso}/{id}', [CadastroController::class, 'show'])->whereIn('recurso', $recursos)->whereNumber('id');
        Route::patch('/{recurso}/{id}', [CadastroController::class, 'update'])->whereIn('recurso', $recursos)->whereNumber('id');
    });
});
