<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\Estagio\DocumentoGeradoDocs;
use App\Models\DocumentoGerado;
use App\Models\Estagio;
use App\Services\PdfGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentoGeradoController extends Controller
{
    use DocumentoGeradoDocs;

    public function certidao(Estagio $estagio, PdfGeneratorService $pdf): StreamedResponse
    {
        Gate::authorize('emitirCertidao', $estagio);

        return $this->stream($pdf->certidao($estagio), "certidao-estagio-{$estagio->id}.pdf");
    }

    public function tce(Request $request, Estagio $estagio, PdfGeneratorService $pdf): Response
    {
        Gate::authorize('obterTce', $estagio);
        $registro = $pdf->tce($estagio);
        if ($request->boolean('comprovante') && $registro->tipo === DocumentoGerado::TCE_HOMOLOGADO) {
            return response($pdf->comprovanteTce($registro), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"comprovante-tce-{$estagio->id}.pdf\"",
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        $tipo = $registro->tipo === DocumentoGerado::TCE_MINUTA ? 'minuta' : 'homologado';

        return $this->stream($registro, "tce-{$tipo}-{$estagio->id}.pdf");
    }

    public function validar(string $hash): JsonResponse
    {
        $registro = DocumentoGerado::query()->where('hash', $hash)->whereNotNull('sha256_pdf')->firstOrFail();
        $dados = $registro->dados;
        $oficial = $registro->tipo !== DocumentoGerado::TCE_MINUTA;

        return $this->successResponse([
            'autentico' => true,
            'oficial' => $oficial,
            'tipo' => $registro->tipo,
            'registro' => $registro->registro(),
            'discente' => $oficial ? $dados['discente'] : null,
            'curso' => $oficial ? $dados['curso'] : null,
            'horas_validadas' => $dados['horas_validadas'] ?? null,
            'homologado_em' => $dados['homologado_em'] ?? null,
            'emitido_em' => $registro->created_at->toIso8601String(),
            'sha256_pdf' => $registro->sha256_pdf,
        ], $oficial ? 'Documento localizado no registro de emissões do SAGE.' : 'Minuta localizada. Não possui validade oficial.')
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function stream(DocumentoGerado $registro, string $nome): StreamedResponse
    {
        return Storage::disk('local')->download($registro->caminho(), $nome, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Documento-Registro' => $registro->registro(),
            'X-Documento-Hash' => $registro->hash,
            'X-Documento-SHA256' => $registro->sha256_pdf,
            'Link' => '<'.route('documentos-gerados.validar', ['hash' => $registro->hash], absolute: false).'>; rel="describedby"',
        ]);
    }
}
