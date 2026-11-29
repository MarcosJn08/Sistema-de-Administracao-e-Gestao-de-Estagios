<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\ConvenioAprovacaoDocs;
use App\Http\Requests\DevolucaoConvenioRequest;
use App\Http\Resources\ConvenioResource;
use App\Models\Convenio;
use App\Services\ConvenioAprovacaoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConvenioAprovacaoController extends Controller
{
    use ConvenioAprovacaoDocs;

    public function __construct(private readonly ConvenioAprovacaoService $service) {}

    public function homologar(Request $request, Convenio $convenio): JsonResponse
    {
        Gate::authorize('update', $convenio);

        return $this->successResponse(new ConvenioResource($this->service->homologar($convenio, $request->user())), 'Convênio homologado.');
    }

    public function devolver(DevolucaoConvenioRequest $request, Convenio $convenio): JsonResponse
    {
        $registro = $this->service->devolver($convenio, $request->user(), $request->validated('itens_pendencia') ?? [], $request->validated('parecer'));

        return $this->successResponse(new ConvenioResource($registro), 'Convênio devolvido para ajustes.');
    }

    public function rejeitar(Request $request, Convenio $convenio): JsonResponse
    {
        Gate::authorize('update', $convenio);
        $dados = $request->validate(['parecer' => ['required', 'string', 'max:2000']]);

        return $this->successResponse(new ConvenioResource($this->service->rejeitar($convenio, $request->user(), $dados['parecer'])), 'Convênio rejeitado.');
    }

    public function renovar(Request $request, Convenio $convenio): JsonResponse
    {
        Gate::authorize('update', $convenio);
        $dados = $request->validate(['termo_renovacao' => ['required', 'file', 'max:5120', 'mimetypes:application/pdf', 'extensions:pdf']]);

        return $this->successResponse(new ConvenioResource($this->service->renovar($convenio, $request->user(), $dados['termo_renovacao'])), 'Convênio renovado.');
    }
}
