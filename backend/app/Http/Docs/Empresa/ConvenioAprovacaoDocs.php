<?php

namespace App\Http\Docs\Empresa;

use App\Http\Requests\DevolucaoConvenioRequest;
use App\Models\Convenio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

trait ConvenioAprovacaoDocs
{
    #[OA\Post(
        path: '/api/convenios/{convenio}/homologar',
        operationId: 'conveniosHomologar',
        summary: 'Homologar um convênio pendente',
        description: 'Apenas a Direção. Exige o envio da ficha ou convênio revisado e do termo de salubridade revisado após o cadastro ou último reenvio. A vigência começa na data da decisão (fuso de Almenara) e termina cinco anos depois, inclusive.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        responses: [
            new OA\Response(response: 200, description: 'Convênio homologado.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function homologar(Request $request, Convenio $convenio): JsonResponse;

    #[OA\Post(
        path: '/api/convenios/{convenio}/devolver',
        operationId: 'conveniosDevolver',
        summary: 'Devolver um convênio para ajustes',
        description: 'Apenas a Direção. O convênio precisa estar pendente de análise. A empresa deve reenviar a proposta antes de uma nova decisão.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [
            new OA\Schema(ref: '#/components/schemas/ConvenioParecerRequest'),
            new OA\Schema(properties: [
                new OA\Property(property: 'itens_pendencia', type: 'array', items: new OA\Items(type: 'string', maxLength: 160), maxItems: 12, minItems: 1, uniqueItems: true),
            ], type: 'object'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Proposta devolvida para ajustes.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function devolver(DevolucaoConvenioRequest $request, Convenio $convenio): JsonResponse;

    #[OA\Post(
        path: '/api/convenios/{convenio}/rejeitar',
        operationId: 'conveniosRejeitar',
        summary: 'Rejeitar um convênio pendente',
        description: 'Apenas a Direção. É obrigatório registrar o parecer.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ConvenioParecerRequest')),
        responses: [
            new OA\Response(response: 200, description: 'Convênio rejeitado.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function rejeitar(Request $request, Convenio $convenio): JsonResponse;

    #[OA\Post(
        path: '/api/convenios/{convenio}/renovar',
        operationId: 'conveniosRenovar',
        summary: 'Renovar um convênio homologado',
        description: 'Apenas a Direção. Acrescenta cinco anos ao vencimento vigente ou abre nova vigência a partir de hoje se expirado. Um PDF já usado na renovação não pode ser reutilizado.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(
                required: ['termo_renovacao'],
                properties: [new OA\Property(property: 'termo_renovacao', description: 'Termo aprovado em PDF, até 5 MB.', type: 'string', format: 'binary')],
                type: 'object'
            )
        )),
        responses: [
            new OA\Response(response: 200, description: 'Convênio renovado.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/PayloadTooLarge', response: 413),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function renovar(Request $request, Convenio $convenio): JsonResponse;
}
