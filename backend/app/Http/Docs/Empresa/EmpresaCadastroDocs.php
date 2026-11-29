<?php

namespace App\Http\Docs\Empresa;

use App\Http\Requests\AtualizarEmpresaRequest;
use App\Http\Requests\CadastroEmpresaRequest;
use App\Http\Requests\PreviaConvenioEmpresaRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

trait EmpresaCadastroDocs
{
    #[OA\Post(
        path: '/api/empresas/cadastro/previa',
        operationId: 'empresaPreviaConvenio',
        summary: 'Gerar a ficha do profissional liberal ou o convênio em PDF',
        description: 'Usa os dados cadastrais, o período pretendido e o supervisor. Não envie senha nem arquivos; a rota não cria cadastro.',
        security: [],
        tags: ['Empresas'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        responses: [
            new OA\Response(response: 200, description: 'Minuta da solicitação.', content: new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ],
    )]
    abstract public function previaConvenio(PreviaConvenioEmpresaRequest $request): Response;

    #[OA\Post(
        path: '/api/empresas/cadastro/previa-salubridade',
        operationId: 'empresaPreviaSalubridade',
        summary: 'Gerar o termo de salubridade preenchido em PDF',
        security: [],
        tags: ['Empresas'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        responses: [
            new OA\Response(response: 200, description: 'Termo de salubridade.', content: new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ],
    )]
    abstract public function previaSalubridade(PreviaConvenioEmpresaRequest $request): Response;

    #[OA\Post(
        path: '/api/empresas/cadastro',
        operationId: 'empresaCadastrar',
        summary: 'Cadastrar empresa ou concedente pessoa física',
        description: 'Cria a conta e envia a ficha cadastral (PF) ou convênio (PJ) e o termo de salubridade, ambos assinados, para análise da Direção. O cadastro não libera a publicação de vagas até a homologação.',
        security: [],
        tags: ['Empresas'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data', schema: new OA\Schema(ref: '#/components/schemas/EmpresaCadastroRequest')
        )),
        responses: [
            new OA\Response(response: 201, description: 'Cadastro recebido para análise.', content: new OA\JsonContent(ref: '#/components/schemas/EmpresaCadastroResponse')),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/PayloadTooLarge', response: 413),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function store(CadastroEmpresaRequest $request): JsonResponse;

    #[OA\Get(
        path: '/api/empresas/me',
        operationId: 'empresaConsultarCadastro',
        summary: 'Consultar o cadastro da própria empresa',
        description: 'Exige autenticação da conta vinculada à empresa. Retorna os dados do próprio cadastro e o identificador e status efetivo do convênio para acompanhar a proposta. Não existe consulta pública por CNPJ/CPF.',
        security: [['bearerAuth' => []]],
        tags: ['Empresas'],
        responses: [
            new OA\Response(response: 200, description: 'Cadastro e situação do convênio.', content: new OA\JsonContent(ref: '#/components/schemas/EmpresaCadastroResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function show(Request $request): JsonResponse;

    #[OA\Put(
        path: '/api/empresas/me',
        operationId: 'empresaAtualizarCadastro',
        summary: 'Atualizar os dados da própria empresa',
        description: 'Envie somente os campos a atualizar. Tipo, documento fiscal, nome legal, senha e e-mail não são alterados nesta rota.',
        security: [['bearerAuth' => []]],
        tags: ['Empresas'],
        requestBody: new OA\RequestBody(content: new OA\JsonContent(ref: '#/components/schemas/EmpresaDadosRequest')),
        responses: [
            new OA\Response(response: 200, description: 'Dados cadastrais atualizados.', content: new OA\JsonContent(ref: '#/components/schemas/EmpresaCadastroResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function update(AtualizarEmpresaRequest $request): JsonResponse;

    #[OA\Post(
        path: '/api/empresas/me/reenviar',
        operationId: 'empresaReenviarProposta',
        summary: 'Reenviar proposta após ajustes',
        description: 'Disponível após a Direção solicitar ajustes. Confirme a declaração e anexe somente os arquivos que mudaram. As versões anteriores são preservadas.',
        security: [['bearerAuth' => []]],
        tags: ['Empresas'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data', schema: new OA\Schema(ref: '#/components/schemas/EmpresaDocumentosUpload')
        )),
        responses: [
            new OA\Response(response: 200, description: 'Proposta reenviada para análise.', content: new OA\JsonContent(ref: '#/components/schemas/EmpresaCadastroResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/PayloadTooLarge', response: 413),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ]
    )]
    abstract public function reenviar(Request $request): JsonResponse;
}
