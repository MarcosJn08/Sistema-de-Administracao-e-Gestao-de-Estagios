<?php

namespace App\Http\Docs\Aluno;

use App\Http\Requests\PerfilAlunoRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FormacaoAluno',
    properties: [
        new OA\Property(property: 'instituicao', type: 'string'),
        new OA\Property(property: 'matricula', type: 'string', nullable: true),
        new OA\Property(property: 'email', type: 'string', format: 'email'),
        new OA\Property(property: 'curso', type: 'string', nullable: true),
        new OA\Property(property: 'turma', type: 'string', nullable: true),
        new OA\Property(property: 'turno', type: 'string', nullable: true),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'PerfilAlunoDados',
    properties: [
        new OA\Property(property: 'telefone', type: 'string', maxLength: 25, nullable: true),
        new OA\Property(property: 'foto', description: 'Data URL de imagem PNG, JPG ou WebP de até 500 KB.', type: 'string', nullable: true),
        new OA\Property(property: 'endereco', type: 'string', maxLength: 300, nullable: true),
        new OA\Property(property: 'cep', type: 'string', maxLength: 9, nullable: true),
        new OA\Property(property: 'resumo', type: 'string', maxLength: 1000, nullable: true),
        new OA\Property(property: 'habilidades', type: 'array', items: new OA\Items(type: 'string', maxLength: 160), maxItems: 30),
        new OA\Property(property: 'experiencia', type: 'string', maxLength: 3000, nullable: true),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'PerfilAlunoResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(type: 'object', properties: [
            new OA\Property(property: 'data', type: 'object', properties: [
                new OA\Property(property: 'nome', type: 'string'),
                new OA\Property(property: 'formacao', ref: '#/components/schemas/FormacaoAluno'),
                new OA\Property(property: 'perfil', anyOf: [
                    new OA\Schema(ref: '#/components/schemas/PerfilAlunoDados'),
                    new OA\Schema(type: 'object', nullable: true, enum: [null]),
                ]),
            ]),
        ]),
    ]
)]
trait PerfilAlunoDocs
{
    #[OA\Get(
        path: '/api/aluno/perfil',
        summary: 'Consultar o próprio perfil e a formação do registro acadêmico',
        security: [['bearerAuth' => []]],
        tags: ['Perfil do aluno'],
        responses: [
            new OA\Response(response: 200, description: 'Dados da conta autenticada. Perfil é nulo antes do primeiro salvamento.', content: new OA\JsonContent(ref: '#/components/schemas/PerfilAlunoResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ]
    )]
    abstract public function show(Request $request): JsonResponse;

    #[OA\Patch(
        path: '/api/aluno/perfil',
        summary: 'Atualizar campos editáveis do próprio perfil',
        description: 'Aceita apenas os campos do perfil. A formação acadêmica não é editável. As empresas às quais o aluno se candidatou podem ver sua foto e seu telefone atuais, mas não seu endereço ou CEP.',
        security: [['bearerAuth' => []]],
        tags: ['Perfil do aluno'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/PerfilAlunoDados')),
        responses: [
            new OA\Response(response: 200, description: 'Perfil atualizado.', content: new OA\JsonContent(ref: '#/components/schemas/PerfilAlunoResponse')),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ]
    )]
    abstract public function update(PerfilAlunoRequest $request): JsonResponse;
}
