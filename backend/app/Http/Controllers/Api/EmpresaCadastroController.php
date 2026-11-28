<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\EmpresaCadastroDocs;
use App\Http\Requests\AtualizarEmpresaRequest;
use App\Http\Requests\CadastroEmpresaRequest;
use App\Http\Resources\EmpresaResource;
use App\Services\EmpresaService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmpresaCadastroController extends Controller
{
    use EmpresaCadastroDocs;

    public function __construct(private readonly EmpresaService $service) {}

    public function store(CadastroEmpresaRequest $request): JsonResponse
    {
        try {
            $empresa = $this->service->cadastrar($request->validated());
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse('Não foi possível cadastrar com os dados informados. Se já possui cadastro, faça login.', 409);
        }

        return $this->successResponse(new EmpresaResource($empresa), 'Cadastro recebido para análise.', 201);
    }

    public function show(Request $request): JsonResponse
    {
        $empresa = $request->user()->empresaConcedente()->with(['convenio', 'user'])->firstOrFail();

        return $this->successResponse(new EmpresaResource($empresa));
    }

    public function update(AtualizarEmpresaRequest $request): JsonResponse
    {
        $empresa = $this->service->atualizar($request->user(), $request->validated());

        return $this->successResponse(new EmpresaResource($empresa), 'Dados cadastrais atualizados.');
    }

    public function reenviar(Request $request): JsonResponse
    {
        $empresa = $request->user()->empresaConcedente()->firstOrFail();
        $dados = $request->validate([
            'declaracao' => ['accepted'],
            ...CadastroEmpresaRequest::regrasDocumentos($empresa->tipo === 'fisica', false),
        ]);
        $empresa = $this->service->reenviar($request->user(), $dados);

        return $this->successResponse(new EmpresaResource($empresa), 'Proposta reenviada para análise.');
    }
}
