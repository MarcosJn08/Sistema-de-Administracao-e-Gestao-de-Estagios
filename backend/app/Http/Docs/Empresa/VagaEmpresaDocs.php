<?php

namespace App\Http\Docs\Empresa;

use App\Http\Requests\StoreVagaRequest;
use App\Http\Requests\UpdateVagaRequest;
use App\Models\Vaga;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

trait VagaEmpresaDocs
{
    #[OA\Get(
        path: '/api/empresa/vagas',
        operationId: 'vagasEmpresaListar',
        summary: 'Listar as vagas da própria empresa',
        description: 'Retorna métricas calculadas antes dos filtros. A busca filtra por título. O padrão é 10 itens por página.',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/EmpresaBusca'),
            new OA\Parameter(ref: '#/components/parameters/StatusVaga'),
            new OA\Parameter(name: 'area', in: 'query', schema: new OA\Schema(type: 'string', maxLength: 100)),
            new OA\Parameter(ref: '#/components/parameters/EmpresaPagina'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaItensPorPagina'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Vagas da empresa e métricas.', content: new OA\JsonContent(ref: '#/components/schemas/VagasEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function index(Request $request): JsonResponse;

    #[OA\Get(
        path: '/api/empresa/vagas/cursos',
        operationId: 'vagasEmpresaListarCursos',
        summary: 'Listar os cursos ativos para criação de vaga',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        responses: [
            new OA\Response(response: 200, description: 'Cursos ativos, ordenados por nome.', content: new OA\JsonContent(ref: '#/components/schemas/CursosCatalogoResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function cursos(): JsonResponse;

    #[OA\Get(
        path: '/api/empresa/vagas/supervisores',
        operationId: 'vagasEmpresaListarSupervisores',
        summary: 'Listar supervisores da própria empresa para vincular a uma vaga',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        responses: [
            new OA\Response(response: 200, description: 'Supervisores da empresa, ordenados por nome.', content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'success', type: 'boolean', example: true),
                    new OA\Property(property: 'message', type: 'string'),
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object', properties: [
                        new OA\Property(property: 'id', type: 'integer'),
                        new OA\Property(property: 'nome', type: 'string'),
                        new OA\Property(property: 'cargo', type: 'string', nullable: true),
                        new OA\Property(property: 'formacao', type: 'string', nullable: true),
                        new OA\Property(property: 'telefone', type: 'string', nullable: true),
                        new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
                    ])),
                    new OA\Property(property: 'errors', type: 'array', items: new OA\Items(type: 'string'), example: []),
                ],
            )),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    abstract public function supervisores(Request $request): JsonResponse;

    #[OA\Post(
        path: '/api/empresa/vagas',
        operationId: 'vagasEmpresaCriar',
        summary: 'Criar uma vaga em rascunho',
        description: 'A conta deve pertencer a uma empresa cadastrada. Empresa, status e data de publicação são definidos pelo servidor.',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/VagaCriacaoRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Vaga cadastrada como rascunho.', content: new OA\JsonContent(ref: '#/components/schemas/VagaEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function store(StoreVagaRequest $request): JsonResponse;

    #[OA\Get(
        path: '/api/empresa/vagas/{vaga}',
        operationId: 'vagasEmpresaConsultar',
        summary: 'Consultar uma vaga da própria empresa',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/VagaId')],
        responses: [
            new OA\Response(response: 200, description: 'Vaga com a contagem de candidaturas por status.', content: new OA\JsonContent(ref: '#/components/schemas/VagaEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function show(Vaga $vaga): JsonResponse;

    #[OA\Put(
        path: '/api/empresa/vagas/{vaga}',
        operationId: 'vagasEmpresaAtualizar',
        summary: 'Atualizar campos da vaga',
        description: 'Envie apenas os campos a atualizar. Vaga encerrada não pode ser editada. Uma vaga com candidaturas não pode mudar de curso.',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/VagaId')],
        requestBody: new OA\RequestBody(content: new OA\JsonContent(ref: '#/components/schemas/VagaDadosRequest')),
        responses: [
            new OA\Response(response: 200, description: 'Vaga atualizada.', content: new OA\JsonContent(ref: '#/components/schemas/VagaEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function update(UpdateVagaRequest $request, Vaga $vaga): JsonResponse;

    #[OA\Patch(
        path: '/api/empresa/vagas/{vaga}/status',
        operationId: 'vagasEmpresaAtualizarStatus',
        summary: 'Publicar, pausar, retomar ou encerrar uma vaga',
        description: 'Rascunho pode ser publicado ou encerrado; vaga ativa pode ser pausada ou encerrada; vaga pausada pode ser retomada ou encerrada. Publicar ou retomar exige curso ativo e convênio vigente. Encerrar é definitivo.',
        security: [['bearerAuth' => []]],
        tags: ['Vagas da empresa'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/VagaId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['status'], properties: [new OA\Property(property: 'status', type: 'string', enum: EmpresaContrato::STATUS_VAGA, example: 'ativa')], type: 'object'
        )),
        responses: [
            new OA\Response(response: 200, description: 'Status da vaga atualizado.', content: new OA\JsonContent(ref: '#/components/schemas/VagaEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function status(Request $request, Vaga $vaga): JsonResponse;
}
