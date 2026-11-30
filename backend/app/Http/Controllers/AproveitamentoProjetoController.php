<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalisarAproveitamentoProjetoRequest;
use App\Http\Requests\AproveitamentoProjetoRequest;
use App\Models\Aluno;
use App\Models\AproveitamentoProjeto;
use App\Models\Estagio;
use App\Services\AproveitamentoProjetoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AproveitamentoProjetoController extends Controller
{
    public function __construct(private readonly AproveitamentoProjetoService $service) {}

    public function store(AproveitamentoProjetoRequest $request, Estagio $estagio): JsonResponse
    {
        return $this->successResponse(
            $this->service->solicitar($estagio, $request->validated()),
            'Solicitação de aproveitamento registrada.',
            201,
        );
    }

    public function index(Aluno $aluno): JsonResponse
    {
        Gate::authorize('view', [AproveitamentoProjeto::class, $aluno]);

        return $this->successResponse($this->service->listar($aluno));
    }

    public function analisar(AnalisarAproveitamentoProjetoRequest $request, AproveitamentoProjeto $aproveitamento): JsonResponse
    {
        return $this->successResponse(
            $this->service->analisar($aproveitamento, $request->user(), $request->validated()),
            'Análise do aproveitamento registrada.',
        );
    }

    public function download(AproveitamentoProjeto $aproveitamento, string $anexo): StreamedResponse
    {
        Gate::authorize('view', [AproveitamentoProjeto::class, $aproveitamento->estagio->aluno]);
        $caminho = match ($anexo) {
            'certificado' => $aproveitamento->certificado_path,
            'declaracao-horas' => $aproveitamento->declaracao_horas_path,
        };

        $disco = Storage::disk('local');
        abort_unless($disco->exists($caminho), 404);

        return $disco->download($caminho, "{$anexo}-projeto-{$aproveitamento->id}.pdf", ['Content-Type' => 'application/pdf']);
    }
}
