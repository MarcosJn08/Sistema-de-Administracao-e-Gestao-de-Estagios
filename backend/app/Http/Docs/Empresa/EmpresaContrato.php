<?php

namespace App\Http\Docs\Empresa;

use App\Enums\StatusCandidatura;
use App\Enums\StatusConvenio;
use App\Enums\StatusVaga;
use OpenApi\Attributes as OA;

#[OA\Parameter(parameter: 'EmpresaPagina', name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1))]
#[OA\Parameter(parameter: 'EmpresaItensPorPagina', name: 'per_page', in: 'query', description: 'Itens por página.', schema: new OA\Schema(type: 'integer', maximum: 50, minimum: 1))]
#[OA\Parameter(parameter: 'EmpresaBusca', name: 'busca', in: 'query', description: 'Termo para o filtro de busca. Os campos pesquisados dependem da rota.', schema: new OA\Schema(type: 'string', maxLength: 100))]
#[OA\Parameter(parameter: 'VagaId', name: 'vaga', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'ConvenioId', name: 'convenio', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'CandidaturaId', name: 'candidatura', description: 'ID da candidatura, não do aluno.', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'StatusVaga', name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: EmpresaContrato::STATUS_VAGA))]
#[OA\Parameter(parameter: 'StatusConvenio', name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: EmpresaContrato::STATUS_CONVENIO))]
#[OA\Parameter(parameter: 'StatusCandidatura', name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: EmpresaContrato::STATUS_CANDIDATURA))]
class EmpresaContrato
{
    public const STATUS_VAGA = [StatusVaga::RASCUNHO->value, StatusVaga::ATIVA->value, StatusVaga::PAUSADA->value, StatusVaga::ENCERRADA->value];

    public const STATUS_CONVENIO = [StatusConvenio::PENDENTE_ANALISE->value, StatusConvenio::AJUSTES_SOLICITADOS->value, StatusConvenio::ATIVO->value, StatusConvenio::EXPIRADO->value, StatusConvenio::REJEITADO->value];

    public const STATUS_CANDIDATURA = [...self::DECISOES_TRIAGEM, StatusCandidatura::RETIRADA->value];

    public const DECISOES_TRIAGEM = [StatusCandidatura::EM_ANALISE->value, StatusCandidatura::APROVADO->value, StatusCandidatura::REPROVADO->value];
}
