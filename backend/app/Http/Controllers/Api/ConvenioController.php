<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusConvenio;
use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\ConvenioDocs;
use App\Http\Resources\ConvenioResource;
use App\Models\Convenio;
use App\Models\DocumentoEmpresa;
use App\Services\ConvenioService;
use App\Services\ArquivosEmpresaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConvenioController extends Controller
{
    use ConvenioDocs;

    public function __construct(private readonly ConvenioService $service, private readonly ArquivosEmpresaService $arquivos) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Convenio::class);
        $filtros = $request->validate([
            'status' => ['sometimes', Rule::enum(StatusConvenio::class)],
            'busca' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);
        $base = $this->service->consulta($request->user());
        $contadores = [];
        foreach (StatusConvenio::cases() as $status) {
            $contadores[$status->value] = (clone $base)->comStatus($status)->count();
        }
        $paginador = $this->service->filtrar($base, $filtros)->with('empresa')->latest('id')
            ->paginate($filtros['per_page'] ?? 10);

        return $this->successResponse([
            'items' => ConvenioResource::collection($paginador->getCollection()),
            'pagina' => $paginador->currentPage(),
            'paginas' => $paginador->lastPage(),
            'total' => $paginador->total(),
            'de' => $paginador->firstItem() ?? 0,
            'ate' => $paginador->lastItem() ?? 0,
            'contadores' => $contadores,
        ]);
    }

    public function show(Convenio $convenio): JsonResponse
    {
        Gate::authorize('view', $convenio);

        return $this->successResponse(new ConvenioResource($convenio->load(['empresa.user', 'empresa.documentosCadastro', 'historico'])));
    }

    public function update(Request $request, Convenio $convenio): JsonResponse
    {
        Gate::authorize('update', $convenio);
        $dados = $request->validate([
            'numero_processo' => ['present', 'nullable', 'string', 'max:80', Rule::unique('convenios', 'numero_processo')->ignore($convenio)],
            'data_inicio' => ['prohibited'],
            'data_vencimento' => ['prohibited'],
            'status' => ['prohibited'],
            'homologado_por' => ['prohibited'],
            'homologado_em' => ['prohibited'],
            'empresa_id' => ['prohibited'],
        ]);

        return $this->successResponse(new ConvenioResource($this->service->atualizar($convenio, $request->user(), $dados)), 'Dados do convênio atualizados.');
    }

    public function download(Convenio $convenio, DocumentoEmpresa $documento): StreamedResponse
    {
        Gate::authorize('view', $convenio);
        $disk = Storage::disk('local');
        abort_unless($documento->empresa_id === $convenio->empresa_id && $disk->exists($documento->path), 404);

        return $disk->download($documento->path, $documento->nomeDownload(), [
            'Content-Type' => $documento->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function anexarDocumento(Request $request, Convenio $convenio): JsonResponse
    {
        Gate::authorize('update', $convenio);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['solicitacao_direcao', 'salubridade_direcao'])],
            'arquivo' => ['required', 'file', 'max:5120', 'mimetypes:application/pdf', 'extensions:pdf'],
        ]);
        $this->arquivos->emTransacao(function (array &$paths) use ($convenio, $request, $dados): void {
            $empresa = $convenio->empresa()->lockForUpdate()->firstOrFail();
            $documento = $this->arquivos->salvar($empresa, $dados['tipo'], $dados['arquivo'], $paths);
            $this->service->registrar($convenio, $request->user()->id, 'anexo_direcao', dados: ['tipo' => $dados['tipo']], documentoId: $documento->id);
        });

        return $this->successResponse(new ConvenioResource($convenio->refresh()->load(['empresa.user', 'empresa.documentosCadastro', 'historico'])), 'Documento anexado ao convênio.');
    }
}
