<?php

namespace App\Http\Docs\Empresa;

use App\Models\Convenio;
use App\Models\DocumentoEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait ConvenioDocs
{
    #[OA\Get(
        path: '/api/convenios',
        operationId: 'conveniosListar',
        summary: 'Listar convênios',
        description: 'A Direção pode consultar todos os convênios. A empresa consulta apenas o próprio. A busca filtra processo, nome, representante ou documento fiscal. O padrão é 10 itens por página.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/EmpresaBusca'),
            new OA\Parameter(ref: '#/components/parameters/StatusConvenio'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaPagina'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaItensPorPagina'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Convênios e contadores por situação.', content: new OA\JsonContent(ref: '#/components/schemas/ConveniosResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function index(Request $request): JsonResponse;

    #[OA\Get(
        path: '/api/convenios/{convenio}',
        operationId: 'conveniosConsultar',
        summary: 'Consultar o convênio, documentos e histórico',
        description: 'Exige autenticação. A Direção pode consultar qualquer convênio; a empresa titular pode consultar somente o próprio, inclusive enquanto está pendente, devolvido, rejeitado ou expirado. Retorna o status efetivo, os documentos disponíveis e o histórico com pareceres. Outra empresa recebe 404. Para descobrir o identificador do próprio convênio, consulte GET /api/empresas/me.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        responses: [
            new OA\Response(response: 200, description: 'Detalhes e histórico do convênio.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function show(Convenio $convenio): JsonResponse;

    #[OA\Get(
        path: '/api/convenios/{convenio}/documentos/{documento}/download',
        operationId: 'conveniosBaixarDocumento',
        summary: 'Baixar um documento do convênio',
        description: 'Download privado para a Direção ou a empresa titular. O documento deve pertencer ao convênio.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/ConvenioId'),
            new OA\Parameter(name: 'documento', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo retornado como anexo.', content: [
                new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary')),
                new OA\MediaType(mediaType: 'image/png', schema: new OA\Schema(type: 'string', format: 'binary')),
                new OA\MediaType(mediaType: 'image/jpeg', schema: new OA\Schema(type: 'string', format: 'binary')),
            ]),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function download(Convenio $convenio, DocumentoEmpresa $documento): StreamedResponse;

    #[OA\Post(
        path: '/api/convenios/{convenio}/documentos',
        operationId: 'conveniosAnexarDocumentoDirecao',
        summary: 'Anexar um dos dois PDFs revisados pela Direção',
        description: 'Apenas a Direção. O arquivo fica disponível para consulta da empresa titular.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data', schema: new OA\Schema(type: 'object', required: ['tipo', 'arquivo'], properties: [
                new OA\Property(property: 'tipo', type: 'string', enum: ['solicitacao_direcao', 'salubridade_direcao']),
                new OA\Property(property: 'arquivo', type: 'string', format: 'binary'),
            ])
        )),
        responses: [
            new OA\Response(response: 200, description: 'Documento anexado.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ]
    )]
    abstract public function anexarDocumento(Request $request, Convenio $convenio): JsonResponse;

    #[OA\Put(
        path: '/api/convenios/{convenio}',
        operationId: 'conveniosAtualizarProcesso',
        summary: 'Atualizar o número do processo',
        description: 'Apenas a Direção. Envie null para remover o número. Status e vigência não são editáveis por esta rota.',
        security: [['bearerAuth' => []]],
        tags: ['Convênios'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ConvenioId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['numero_processo'],
            properties: [new OA\Property(property: 'numero_processo', type: 'string', maxLength: 80, nullable: true)],
            type: 'object'
        )),
        responses: [
            new OA\Response(response: 200, description: 'Número do processo atualizado.', content: new OA\JsonContent(ref: '#/components/schemas/ConvenioResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function update(Request $request, Convenio $convenio): JsonResponse;
}
