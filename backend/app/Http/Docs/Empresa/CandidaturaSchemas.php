<?php

namespace App\Http\Docs\Empresa;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CurriculoCandidatura',
    description: 'Metadados do currículo enviado; null quando não enviado.',
    anyOf: [
        new OA\Schema(ref: '#/components/schemas/ArquivoCandidatura'),
        new OA\Schema(type: 'object', nullable: true, enum: [null]),
    ]
)]
#[OA\Schema(
    schema: 'ArquivoCandidatura',
    properties: [
        new OA\Property(property: 'id', oneOf: [new OA\Schema(type: 'integer'), new OA\Schema(type: 'string', enum: ['curriculo'])]),
        new OA\Property(property: 'nome', type: 'string', example: 'curriculo.pdf'),
        new OA\Property(property: 'tipo', type: 'string', example: 'application/pdf'),
        new OA\Property(property: 'tamanho', description: 'Tamanho dos anexos opcionais, em bytes.', type: 'integer'),
        new OA\Property(property: 'url', description: 'Rota relativa de download autenticado.', type: 'string'),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'CandidaturaAluno',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'status', type: 'string', enum: EmpresaContrato::STATUS_CANDIDATURA),
        new OA\Property(property: 'data_candidatura', type: 'string', format: 'date-time'),
        new OA\Property(property: 'carta_apresentacao', type: 'string'),
        new OA\Property(property: 'formacao', ref: '#/components/schemas/FormacaoAluno'),
        new OA\Property(property: 'habilidades', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'resumo', type: 'string', nullable: true),
        new OA\Property(property: 'experiencia', type: 'string', nullable: true),
        new OA\Property(property: 'curriculo', ref: '#/components/schemas/CurriculoCandidatura'),
        new OA\Property(property: 'anexos', type: 'array', items: new OA\Items(ref: '#/components/schemas/ArquivoCandidatura')),
        new OA\Property(property: 'vaga', type: 'object', properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'titulo', type: 'string'),
            new OA\Property(property: 'empresa', type: 'string'),
            new OA\Property(property: 'curso', type: 'string'),
            new OA\Property(property: 'publicada', type: 'boolean'),
        ]),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'CandidaturaAlunoResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CandidaturaAluno')], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'CandidaturasAlunoResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', allOf: [
            new OA\Schema(ref: '#/components/schemas/EmpresaApiPagina'),
            new OA\Schema(properties: [
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/CandidaturaAluno')),
                new OA\Property(property: 'curso', description: 'Curso do vínculo acadêmico; null se a conta não estiver vinculada.', type: 'object', nullable: true, properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'nome', type: 'string'),
                ]),
                new OA\Property(property: 'impedimento_matricula', description: 'Motivo do bloqueio por dados incompletos ou ficha de matrícula não aprovada; null se não houver esse impedimento.', type: 'string', nullable: true),
            ], type: 'object'),
        ])], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'CandidatoEmpresaResumo',
    properties: [
        new OA\Property(property: 'id', description: 'ID da candidatura.', type: 'integer'),
        new OA\Property(property: 'nome', type: 'string'),
        new OA\Property(property: 'curso', type: 'string'),
        new OA\Property(property: 'email', type: 'string', format: 'email'),
        new OA\Property(property: 'status', type: 'string', enum: EmpresaContrato::STATUS_CANDIDATURA),
        new OA\Property(property: 'data_candidatura', type: 'string', format: 'date-time'),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'CandidatoEmpresaDetalhe',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/CandidatoEmpresaResumo'),
        new OA\Schema(properties: [
            new OA\Property(property: 'matricula', type: 'string'),
            new OA\Property(property: 'turma', type: 'string'),
            new OA\Property(property: 'turno', type: 'string', enum: ['matutino', 'vespertino', 'noturno'], nullable: true),
            new OA\Property(property: 'formacao', ref: '#/components/schemas/FormacaoAluno'),
            new OA\Property(property: 'telefone', type: 'string', nullable: true),
            new OA\Property(property: 'foto', description: 'Foto atual do aluno em data URL.', type: 'string', nullable: true),
            new OA\Property(property: 'carta_apresentacao', type: 'string'),
            new OA\Property(property: 'habilidades', type: 'array', items: new OA\Items(type: 'string')),
            new OA\Property(property: 'resumo', type: 'string', nullable: true),
            new OA\Property(property: 'experiencia', type: 'string', nullable: true),
            new OA\Property(property: 'curriculo', ref: '#/components/schemas/CurriculoCandidatura'),
            new OA\Property(property: 'anexos', type: 'array', items: new OA\Items(ref: '#/components/schemas/ArquivoCandidatura')),
            new OA\Property(property: 'vaga', ref: '#/components/schemas/CandidatoEmpresaVaga'),
        ], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'CandidatoEmpresaVaga',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'titulo', type: 'string'),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'CandidatoEmpresaResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CandidatoEmpresaDetalhe')], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'CandidatosEmpresaResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', allOf: [
            new OA\Schema(ref: '#/components/schemas/EmpresaApiPagina'),
            new OA\Schema(properties: [
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/CandidatoEmpresaResumo')),
                new OA\Property(property: 'vaga', ref: '#/components/schemas/CandidatoEmpresaVaga'),
                new OA\Property(property: 'metricas', description: 'Contagens da vaga antes dos filtros.', type: 'object', properties: [
                    new OA\Property(property: 'total', type: 'integer'),
                    new OA\Property(property: 'em_analise', type: 'integer'),
                    new OA\Property(property: 'aprovado', type: 'integer'),
                    new OA\Property(property: 'reprovado', type: 'integer'),
                ]),
            ], type: 'object'),
        ])], type: 'object'),
    ]
)]
class CandidaturaSchemas {}
