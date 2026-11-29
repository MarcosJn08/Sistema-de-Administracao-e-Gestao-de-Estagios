<?php

namespace App\Http\Docs\Estagio;

use App\Models\Estagio;
use App\Services\PdfGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait DocumentoGeradoDocs
{
    #[OA\Get(
        path: '/api/estagios/{id}/gerar-certidao-pdf',
        summary: 'Baixar certidão oficial de carga horária (RN02, RN03)',
        description: 'Disponível para a Direção e o discente titular após a conclusão homologada. O PDF contém registro, carimbo eletrônico e QR Code para o validador público.',
        security: [['bearerAuth' => []]],
        tags: ['Documentos oficiais'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))],
        responses: [
            new OA\Response(response: 200, ref: '#/components/responses/DocumentoOficialPdf'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, description: 'O estágio não está concluído e homologado pela Direção.',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    abstract public function certidao(Estagio $estagio, PdfGeneratorService $pdf): StreamedResponse;

    #[OA\Get(
        path: '/api/estagios/{id}/gerar-tce-pdf',
        summary: 'Baixar minuta ou via deferida do TCE (RN02, RN03)',
        description: 'Requer acesso ao estágio. Sem TCE deferido, gera uma minuta sem validade oficial. Quando há via deferida, entrega o PDF arquivado sem modificar o arquivo ou suas eventuais assinaturas.',
        security: [['bearerAuth' => []]],
        tags: ['Documentos oficiais'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'comprovante', description: 'Use 1 para baixar um comprovante separado com QR Code e SHA-256 da via deferida. Se não houver via deferida, retorna a minuta.', in: 'query',
                schema: new OA\Schema(type: 'integer', enum: [0, 1], default: 0)),
        ],
        responses: [
            new OA\Response(response: 200, ref: '#/components/responses/DocumentoOficialPdf'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, description: 'O PDF da via deferida não está disponível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    abstract public function tce(Request $request, Estagio $estagio, PdfGeneratorService $pdf): Response;

    #[OA\Get(
        path: '/api/public/validar-documento/{hash}',
        summary: 'Consultar a autenticidade de um documento',
        description: 'Não exige login. O código identifica o registro de emissão; para verificar a integridade de um arquivo, compare seu SHA-256 com o retornado. Uma minuta pode estar registrada, mas não possui validade oficial.',
        security: [],
        tags: ['Documentos oficiais'],
        parameters: [new OA\Parameter(name: 'hash', description: 'Código de verificação impresso no documento, diferente do SHA-256 do arquivo.',
            in: 'path', required: true, schema: new OA\Schema(type: 'string', pattern: '^[a-f0-9]{64}$'))],
        responses: [
            new OA\Response(response: 200, description: 'Registro encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidacaoDocumentoGerado')),
            new OA\Response(response: 404, description: 'Código inválido ou registro não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    abstract public function validar(string $hash): JsonResponse;
}
