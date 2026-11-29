<?php

namespace App\Http\Docs\Empresa;

use App\Models\Vaga;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

trait VagaPublicaDocs
{
    #[OA\Get(
        path: '/api/vagas',
        operationId: 'vitrineListarVagas',
        summary: 'Listar vagas publicadas',
        description: 'Exibe somente vagas ativas com curso ativo e convênio vigente. A busca consulta título, área ou empresa. O padrão é 12 itens por página.',
        security: [],
        tags: ['Vitrine de vagas'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/EmpresaBusca'),
            new OA\Parameter(name: 'curso_id', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'modalidade', in: 'query', schema: new OA\Schema(type: 'string', enum: Vaga::MODALIDADES)),
            new OA\Parameter(ref: '#/components/parameters/EmpresaPagina'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaItensPorPagina'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Vagas publicadas e dados de paginação.', content: new OA\JsonContent(ref: '#/components/schemas/VagasPublicasResponse')),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function index(Request $request): JsonResponse;

    #[OA\Get(
        path: '/api/vagas/cursos',
        operationId: 'vitrineListarCursos',
        summary: 'Listar os cursos com vagas publicadas',
        security: [],
        tags: ['Vitrine de vagas'],
        responses: [
            new OA\Response(response: 200, description: 'Cursos presentes na vitrine, ordenados por nome.', content: new OA\JsonContent(ref: '#/components/schemas/CursosCatalogoResponse')),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function cursos(): JsonResponse;

    #[OA\Get(
        path: '/api/vagas/{vaga}',
        operationId: 'vitrineConsultarVaga',
        summary: 'Consultar detalhes de uma vaga publicada',
        description: 'Uma vaga fora da vitrine responde 404.',
        security: [],
        tags: ['Vitrine de vagas'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/VagaId')],
        responses: [
            new OA\Response(response: 200, description: 'Detalhes públicos da vaga.', content: new OA\JsonContent(ref: '#/components/schemas/VagaPublicaResponse')),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function show(string $vaga): JsonResponse;
}
