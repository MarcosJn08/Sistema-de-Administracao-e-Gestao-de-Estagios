<?php

namespace App\Http\Docs\Empresa;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Convenio',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'numero_processo', type: 'string', nullable: true),
        new OA\Property(property: 'data_inicio', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'data_vencimento', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'status', description: 'Status efetivo, considerando a data de vigência.', type: 'string', enum: EmpresaContrato::STATUS_CONVENIO),
        new OA\Property(property: 'homologado_por', type: 'integer', nullable: true),
        new OA\Property(property: 'homologado_em', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'submetido_em', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'empresa', type: 'object', properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'razao_social', type: 'string'),
            new OA\Property(property: 'nome_fantasia', type: 'string', nullable: true),
            new OA\Property(property: 'tipo', type: 'string', enum: ['juridica', 'fisica']),
            new OA\Property(property: 'cnpj_cpf', type: 'string'),
            new OA\Property(property: 'representante_legal', type: 'string'),
            new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
            new OA\Property(property: 'telefone', type: 'string', nullable: true),
            new OA\Property(property: 'endereco', type: 'string'),
            new OA\Property(property: 'cidade', type: 'string', nullable: true),
            new OA\Property(property: 'estado', type: 'string', nullable: true),
            new OA\Property(property: 'cep', type: 'string', nullable: true),
            new OA\Property(property: 'ramo_atividade', type: 'string', nullable: true),
        ]),
        new OA\Property(property: 'documentos', description: 'Presente na consulta de detalhes. Caminhos privados não são retornados.', type: 'array', items: new OA\Items(
            properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'tipo', type: 'string', example: 'contrato_social'),
                new OA\Property(property: 'nome', type: 'string', example: 'contrato_social-1.pdf'),
                new OA\Property(property: 'mime', type: 'string', example: 'application/pdf'),
                new OA\Property(property: 'tamanho', description: 'Tamanho em bytes.', type: 'integer'),
                new OA\Property(property: 'enviado_em', type: 'string', format: 'date-time', nullable: true),
            ],
            type: 'object'
        )),
        new OA\Property(property: 'historico', description: 'Presente na consulta de detalhes.', type: 'array', items: new OA\Items(
            properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'acao', type: 'string', example: 'homologacao'),
                new OA\Property(property: 'status_anterior', type: 'string', nullable: true),
                new OA\Property(property: 'status_novo', type: 'string', enum: EmpresaContrato::STATUS_CONVENIO),
                new OA\Property(property: 'itens_pendencia', type: 'array', items: new OA\Items(type: 'string'), nullable: true),
                new OA\Property(property: 'parecer', type: 'string', nullable: true),
                new OA\Property(property: 'dados', description: 'Metadados conforme o tipo da ação.', type: 'object', nullable: true),
                new OA\Property(property: 'documento_id', type: 'integer', nullable: true),
                new OA\Property(property: 'registrado_em', type: 'string', format: 'date-time', nullable: true),
            ],
            type: 'object'
        )),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'ConvenioResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Convenio')], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'ConveniosResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', allOf: [
            new OA\Schema(ref: '#/components/schemas/EmpresaApiPagina'),
            new OA\Schema(ref: '#/components/schemas/EmpresaApiIntervalo'),
            new OA\Schema(properties: [
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/Convenio')),
                new OA\Property(property: 'contadores', description: 'Totais por status efetivo antes dos filtros.', type: 'object', properties: [
                    new OA\Property(property: 'PENDENTE_ANALISE', type: 'integer'),
                    new OA\Property(property: 'AJUSTES_SOLICITADOS', type: 'integer'),
                    new OA\Property(property: 'ATIVO', type: 'integer'),
                    new OA\Property(property: 'EXPIRADO', type: 'integer'),
                    new OA\Property(property: 'REJEITADO', type: 'integer'),
                ]),
            ], type: 'object'),
        ])], type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'ConvenioParecerRequest',
    required: ['parecer'],
    properties: [new OA\Property(property: 'parecer', type: 'string', maxLength: 2000)],
    type: 'object'
)]
class ConvenioSchemas {}
