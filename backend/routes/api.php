<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CursoController;
use App\Http\Controllers\Api\CandidaturaVagaController;
use App\Http\Controllers\Api\FrequenciaCampoController;
use App\Http\Controllers\Api\FrequenciaMensalController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PerfilAlunoController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\CadastroController;
use App\Http\Controllers\ComplementoEstagioController;
use App\Http\Controllers\ContratoEstagioController;
use App\Http\Controllers\DocumentoController;
use App\Http\Controllers\EncerramentoEstagioController;
use App\Http\Controllers\EstagioController;
use App\Http\Controllers\FrequenciaController;
use App\Http\Controllers\OrientadorEstagioController;
use Illuminate\Support\Facades\Route;

Route::get('/status', fn () => response()->json(['success' => true, 'message' => 'API funcionando corretamente.', 'data' => ['version' => '1.0.0'], 'errors' => []]));

Route::get('/public/estatisticas', [LandingPageController::class, 'estatisticas']);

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

Route::middleware(['auth:sanctum', 'ativo', 'throttle:api'])->group(function () {
    Route::post('/aluno/candidaturas', [CandidaturaVagaController::class, 'store']);
    Route::get('/aluno/perfil', [PerfilAlunoController::class, 'show']);
    Route::patch('/aluno/perfil', [PerfilAlunoController::class, 'update']);
    Route::post('/aluno/ficha-matricula/previa', [PerfilAlunoController::class, 'pdf']);
    Route::get('/aluno/ficha-matricula/pdf', [PerfilAlunoController::class, 'pdf']);
    Route::post('/aluno/ficha-matricula', [PerfilAlunoController::class, 'upload']);
    Route::post('/aluno/ficha-matricula/enviar', [PerfilAlunoController::class, 'submit']);
    Route::get('/aluno/ficha-matricula/arquivo', [PerfilAlunoController::class, 'download']);
    Route::get('/diretor/fichas-matricula', [PerfilAlunoController::class, 'pending']);
    Route::patch('/diretor/fichas-matricula/{documento}', [PerfilAlunoController::class, 'review']);
    Route::post('/diretor/fichas-matricula/{documento}/arquivo', [PerfilAlunoController::class, 'directorUpload']);
    Route::get('/diretor/fichas-matricula/{documento}/arquivo', [PerfilAlunoController::class, 'directorDownload']);
    Route::post('/cursos', [CursoController::class, 'store']);
    Route::put('/cursos/{curso}', [CursoController::class, 'update']);
    Route::delete('/cursos/{curso}', [CursoController::class, 'destroy']);

    Route::apiResource('usuarios', UsuarioController::class)->except(['index', 'store']);
    Route::get('/usuarios', [UsuarioController::class, 'index']);
    Route::post('/usuarios', [UsuarioController::class, 'store']);

    Route::middleware('account.active')->group(function (): void {
        Route::get('/orientadores', [OrientadorEstagioController::class, 'index'])->middleware('perfil:DIRETOR');
        Route::patch('/estagios/{estagio}/orientador', [OrientadorEstagioController::class, 'vincular'])->whereNumber('estagio');
        Route::delete('/estagios/{estagio}/orientador', [OrientadorEstagioController::class, 'desvincular'])->whereNumber('estagio');
        Route::get('/orientador/meus-discentes', [OrientadorEstagioController::class, 'meusDiscentes'])->middleware('perfil:PROFESSOR');
    });

    Route::apiResource('estagios', ContratoEstagioController::class)->only(['index', 'store', 'show', 'update']);
    Route::patch('/estagios/{estagio}/status', [EstagioController::class, 'status']);
    Route::post('/estagios/{estagio}/cancelar-desvio-funcao', [EncerramentoEstagioController::class, 'cancelarDesvioFuncao'])->whereNumber('estagio');
    Route::post('/estagios/{estagio}/encerrar', [EncerramentoEstagioController::class, 'encerrar'])->whereNumber('estagio');
    Route::get('/diretor/documentos-estagio', [DocumentoController::class, 'recebidos']);
    Route::get('/estagios/{estagio}/catalogo-documentos', [DocumentoController::class, 'catalogo']);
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
    Route::get('/estagios/{estagio}/frequencias', [FrequenciaController::class, 'index']);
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
