<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusCandidatura;
use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\CandidaturaDocs;
use App\Http\Requests\CandidaturaRequest;
use App\Http\Resources\CandidaturaResource;
use App\Models\Candidatura;
use App\Models\Vaga;
use App\Services\ArquivosCandidaturaService;
use App\Services\CandidaturaService;
use App\Services\PerfilAlunoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CandidaturaController extends Controller
{
    use CandidaturaDocs;

    public function __construct(
        private readonly CandidaturaService $service,
        private readonly ArquivosCandidaturaService $arquivos,
        private readonly PerfilAlunoService $perfilAluno,
    ) {}

    public function store(CandidaturaRequest $request, Vaga $vaga): JsonResponse
    {
        $candidatura = $this->service->candidatar($request->user(), $vaga, $request->validated());

        return $this->successResponse(new CandidaturaResource($candidatura), 'Candidatura enviada.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'vaga_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::enum(StatusCandidatura::class)],
            'priorizar_aprovacao' => ['sometimes', 'boolean'],
            'excluir_aprovadas' => ['sometimes', 'boolean'],
            'busca' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);
        $aluno = $request->user()->aluno()->with('turma.curso')->first();
        $consulta = $this->service->consulta($request->user(), $filtros);
        if ($aluno && $request->boolean('priorizar_aprovacao')) {
            $aprovadas = Candidatura::comAprovacaoVigente($aluno->id)->pluck('id');
            if ($aprovadas->isNotEmpty()) {
                $consulta->whereKey($aprovadas->all());
            }
        }
        $candidaturas = $consulta->paginate($filtros['per_page'] ?? 8);

        return $this->successResponse([
            'items' => CandidaturaResource::collection($candidaturas->getCollection()),
            'pagina' => $candidaturas->currentPage(),
            'paginas' => $candidaturas->lastPage(),
            'total' => $candidaturas->total(),
            'curso' => $aluno?->turma?->curso?->only(['id', 'nome']),
            'impedimento_matricula' => $aluno ? $this->perfilAluno->impedimentoCandidatura($aluno) : null,
        ]);
    }

    public function retirar(Candidatura $candidatura): JsonResponse
    {
        Gate::authorize('viewOwn', $candidatura);
        $alterados = Candidatura::whereKey($candidatura->id)->where('status', StatusCandidatura::EM_ANALISE)
            ->update(['status' => StatusCandidatura::RETIRADA]);
        abort_unless($alterados || $candidatura->refresh()->status === StatusCandidatura::RETIRADA, 409, 'Somente candidaturas em análise podem ser retiradas.');

        return $this->successResponse(null, 'Candidatura retirada.');
    }

    public function download(Candidatura $candidatura): StreamedResponse
    {
        Gate::authorize('viewOwn', $candidatura);

        return $this->arquivos->baixarCurriculo($candidatura);
    }

    public function downloadAnexo(Candidatura $candidatura, string $anexo): StreamedResponse
    {
        Gate::authorize('viewOwn', $candidatura);

        return $this->arquivos->baixarAnexo($candidatura, $anexo);
    }
}
