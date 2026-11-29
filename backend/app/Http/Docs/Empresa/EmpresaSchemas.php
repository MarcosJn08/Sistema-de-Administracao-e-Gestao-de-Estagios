<?php

namespace App\Http\Docs\Empresa;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'EmpresaDadosRequest',
    properties: [
        new OA\Property(property: 'nome_fantasia', type: 'string', maxLength: 120, nullable: true, example: 'Empresa Demo'),
        new OA\Property(property: 'ramo_atividade', type: 'string', maxLength: 120, minLength: 2, example: 'Desenvolvimento de software'),
        new OA\Property(property: 'representante_legal', description: 'Apenas para pessoa jurídica.', type: 'string', maxLength: 120, minLength: 3),
        new OA\Property(property: 'cpf_representante', description: 'CPF válido. Apenas para pessoa jurídica.', type: 'string'),
        new OA\Property(property: 'telefone', description: 'DDD + telefone: 10 ou 11 dígitos. Aceita máscara.', type: 'string', example: '33999990000'),
        new OA\Property(property: 'endereco', type: 'string', maxLength: 255, minLength: 5, example: 'Rua de Demonstração, 100'),
        new OA\Property(property: 'cidade', type: 'string', maxLength: 100, minLength: 2, example: 'Almenara'),
        new OA\Property(property: 'estado', description: 'Sigla da UF.', type: 'string', maxLength: 2, minLength: 2, example: 'MG'),
        new OA\Property(property: 'cep', description: 'Oito dígitos. Aceita máscara.', type: 'string', example: '39900000'),
        new OA\Property(property: 'numero', type: 'string'),
        new OA\Property(property: 'bairro', type: 'string'),
        new OA\Property(property: 'complemento', type: 'string', nullable: true),
        new OA\Property(property: 'identidade_responsavel', type: 'string'),
        new OA\Property(property: 'cargo_representante', description: 'Obrigatório para PJ.', type: 'string'),
        new OA\Property(property: 'habilitacao', description: 'Obrigatório para PF.', type: 'string'),
        new OA\Property(property: 'conselho_fiscalizacao', description: 'Obrigatório para PF.', type: 'string'),
        new OA\Property(property: 'numero_registro', description: 'Obrigatório para PF.', type: 'string'),
        new OA\Property(property: 'cursos_ofertados', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'limite_estagiarios', type: 'integer', minimum: 1, maximum: 10),
        new OA\Property(property: 'periodo_oferta', type: 'string'),
        new OA\Property(property: 'remuneracao', type: 'boolean'),
        new OA\Property(property: 'alimentacao', type: 'boolean'),
        new OA\Property(property: 'hospedagem', type: 'boolean'),
        new OA\Property(property: 'transporte', type: 'boolean'),
        new OA\Property(property: 'inicio_pretendido', description: 'Hoje ou data futura.', type: 'string', format: 'date'),
        new OA\Property(property: 'fim_pretendido', description: 'Depois do início, no máximo 5 anos.', type: 'string', format: 'date'),
    ],
    type: 'object'
)]
#[OA\Schema(
    schema: 'EmpresaDocumentosUpload',
    required: ['declaracao'],
    properties: [
        new OA\Property(property: 'declaracao', description: 'Confirma a autenticidade dos documentos; envie true (ou 1 no formulário).', type: 'boolean', enum: [true]),
        new OA\Property(property: 'contrato_social', description: 'Apenas para pessoa jurídica.', type: 'string', format: 'binary'),
        new OA\Property(property: 'certidao_receita', description: 'Apenas para pessoa jurídica.', type: 'string', format: 'binary'),
        new OA\Property(property: 'registro_profissional', description: 'Apenas para pessoa física.', type: 'string', format: 'binary'),
        new OA\Property(property: 'solicitacao_assinada', description: 'Solicitação de convênio assinada, em PDF de até 5 MB.', type: 'string', format: 'binary'),
        new OA\Property(property: 'salubridade_assinada', description: 'Termo de salubridade assinado, PDF de até 5 MB.', type: 'string', format: 'binary'),
        new OA\Property(property: 'comprovante_endereco', type: 'string', format: 'binary'),
    ],
    type: 'object',
    description: 'Arquivos PDF, PNG ou JPG/JPEG, até 5 MB por arquivo.'
)]
#[OA\Schema(
    schema: 'EmpresaCadastroRequest',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaDadosRequest'),
        new OA\Schema(ref: '#/components/schemas/EmpresaDocumentosUpload'),
        new OA\Schema(
            required: ['tipo', 'razao_social', 'cnpj_cpf', 'email', 'password', 'ramo_atividade', 'telefone', 'endereco', 'numero', 'bairro', 'cidade', 'estado', 'cep', 'identidade_responsavel', 'inicio_pretendido', 'fim_pretendido', 'solicitacao_assinada', 'salubridade_assinada'],
            properties: [
                new OA\Property(property: 'tipo', type: 'string', enum: ['juridica', 'fisica'], example: 'juridica'),
                new OA\Property(property: 'razao_social', description: 'Razão social da PJ ou nome completo da PF.', type: 'string', maxLength: 120, minLength: 3),
                new OA\Property(property: 'cnpj_cpf', description: 'Documento válido, com ou sem máscara; CNPJ também aceita letras.', type: 'string'),
                new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 254, example: 'empresa.demo@example.com'),
                new OA\Property(property: 'password', description: 'Maiúscula, minúscula e número; até 72 bytes.', type: 'string', format: 'password', minLength: 8, writeOnly: true),
            ],
            type: 'object',
            oneOf: [
                new OA\Schema(required: ['representante_legal', 'cpf_representante', 'cargo_representante'], properties: [new OA\Property(property: 'tipo', type: 'string', enum: ['juridica'])]),
                new OA\Schema(required: ['habilitacao', 'conselho_fiscalizacao', 'numero_registro', 'cursos_ofertados', 'limite_estagiarios', 'periodo_oferta'], properties: [new OA\Property(property: 'tipo', type: 'string', enum: ['fisica'])]),
            ]
        ),
    ]
)]
#[OA\Schema(
    schema: 'EmpresaCadastroResponse',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/EmpresaApiSucesso'),
        new OA\Schema(properties: [new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'tipo', type: 'string', enum: ['juridica', 'fisica']),
            new OA\Property(property: 'razao_social', type: 'string'),
            new OA\Property(property: 'nome_fantasia', type: 'string', nullable: true),
            new OA\Property(property: 'cnpj_cpf', type: 'string'),
            new OA\Property(property: 'ramo_atividade', type: 'string', nullable: true),
            new OA\Property(property: 'representante_legal', type: 'string'),
            new OA\Property(property: 'cpf_representante', description: 'Presente apenas na resposta para a própria conta autenticada.', type: 'string', nullable: true),
            new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
            new OA\Property(property: 'telefone', type: 'string', nullable: true),
            new OA\Property(property: 'endereco', type: 'string'),
            new OA\Property(property: 'cidade', type: 'string', nullable: true),
            new OA\Property(property: 'estado', type: 'string', nullable: true),
            new OA\Property(property: 'cep', type: 'string', nullable: true),
            new OA\Property(property: 'convenio', type: 'object', nullable: true, properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'status', type: 'string', enum: EmpresaContrato::STATUS_CONVENIO),
                new OA\Property(property: 'data_vencimento', type: 'string', format: 'date', nullable: true),
            ]),
            new OA\Property(property: 'criado_em', type: 'string', format: 'date-time', nullable: true),
        ])], type: 'object'),
    ]
)]
class EmpresaSchemas {}
