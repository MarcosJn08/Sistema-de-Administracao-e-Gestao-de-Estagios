<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\Empresa\EmpresaCadastroDocs;
use App\Http\Requests\AtualizarEmpresaRequest;
use App\Http\Requests\CadastroEmpresaRequest;
use App\Http\Requests\PreviaConvenioEmpresaRequest;
use App\Http\Resources\EmpresaResource;
use App\Services\EmpresaService;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmpresaCadastroController extends Controller
{
    use EmpresaCadastroDocs;

    public function __construct(private readonly EmpresaService $service) {}

    public function previaConvenio(PreviaConvenioEmpresaRequest $request): Response
    {
        $dados = $request->validated();
        $inicio = CarbonImmutable::parse($dados['inicio_pretendido'])->format('d/m/Y');
        $fim = CarbonImmutable::parse($dados['fim_pretendido'])->format('d/m/Y');
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->setPaper('a4');
        $modelo = $dados['tipo'] === 'fisica' ? 'pdf.ficha-profissional-liberal' : 'pdf.convenio-concedente';
        $pdf->loadHtml(view($modelo, compact('dados', 'inicio', 'fim'))->render());
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="solicitacao-convenio-estagio.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(CadastroEmpresaRequest $request): JsonResponse
    {
        try {
            $empresa = $this->service->cadastrar($request->validated());
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse('Não foi possível cadastrar com os dados informados. Se já possui cadastro, faça login.', 409);
        }

        return $this->successResponse(new EmpresaResource($empresa), 'Cadastro recebido para análise.', 201);
    }

    public function previaSalubridade(PreviaConvenioEmpresaRequest $request): Response
    {
        $dados = $request->validated();
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->setPaper('a4');
        $pdf->loadHtml(view('pdf.declaracao-salubridade-empresa', compact('dados'))->render());
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="declaracao-salubridade.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
