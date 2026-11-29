<?php

namespace App\Http\Docs;

use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

trait LandingPageDocs
{
    #[OA\Get(
        path: '/api/public/estatisticas',
        operationId: 'estatisticasLandingPage',
        summary: 'Consultar estatísticas da página inicial',
        description: 'Conta estágios EM_ANDAMENTO cujo período inclui a data atual da aplicação, empresas com convênio ATIVO e vagas ativas com curso ativo e convênio vigente. Os resultados ficam em cache por até 30 minutos.',
        security: [],
        tags: ['Página inicial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Contadores agregados de estágios, empresas e vagas.',
                content: new OA\JsonContent(
                    required: ['success', 'message', 'data', 'errors'],
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', enum: [true]),
                        new OA\Property(property: 'message', type: 'string', example: 'Estatísticas consultadas com sucesso.'),
                        new OA\Property(
                            property: 'data',
                            required: ['estagios_vigentes', 'empresas_conveniadas_ativas', 'vagas_abertas'],
                            properties: [
                                new OA\Property(property: 'estagios_vigentes', type: 'integer', minimum: 0, example: 12),
                                new OA\Property(property: 'empresas_conveniadas_ativas', type: 'integer', minimum: 0, example: 8),
                                new OA\Property(property: 'vagas_abertas', type: 'integer', minimum: 0, example: 6),
                            ],
                            type: 'object',
                            additionalProperties: false
                        ),
                        new OA\Property(property: 'errors', type: 'array', items: new OA\Items(type: 'string'), maxItems: 0, example: []),
                    ],
                    type: 'object'
                )
            ),
        ]
    )]
    abstract public function estatisticas(): JsonResponse;

    #[OA\Get(
        path: '/api/public/vagas-recentes',
        operationId: 'vagasRecentesLandingPage',
        summary: 'Listar vagas recentes da página inicial',
        description: 'Retorna até seis vagas ativas com curso ativo e convênio vigente, da publicação mais recente à mais antiga. Os resultados ficam em cache por até 30 minutos.',
        security: [],
        tags: ['Página inicial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Vagas publicadas mais recentes.',
                content: new OA\JsonContent(allOf: [
                    new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/VagaPublica'), maxItems: 6),
                    ], type: 'object'),
                ])
            ),
        ]
    )]
    abstract public function vagasRecentes(): JsonResponse;
}
