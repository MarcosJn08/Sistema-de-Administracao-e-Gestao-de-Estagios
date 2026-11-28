<?php

namespace App\Http\Docs\Empresa;

use App\Http\Requests\UpdateStatusCandidaturaRequest;
use App\Models\Candidatura;
use App\Models\Vaga;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait TriagemCandidatoDocs
{
    #[OA\Get(
        path: '/api/empresa/vagas/{vaga}/candidatos',
        operationId: 'triagemListarCandidatos',
        summary: 'Listar candidatos a uma vaga da própria empresa',
        description: 'Disponível também após a vaga sair da vitrine. A busca consulta o nome do aluno. O padrão é 10 itens por página.',
        security: [['bearerAuth' => []]],
        tags: ['Triagem de candidatos'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/VagaId'),
            new OA\Parameter(ref: '#/components/parameters/StatusCandidatura'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaBusca'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaPagina'),
            new OA\Parameter(ref: '#/components/parameters/EmpresaItensPorPagina'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Candidatos e métricas da vaga.', content: new OA\JsonContent(ref: '#/components/schemas/CandidatosEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function index(Request $request, Vaga $vaga): JsonResponse;

    #[OA\Get(
        path: '/api/empresa/candidatos/{candidatura}',
        operationId: 'triagemConsultarCandidato',
        summary: 'Consultar o candidato e a carta de apresentação',
        description: 'Apenas a empresa titular da vaga. Inclui os dados enviados e URLs autenticadas dos arquivos, sem revelar caminhos de disco.',
        security: [['bearerAuth' => []]],
        tags: ['Triagem de candidatos'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CandidaturaId')],
        responses: [
            new OA\Response(response: 200, description: 'Detalhes da candidatura.', content: new OA\JsonContent(ref: '#/components/schemas/CandidatoEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function show(Candidatura $candidatura): JsonResponse;

    #[OA\Get(
        path: '/api/empresa/candidatos/{candidatura}/curriculo',
        operationId: 'triagemBaixarCurriculo',
        summary: 'Baixar currículo em PDF',
        description: 'Download privado, disponível apenas para a empresa titular da vaga.',
        security: [['bearerAuth' => []]],
        tags: ['Triagem de candidatos'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CandidaturaId')],
        responses: [
            new OA\Response(response: 200, description: 'PDF retornado como anexo.', content: new OA\MediaType(
                mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary')
            )),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function download(Candidatura $candidatura): StreamedResponse;

    #[OA\Get(
        path: '/api/empresa/candidatos/{candidatura}/anexos/{anexo}/download',
        summary: 'Baixar anexo de uma candidatura à vaga da empresa',
        security: [['bearerAuth' => []]],
        tags: ['Triagem de candidatos'],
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

    #[OA\Patch(
        path: '/api/empresa/candidaturas/{candidatura}/status',
        operationId: 'triagemAtualizarStatus',
        summary: 'Atualizar o status da candidatura',
        description: 'Apenas a empresa titular da vaga. O status fica disponível no histórico do aluno. Uma nova aprovação retorna 422 se a vaga já atingiu sua capacidade.',
        security: [['bearerAuth' => []]],
        tags: ['Triagem de candidatos'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CandidaturaId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['status'],
            properties: [new OA\Property(property: 'status', type: 'string', enum: EmpresaContrato::STATUS_CANDIDATURA, example: 'aprovado')],
            type: 'object'
        )),
        responses: [
            new OA\Response(response: 200, description: 'Status da candidatura atualizado.', content: new OA\JsonContent(ref: '#/components/schemas/CandidatoEmpresaResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function status(UpdateStatusCandidaturaRequest $request, Candidatura $candidatura): JsonResponse;
}
