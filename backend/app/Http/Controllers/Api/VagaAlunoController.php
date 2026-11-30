<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\VagaPublicaDocs;
use App\Http\Resources\VagaPublicaResource;
use App\Models\Curso;
use App\Models\Vaga;
use App\Services\VagaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VagaAlunoController extends Controller
{
    use VagaPublicaDocs;

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'curso_id' => ['sometimes', 'integer', 'min:1'],
            'modalidade' => ['sometimes', Rule::in(Vaga::MODALIDADES)],
            'busca' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);
        $vagas = $this->consulta()
            ->when(isset($filtros['curso_id']), fn (Builder $q) => $q->where('curso_id', $filtros['curso_id']))
            ->when(isset($filtros['modalidade']), fn (Builder $q) => $q->where('modalidade', $filtros['modalidade']))
            ->when(isset($filtros['busca']), fn (Builder $q) => VagaService::buscar($q, $filtros['busca']))
            ->latest('data_publicacao')->latest('id')->paginate($filtros['per_page'] ?? 12);

        return $this->successResponse([
            'items' => VagaPublicaResource::collection($vagas->getCollection()),
            'pagina' => $vagas->currentPage(),
            'paginas' => $vagas->lastPage(),
            'total' => $vagas->total(),
        ]);
    }

    public function cursos(): JsonResponse
    {
        $cursos = Curso::query()->whereIn('id', Vaga::query()->publicadas()->select('curso_id'))
            ->orderBy('nome')->get(['id', 'nome']);

        return $this->successResponse($cursos);
    }

    public function show(string $vaga): JsonResponse
    {
        return $this->successResponse(new VagaPublicaResource($this->consulta()->findOrFail($vaga)));
    }

    private function consulta(): Builder
    {
        return Vaga::query()->publicadas()->withCount('candidaturasAprovadas as aprovados_count')->with(['empresa', 'curso']);
    }
}
