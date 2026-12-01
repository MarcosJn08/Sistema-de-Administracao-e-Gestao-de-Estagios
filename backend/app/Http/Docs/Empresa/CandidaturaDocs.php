<?php

namespace App\Http\Docs\Empresa;

use App\Http\Requests\CandidaturaRequest;
use App\Models\Candidatura;
use App\Models\Vaga;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait CandidaturaDocs
{
    #[OA\Post(
        path: '/api/vagas/{vaga}/candidatar',
        operationId: 'candidaturasEnviar',
        summary: 'Candidatar-se a uma vaga publicada',
        description: 'Apenas aluno com vínculo acadêmico no curso da vaga, dados de matrícula completos e ficha de matrícula aprovada pela direção. A inscrição começa em análise; enviar outra inscrição na mesma vaga retorna 409.',
        security: [['bearerAuth' => []]],
        tags: ['Candidaturas'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/VagaId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(
                required: ['carta_apresentacao'],
                properties: [
                    new OA\Property(property: 'carta_apresentacao', type: 'string', maxLength: 2000),
                    new OA\Property(property: 'curriculo', description: 'PDF de até 5 MB. Obrigatório apenas quando a vaga tem curriculo_obrigatorio=true.', type: 'string', format: 'binary'),
                    new OA\Property(property: 'resumo', type: 'string', maxLength: 1000),
                    new OA\Property(property: 'experiencia', type: 'string', maxLength: 3000),
                    new OA\Property(property: 'habilidades', type: 'array', maxItems: 30, items: new OA\Items(type: 'string', maxLength: 160)),
                    new OA\Property(property: 'anexos', description: 'PDF, PNG ou JPG; até 5 MB por arquivo.', type: 'array', maxItems: 5, items: new OA\Items(type: 'string', format: 'binary')),
                ],
                type: 'object'
            )
        )),
        responses: [
            new OA\Response(response: 201, description: 'Candidatura enviada.', content: new OA\JsonContent(ref: '#/components/schemas/CandidaturaAlunoResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/PayloadTooLarge', response: 413),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function store(CandidaturaRequest $request, Vaga $vaga): JsonResponse;

    #[OA\Get(
        path: '/api/aluno/candidaturas',
        operationId: 'candidaturasConsultarHistorico',
        summary: 'Listar as próprias candidaturas do aluno',
        description: 'Inclui inscrições anteriores em vagas que saíram da vitrine. Busca por título, área ou empresa. O padrão é 8 itens por página.',
        security: [['bearerAuth' => []]],
        tags: ['Candidaturas'],
        parameters: [
            new OA\Parameter(name: 'vaga_id', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(ref: '#/components/parameters/StatusCandidatura'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaBusca'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaPagina'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaItensPorPagina'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Histórico de candidaturas e curso do aluno.', content: new OA\JsonContent(ref: '#/components/schemas/CandidaturasAlunoResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function index(Request $request): JsonResponse;

    #[OA\Delete(
        path: '/api/aluno/candidaturas/{candidatura}',
        operationId: 'candidaturasRetirar',
        summary: 'Retirar uma candidatura própria',
        description: 'Retira uma candidatura em análise. Repetir a solicitação para uma candidatura já retirada não modifica o registro.',
        security: [['bearerAuth' => []]],
        tags: ['Candidaturas'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CandidaturaId')],
        responses: [
            new OA\Response(response: 200, description: 'Candidatura retirada.'),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
        ]
    )]
    abstract public function retirar(Candidatura $candidatura): JsonResponse;

    #[OA\Get(
        path: '/api/aluno/candidaturas/{candidatura}/curriculo',
        summary: 'Baixar currículo da própria candidatura',
        security: [['bearerAuth' => []]],
        tags: ['Candidaturas'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CandidaturaId')],
        responses: [
            new OA\Response(response: 200, description: 'Currículo em PDF.', content: new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ]
    )]
    abstract public function download(Candidatura $candidatura): StreamedResponse;

    #[OA\Get(
        path: '/api/aluno/candidaturas/{candidatura}/anexos/{anexo}/download',
        summary: 'Baixar um anexo da própria candidatura',
        security: [['bearerAuth' => []]],
        tags: ['Candidaturas'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CandidaturaId'),
            new OA\Parameter(name: 'anexo', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo privado em PDF, PNG ou JPG.', content: [
                new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary')),
                new OA\MediaType(mediaType: 'image/png', schema: new OA\Schema(type: 'string', format: 'binary')),
                new OA\MediaType(mediaType: 'image/jpeg', schema: new OA\Schema(type: 'string', format: 'binary')),
            ]),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ]
    )]
    abstract public function downloadAnexo(Candidatura $candidatura, string $anexo): StreamedResponse;
}
