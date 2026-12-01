<?php

namespace App\Services;

use App\Enums\StatusEstagio;
use App\Models\Estagio;
use App\Models\User;

class DocumentosEstagio
{
    public const NOMES = [
        'PLANO_ATIVIDADES' => 'Plano de Estágio',
        'TCE' => 'Termo de Compromisso de Estágio Obrigatório',
        'AVALIACAO_ALUNO' => 'Avaliação de Estágio pelo Estagiário',
        'AVALIACAO_EMPRESA' => 'Avaliação de Estágio pela Entidade Concedente',
        'RELATORIO_ESTAGIO' => 'Relatório de Estágio Supervisionado',
        'CONTROLE_FREQUENCIA' => 'Controle de Frequência',
    ];

    public function avaliacaoEmpresaLiberada(Estagio $estagio): bool
    {
        return $estagio->status === StatusEstagio::EM_ANDAMENTO
            && $estagio->meta_horas_tce !== null && $estagio->horasCumpridas() >= (float) $estagio->meta_horas_tce;
    }

    public function podeEditar(User $usuario, Estagio $estagio, string $tipo): bool
    {
        if ($tipo === 'CONTROLE_FREQUENCIA') return false;
        if ($tipo === 'AVALIACAO_EMPRESA') {
            return $usuario->temPerfil('EMPRESA') && $this->avaliacaoEmpresaLiberada($estagio);
        }

        if (! $usuario->temPerfil('ALUNO')) {
            return false;
        }

        if ($tipo === 'AVALIACAO_ALUNO') {
            return $estagio->status !== \App\Enums\StatusEstagio::CANCELADO_DESVIO_FUNCAO
                && $estagio->meta_horas_tce !== null
                && $estagio->horasCumpridas() >= (float) $estagio->meta_horas_tce;
        }

        if ($tipo === 'RELATORIO_ESTAGIO') {
            return $estagio->status === \App\Enums\StatusEstagio::EM_ANDAMENTO
                && $estagio->meta_horas_tce !== null && $estagio->horasCumpridas() >= (float) $estagio->meta_horas_tce;
        }

        return ! $estagio->estaFinalizado();
    }

    public function campos(Estagio $estagio, string $tipo): array
    {
        $aluno = $estagio->aluno;
        $perfil = $aluno->dados_perfil ?? [];
        $empresa = $estagio->empresa;
        $cadastroEmpresa = $empresa->dados_documentais ?? [];
        $vaga = $estagio->candidatura?->vaga;
        $supervisor = $estagio->supervisor;
        $dados = [
            'Estagiário' => $aluno->usuario?->nome,
            'Curso' => $estagio->curso?->nome ?? $aluno->turma?->curso?->nome ?? $aluno->curso_nome,
        ];
        $estagioDados = [
            'Empresa concedente' => $empresa->razao_social,
            'Início' => $estagio->data_inicio?->format('d/m/Y'),
            'Término' => $estagio->data_termino?->format('d/m/Y'),
            'Supervisor' => $supervisor?->nome,
            'Orientador' => $estagio->orientador?->usuario?->nome,
            'Atividades principais' => $estagio->plano?->atividades_previstas ?? $vaga?->atividades_principais,
        ];
        $contrato = $estagioDados + [
            'Número da apólice' => $estagio->apolice?->numero_apolice,
            'Seguradora' => $estagio->apolice?->nome_seguradora,
            'Nome fantasia da concedente' => $empresa->nome_fantasia,
            'CNPJ da concedente' => $empresa->cnpj,
            'Endereço da concedente' => $empresa->endereco_completo,
            'Número da concedente' => $empresa->numero,
            'Complemento da concedente' => $cadastroEmpresa['complemento'] ?? null,
            'Bairro da concedente' => $empresa->bairro,
            'Cidade da concedente' => $empresa->cidade, 'UF da concedente' => $empresa->uf ?? $empresa->estado, 'CEP da concedente' => $empresa->cep,
            'Telefone da concedente' => $empresa->telefone,
            'E-mail da concedente' => $empresa->email ?: $empresa->user?->email,
            'Responsável legal da concedente' => $empresa->representante_legal,
            'CPF do responsável legal' => $empresa->cpf_representante,
            'Identidade do responsável legal' => $cadastroEmpresa['identidade_responsavel'] ?? null,
            'Jornada de estágio' => $estagio->carga_horaria_diaria ? $estagio->carga_horaria_diaria.' h/dia' : null,
            'Horários de trabalho' => $vaga?->horario, 'Horas semanais' => $estagio->carga_horaria_semanal,
        ];
        $academico = [
            'Situação acadêmica' => !empty($perfil['integralizou']) ? 'ICHC' : ($perfil['serie_modulo_periodo'] ?? null),
        ];
        $dados += match ($tipo) {
            'PLANO_ATIVIDADES' => $contrato + [
                'Fax (se aplicável)' => $empresa->fax, 'Responsável pela concedente' => $empresa->representante_legal,
                'CPF do responsável legal' => $empresa->cpf_representante,
                'Identidade do responsável legal' => $cadastroEmpresa['identidade_responsavel'] ?? null,
                'Cargo do responsável' => $empresa->cargo_representante, 'E-mail de contato' => $empresa->email ?: $empresa->user?->email,
                'Setor ou unidade' => null, 'Habilitação do supervisor' => $supervisor?->formacao,
            ],
            'TCE' => $contrato + [
                'Instituição de ensino' => 'Instituto Federal do Norte de Minas Gerais — Campus Almenara',
                'Endereço da instituição' => 'Rodovia BR 367, km 111, Zona Rural',
                'Município e UF da instituição' => 'Almenara — MG',
                'CEP da instituição' => '39900-000',
                'Telefone da instituição' => '(38) 3201-3090',

                'RG' => $perfil['identidade'] ?? null, 'CPF' => $aluno->cpf,
                'Nascimento' => $perfil['data_nascimento'] ?? null,
                'Endereço residencial' => $perfil['logradouro'] ?? null,
                'Número residencial' => $perfil['numero'] ?? null, 'Complemento (se aplicável)' => $perfil['complemento'] ?? null,
                'Bairro' => $perfil['bairro'] ?? null, 'Cidade' => $perfil['cidade'] ?? null,
                'UF' => $perfil['uf'] ?? null, 'CEP' => $perfil['cep'] ?? null, 'Telefone' => $aluno->telefone,
                'Turma' => $aluno->turma?->nome, 'CNPJ da concedente' => $empresa->cnpj,
                'Nome fantasia da concedente' => $empresa->nome_fantasia,
                'Responsável legal da concedente' => $empresa->representante_legal,
                'CPF do responsável legal' => $empresa->cpf_representante,
                'Identidade do responsável legal' => $cadastroEmpresa['identidade_responsavel'] ?? null,
                'Número da concedente' => $empresa->numero, 'Bairro da concedente' => $empresa->bairro,
                'Registro da concedente' => $empresa->numero_registro, 'Conselho de fiscalização' => $empresa->conselho_fiscalizacao,
                'Remuneração' => $estagio->bolsa_auxilio === null ? null : ((float) $estagio->bolsa_auxilio > 0 ? 'Sim' : 'Não'),
                'Valor da remuneração' => $estagio->bolsa_auxilio, 'Valor por extenso (se aplicável)' => null,
                'Auxílio-transporte' => null, 'Valor do auxílio (se aplicável)' => null,
                'Cargo do supervisor' => $supervisor?->cargo, 'Data de assinatura' => null,
                'Responsável legal do aluno (se aplicável)' => null, 'RG e órgão emissor do responsável (se aplicável)' => null,
            ],
            'AVALIACAO_ALUNO' => $academico + $estagioDados + [
                'CNPJ da concedente' => $empresa->cnpj,
                'Cidade da concedente' => $empresa->cidade,
                'UF da concedente' => $empresa->uf ?: $empresa->estado,
            ] + array_fill_keys([
                'Supervisão da concedente', 'Orientação do IFNMG', 'Aspectos positivos', 'Aspectos negativos',
                'Participou de cursos?', 'Cursos realizados (se aplicável)', 'Disciplinas que contribuíram',
                'Os conhecimentos adquiridos foram suficientes?', 'Conteúdos a acrescentar', ...self::PERCENTUAIS,
            ], null),
            'AVALIACAO_EMPRESA' => $academico + $estagioDados + [
                'CNPJ da concedente' => $empresa->cnpj,
                'Cidade da concedente' => $empresa->cidade, 'UF da concedente' => $empresa->uf ?? $empresa->estado,
                'Carga horária cumprida' => $estagio->horasCumpridas(),
            ] + array_fill_keys([
                'Iniciativa', 'Interesse pela empresa',
                'Interesse técnico', 'Organização', 'Pontualidade', 'Zelo pelo ambiente', 'Relacionamento com funcionários',
                'Relacionamento com supervisor', 'Conhecimentos gerais', 'Conhecimentos técnicos',
                'Assimilação de novos conhecimentos', 'Observações do supervisor',
            ], null),
            'RELATORIO_ESTAGIO' => $estagioDados + [
                'Turma' => $aluno->turma?->nome,
                'Carga horária realizada' => $estagio->horasRegistradas(),
                'Endereço da empresa' => $empresa->endereco_completo,
            ] + array_fill_keys([
                'Introdução', 'Histórico da empresa', 'Número aproximado de funcionários',
                'Ramo de atividade', 'Principais produtos ou serviços', 'Missão da empresa',
                'Visão da empresa', 'Valores da empresa',
                'Atividades desenvolvidas no estágio', 'Considerações finais',
                'Cronograma de estágio', 'Anexos (descrição opcional)',
            ], null),
        };

        return $dados;
    }

    public const CAMPOS_CONCEDENTE = [
        'Cidade da concedente',
        'UF da concedente',
        'CEP da concedente',
        'Telefone da concedente',
        'E-mail da concedente',
        'Complemento da concedente',
        'Nome fantasia da concedente',
        'Responsável legal da concedente',
        'CPF do responsável legal',
        'Identidade do responsável legal',
        'Fax (se aplicável)',
        'Cargo do responsável',
        'E-mail de contato',
        'Número da concedente',
        'Bairro da concedente',
        'Registro da concedente',
        'Conselho de fiscalização',
        'Empresa concedente',
        'Responsável pela concedente',
        'Endereço da concedente',
        'CNPJ da concedente',
    ];

    public const PERCENTUAIS = [
        'Dedicação pessoal (%)', 'Aprendizagem (%)', 'Relacionamento com funcionários (%)',
        'Relacionamento com supervisor (%)', 'Relacionamento com orientador (%)',
        'Atendimento da concedente (%)', 'Avaliação do curso (%)',
    ];

    public function opcoes(string $campo): array
    {
        return match ($campo) {
            'Iniciativa', 'Interesse pela empresa', 'Interesse técnico', 'Organização', 'Pontualidade', 'Zelo pelo ambiente',
            'Relacionamento com funcionários', 'Relacionamento com supervisor', 'Conhecimentos gerais',
            'Conhecimentos técnicos', 'Assimilação de novos conhecimentos' => ['Atendeu às expectativas', 'Não atendeu às expectativas'],
            'Supervisão da concedente', 'Orientação do IFNMG' => ['Ótima', 'Boa', 'Regular', 'Péssima'],
            'Participou de cursos?', 'Os conhecimentos adquiridos foram suficientes?', 'Remuneração', 'Auxílio-transporte' => ['Sim', 'Não'],
            default => [],
        };
    }
}
