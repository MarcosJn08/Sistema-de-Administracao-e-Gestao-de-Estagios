<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusCandidatura;
use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\TriagemCandidatoDocs;
use App\Http\Requests\UpdateStatusCandidaturaRequest;
use App\Http\Resources\CandidatoResource;
use App\Models\Candidatura;
use App\Models\Vaga;
use App\Services\ArquivosCandidaturaService;
use App\Services\TriagemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TriagemCandidatoController extends Controller
{
    use TriagemCandidatoDocs;

    public function __construct(
        private readonly TriagemService $service,
        private readonly ArquivosCandidaturaService $arquivos,
    ) {}

    public function index(Request $request, Vaga $vaga): JsonResponse
    {
        Gate::authorize('triagem', [Candidatura::class, $vaga]);
        $filtros = $request->validate([
            'status' => ['sometimes', Rule::enum(StatusCandidatura::class)],
            'busca' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);
        $candidaturas = $this->service->consulta($request->user(), $vaga, $filtros)->paginate($filtros['per_page'] ?? 10);
        $metricas = $vaga->candidaturas()->selectRaw('status, COUNT(*) AS quantidade')->groupBy('status')->pluck('quantidade', 'status');

        return $this->successResponse([
            'vaga' => $vaga->only(['id', 'titulo']),
            'items' => CandidatoResource::collection($candidaturas->getCollection()),
            'pagina' => $candidaturas->currentPage(),
            'paginas' => $candidaturas->lastPage(),
            'total' => $candidaturas->total(),
            'metricas' => [
                'total' => (int) $metricas->sum(),
                'em_analise' => (int) $metricas->get(StatusCandidatura::EM_ANALISE->value, 0),
                'aprovado' => (int) $metricas->get(StatusCandidatura::APROVADO->value, 0),
                'reprovado' => (int) $metricas->get(StatusCandidatura::REPROVADO->value, 0),
            ],
        ]);
    }

    public function show(Candidatura $candidatura): JsonResponse
    {
        Gate::authorize('view', $candidatura);

        return $this->successResponse(new CandidatoResource($candidatura->load(TriagemService::RELACOES_DETALHES)));
    }

    public function download(Candidatura $candidatura): StreamedResponse
    {
        Gate::authorize('view', $candidatura);

        return $this->arquivos->baixarCurriculo($candidatura);
    }

    public function downloadAnexo(Candidatura $candidatura, string $anexo): StreamedResponse
    {
        Gate::authorize('view', $candidatura);

        return $this->arquivos->baixarAnexo($candidatura, $anexo);
    }

    public function status(UpdateStatusCandidaturaRequest $request, Candidatura $candidatura): JsonResponse
    {
        $registro = $this->service->atualizar($request->user(), $candidatura, StatusCandidatura::from($request->validated('status')));

        return $this->successResponse(new CandidatoResource($registro), 'Status da candidatura atualizado.');
    }
}
