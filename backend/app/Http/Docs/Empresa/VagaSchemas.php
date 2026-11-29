<?php

namespace App\Http\Docs\Empresa;

use App\Enums\StatusVaga;
use App\Models\Vaga;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'VagaDadosRequest',
    properties: [
        new OA\Property(property: 'curso_id', description: 'ID de um curso ativo.', type: 'integer', minimum: 1, example: 1),
        new OA\Property(property: 'titulo', type: 'string', maxLength: 160, minLength: 3, example: 'Estágio em Desenvolvimento Web'),
        new OA\Property(property: 'area', type: 'string', maxLength: 100, example: 'Tecnologia'),
        new OA\Property(property: 'modalidade', type: 'string', enum: Vaga::MODALIDADES, example: 'hibrido'),
        new OA\Property(property: 'tipo_estagio', type: 'string', enum: Vaga::TIPOS_ESTAGIO, example: 'nao_obrigatorio'),
        new OA\Property(property: 'localizacao', type: 'string', maxLength: 120, example: 'Almenara - MG'),
        new OA\Property(property: 'bolsa', description: 'Valor não negativo, com até duas casas decimais. Pode ser enviado como número ou string decimal.', oneOf: [
            new OA\Schema(type: 'number', maximum: 99999999.99, minimum: 0, example: 900.50),
            new OA\Schema(type: 'string', nullable: true, example: '900.50'),
        ]),
        new OA\Property(property: 'carga_horaria_semanal', type: 'integer', maximum: 40, minimum: 1, example: 20),
        new OA\Property(property: 'horario', type: 'string', maxLength: 120, nullable: true, example: '14h às 18h'),
        new OA\Property(property: 'quantidade', type: 'integer', maximum: 1000, minimum: 1, example: 2),
        new OA\Property(property: 'descricao', type: 'string', maxLength: 5000, example: 'Auxiliar no desenvolvimento e nos testes.'),
        new OA\Property(property: 'requisitos', type: 'array', items: new OA\Items(type: 'string', maxLength: 160), maxItems: 30, minItems: 1, uniqueItems: true, example: ['PHP', 'SQL']),
        new OA\Property(property: 'beneficios', type: 'array', items: new OA\Items(type: 'string', maxLength: 160), maxItems: 30, uniqueItems: true, example: ['Auxílio-transporte']),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'VagaCriacaoRequest',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/VagaDadosRequest'),
        new OA\Schema(
            required: ['curso_id', 'titulo', 'area', 'modalidade', 'tipo_estagio', 'localizacao', 'carga_horaria_semanal', 'quantidade', 'descricao', 'requisitos'],
            properties: [new OA\Property(property: 'curriculo_obrigatorio', description: 'Exige currículo em PDF na candidatura. Definido apenas na criação.', type: 'boolean', default: false)],
            type: 'object'
        ),
    ]
)]
#[OA\Schema(
    schema: 'VagaDados',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'curso_id', type: 'integer'),
        new OA\Property(property: 'curso', type: 'string'),
        new OA\Property(property: 'titulo', type: 'string'),
        new OA\Property(property: 'area', type: 'string'),
        new OA\Property(property: 'modalidade', type: 'string', enum: Vaga::MODALIDADES),
        new OA\Property(property: 'tipo_estagio', type: 'string', enum: Vaga::TIPOS_ESTAGIO),
        new OA\Property(property: 'localizacao', type: 'string'),
        new OA\Property(property: 'bolsa', description: 'Decimal de duas casas representado como string.', type: 'string', nullable: true, example: '900.50'),
        new OA\Property(property: 'carga_horaria_semanal', type: 'integer'),
        new OA\Property(property: 'horario', type: 'string', nullable: true),
        new OA\Property(property: 'quantidade', type: 'integer'),
        new OA\Property(property: 'curriculo_obrigatorio', type: 'boolean'),
        new OA\Property(property: 'descricao', type: 'string'),
        new OA\Property(property: 'requisitos', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'beneficios', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'data_publicacao', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'VagaEmpresa',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/VagaDados'),
        new OA\Schema(properties: [
            new OA\Property(property: 'empresa_id', type: 'integer'),
            new OA\Property(property: 'status', type: 'string', enum: EmpresaContrato::STATUS_VAGA),
            new OA\Property(property: 'publicada', description: 'Visível na vitrine: vaga ativa, curso ativo e convênio vigente.', type: 'boolean'),
            new OA\Property(property: 'candidaturas', type: 'object', properties: [
                new OA\Property(property: 'total', type: 'integer'),
                new OA\Property(property: 'em_analise', type: 'integer'),
                new OA\Property(property: 'aprovados', type: 'integer'),
                new OA\Property(property: 'reprovados', type: 'integer'),
            ]),
        ], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'VagaPublica',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/VagaDados'),
        new OA\Schema(properties: [
            new OA\Property(property: 'empresa', description: 'Nome fantasia, ou razão social quando ausente.', type: 'string'),
            new OA\Property(property: 'status', type: 'string', enum: [StatusVaga::ATIVA->value]),
            new OA\Property(property: 'inscricoes_abertas', type: 'boolean', enum: [true]),
        ], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'VagaEmpresaResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/VagaEmpresa')], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'VagaPublicaResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/VagaPublica')], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'VagasEmpresaResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', allOf: [
            new OA\Schema(ref: '#/components/schemas/EmpresaApiPagina'),
            new OA\Schema(ref: '#/components/schemas/EmpresaApiIntervalo'),
            new OA\Schema(properties: [
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/VagaEmpresa')),
                new OA\Property(property: 'metricas', description: 'Totais das vagas da empresa antes dos filtros.', type: 'object', properties: [
                    new OA\Property(property: 'vagas_ativas', type: 'integer'),
                    new OA\Property(property: 'candidatos_totais', type: 'integer'),
                    new OA\Property(property: 'em_analise', type: 'integer'),
                    new OA\Property(property: 'aprovados', type: 'integer'),
                    new OA\Property(property: 'reprovados', type: 'integer'),
                ]),
                new OA\Property(property: 'areas', type: 'array', items: new OA\Items(type: 'string')),
                new OA\Property(property: 'cadastro_vinculado', type: 'boolean'),
                new OA\Property(property: 'pode_publicar', type: 'boolean'),
            ], type: 'object'),
        ])], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'VagasPublicasResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', allOf: [
            new OA\Schema(ref: '#/components/schemas/EmpresaApiPagina'),
            new OA\Schema(properties: [new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/VagaPublica'))], type: 'object'),
        ])], type: 'object'),
    ]
)]
class VagaSchemas {}
