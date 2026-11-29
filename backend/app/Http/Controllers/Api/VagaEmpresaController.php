<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\VagaEmpresaDocs;
use App\Http\Requests\StoreVagaRequest;
use App\Http\Requests\UpdateVagaRequest;
use App\Http\Resources\VagaResource;
use App\Models\Curso;
use App\Models\Vaga;
use App\Services\VagaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class VagaEmpresaController extends Controller
{
    use VagaEmpresaDocs;

    public function __construct(private readonly VagaService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'status' => ['sometimes', Rule::enum(StatusVaga::class)],
            'busca' => ['sometimes', 'nullable', 'string', 'max:100'],
            'area' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);
        $base = $this->service->consulta($request->user());
        $metricas = $this->service->metricas($base);
        $areas = (clone $base)->distinct()->orderBy('area')->pluck('area');
        $empresa = $request->user()->empresaConcedente;
        $paginador = $this->service->filtrar($base, $filtros)->with(['curso', 'empresa.convenio', 'supervisor'])->comMetricas()->latest('id')
            ->paginate($filtros['per_page'] ?? 10);

        return $this->successResponse([
            'items' => VagaResource::collection($paginador->getCollection()),
            'pagina' => $paginador->currentPage(),
            'paginas' => $paginador->lastPage(),
            'total' => $paginador->total(),
            'de' => $paginador->firstItem() ?? 0,
            'ate' => $paginador->lastItem() ?? 0,
            'metricas' => $metricas,
            'areas' => $areas,
            'cadastro_vinculado' => $empresa !== null,
            'pode_publicar' => $empresa?->convenio?->estaVigente() ?? false,
        ]);
    }

    public function cursos(): JsonResponse
    {
        return $this->successResponse(Curso::query()->where('status', StatusCurso::ATIVO)->orderBy('nome')->get(['id', 'nome']));
    }

    public function supervisores(Request $request): JsonResponse
    {
        $empresa = $request->user()->empresaConcedente()->firstOrFail();

        return $this->successResponse($empresa->supervisores()->orderBy('nome')->get(['id', 'nome', 'cargo', 'formacao', 'telefone', 'email']));
    }

    public function store(StoreVagaRequest $request): JsonResponse
    {
        $vaga = $this->service->cadastrar($request->user(), $request->validated());

        return $this->successResponse($this->resource($vaga), 'Vaga cadastrada como rascunho.', 201);
    }

    public function show(Vaga $vaga): JsonResponse
    {
        Gate::authorize('view', $vaga);

        return $this->successResponse($this->resource($vaga));
    }

    public function update(UpdateVagaRequest $request, Vaga $vaga): JsonResponse
    {
        $registro = $this->service->atualizar($vaga, $request->user(), $request->validated());

        return $this->successResponse($this->resource($registro), 'Vaga atualizada.');
    }

    public function status(Request $request, Vaga $vaga): JsonResponse
    {
        Gate::authorize('update', $vaga);
        $dados = $request->validate(['status' => ['required', Rule::enum(StatusVaga::class)]]);
        $registro = $this->service->mudarStatus($vaga, $request->user(), StatusVaga::from($dados['status']));

        return $this->successResponse($this->resource($registro), 'Status da vaga atualizado.');
    }

    private function resource(Vaga $vaga): VagaResource
    {
        return new VagaResource(Vaga::query()->with(['curso', 'empresa.convenio', 'supervisor'])->comMetricas()->findOrFail($vaga->id));
    }
}
