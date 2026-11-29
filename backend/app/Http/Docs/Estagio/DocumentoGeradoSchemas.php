<?php

namespace App\Http\Docs\Estagio;

use App\Models\DocumentoGerado;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'DocumentoOficialPdf',
    description: 'PDF para download. Os cabeçalhos de verificação não são enviados quando o retorno é o comprovante separado do TCE.',
    headers: [
        new OA\Header(header: 'X-Documento-Registro', description: 'Número de registro da emissão.', schema: new OA\Schema(type: 'string', example: 'SAGE-2026-000001')),
        new OA\Header(header: 'X-Documento-Hash', description: 'Código de consulta no validador.', schema: new OA\Schema(type: 'string', pattern: '^[a-f0-9]{64}$')),
        new OA\Header(header: 'X-Documento-SHA256', description: 'SHA-256 dos bytes do PDF emitido.', schema: new OA\Schema(type: 'string', pattern: '^[a-f0-9]{64}$')),
        new OA\Header(header: 'Link', description: 'URL do validador para o registro.', schema: new OA\Schema(type: 'string')),
    ],
    content: new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary')),
)]
#[OA\Schema(
    schema: 'ValidacaoDocumentoGerado',
    required: ['success', 'message', 'data', 'errors'],
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'message', type: 'string', example: 'Documento localizado no registro de emissões do SAGE.'),
        new OA\Property(property: 'data', required: ['autentico', 'oficial', 'tipo', 'registro', 'discente', 'curso', 'horas_validadas', 'homologado_em', 'emitido_em', 'sha256_pdf'], properties: [
            new OA\Property(property: 'autentico', type: 'boolean', example: true),
            new OA\Property(property: 'oficial', description: 'Falso para minuta de TCE.', type: 'boolean', example: true),
            new OA\Property(property: 'tipo', type: 'string', enum: [DocumentoGerado::CERTIDAO, DocumentoGerado::TCE_MINUTA, DocumentoGerado::TCE_HOMOLOGADO]),
            new OA\Property(property: 'registro', type: 'string', example: 'SAGE-2026-000001'),
            new OA\Property(property: 'discente', type: 'string', nullable: true),
            new OA\Property(property: 'curso', type: 'string', nullable: true),
            new OA\Property(property: 'horas_validadas', description: 'Informada para certidão; nula para TCE.', type: 'string', example: '20.00', nullable: true),
            new OA\Property(property: 'homologado_em', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'emitido_em', type: 'string', format: 'date-time'),
            new OA\Property(property: 'sha256_pdf', type: 'string', pattern: '^[a-f0-9]{64}$'),
        ], type: 'object'),
        new OA\Property(property: 'errors', type: 'array', items: new OA\Items(type: 'string'), example: []),
    ],
    type: 'object',
)]
class DocumentoGeradoSchemas {}
