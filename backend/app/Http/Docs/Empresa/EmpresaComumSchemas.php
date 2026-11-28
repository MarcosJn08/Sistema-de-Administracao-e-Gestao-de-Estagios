<?php

namespace App\Http\Docs\Empresa;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'EmpresaApiSucesso',
    required: ['success', 'message', 'data', 'errors'],
    properties: [
        new OA\Property(property: 'success', type: 'boolean', enum: [true]),
        new OA\Property(property: 'message', type: 'string', example: 'Operação realizada com sucesso.'),
        new OA\Property(property: 'errors', type: 'array', items: new OA\Items(type: 'string'), maxItems: 0, example: []),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'EmpresaApiPagina',
    required: ['items', 'pagina', 'paginas', 'total'],
    properties: [
        new OA\Property(property: 'pagina', type: 'integer', minimum: 1),
        new OA\Property(property: 'paginas', type: 'integer', minimum: 1),
        new OA\Property(property: 'total', type: 'integer', minimum: 0),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'EmpresaApiIntervalo',
    required: ['de', 'ate'],
    properties: [
        new OA\Property(property: 'de', description: 'Posição do primeiro item ou zero se a página estiver vazia.', type: 'integer', minimum: 0),
        new OA\Property(property: 'ate', description: 'Posição do último item ou zero se a página estiver vazia.', type: 'integer', minimum: 0),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'CursosCatalogoResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(
            properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(
                    required: ['id', 'nome'],
                    properties: [
                        new OA\Property(property: 'id', type: 'integer', example: 1),
                        new OA\Property(property: 'nome', type: 'string', example: 'Sistemas de Informação'),
                    ],
                    type: 'object'
                )),
            ],
            type: 'object'
        ),
    ]
)]
class EmpresaComumSchemas {}
