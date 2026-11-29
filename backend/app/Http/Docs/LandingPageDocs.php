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
        description: 'Conta estágios EM_ANDAMENTO cujo período inclui a data atual da aplicação e empresas com convênio ATIVO. Os resultados ficam em cache por até 30 minutos.',
        security: [],
        tags: ['Página inicial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Contadores agregados de estágios e empresas.',
                content: new OA\JsonContent(
                    required: ['success', 'message', 'data', 'errors'],
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', enum: [true]),
                        new OA\Property(property: 'message', type: 'string', example: 'Estatísticas consultadas com sucesso.'),
                        new OA\Property(
                            property: 'data',
                            required: ['estagios_vigentes', 'empresas_conveniadas_ativas'],
                            properties: [
                                new OA\Property(property: 'estagios_vigentes', type: 'integer', minimum: 0, example: 12),
                                new OA\Property(property: 'empresas_conveniadas_ativas', type: 'integer', minimum: 0, example: 8),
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
}
