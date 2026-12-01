<?php

namespace App\Services;

use App\Enums\TipoDocumento;
use App\Models\Aluno;

class PerfilAlunoService
{
    public const CAMPOS = [
        'dados-complementares' => ['naturalidade', 'uf_naturalidade', 'data_nascimento', 'filiacao', 'estado_civil', 'sexo', 'identidade', 'orgao_expedidor', 'serie_modulo_periodo', 'turno'],
        'endereco' => ['logradouro', 'numero', 'bairro', 'cidade', 'uf', 'cep'],
    ];

    public function impedimentoCandidatura(Aluno $aluno): ?string
    {
        foreach ($this->checklist($aluno)['etapas'] as $etapa) {
            if (! $etapa['concluida']) {
                return $etapa['id'] === 'ficha-matricula'
                    ? 'A ficha de matrícula precisa ser aprovada pela direção antes de você se candidatar.'
                    : 'Complete seus dados de matrícula antes de se candidatar.';
            }
        }

        return null;
    }

    public function dadosFicha(Aluno $aluno): array
    {
        $dados = $aluno->dados_perfil ?? [];
        $curso = $aluno->turma?->curso;
        $periodo = trim((string) ($dados['serie_modulo_periodo'] ?? ''));
        $turno = trim((string) ($dados['turno'] ?? ''));

        return array_merge($dados, [
            'tipo_curso' => $curso?->modalidade === 'superior' ? 'Superior' : ($curso?->modalidade ? 'Técnico' : null),
            'serie_modulo_periodo' => $periodo !== '' ? $periodo : (string) ($aluno->turma?->semestre ?? ''),
            'turno' => $turno !== '' ? $turno : ucfirst($aluno->turma?->turno?->value ?? ''),
        ]);
    }

    public function checklist(Aluno $aluno): array
    {
        $dados = $this->dadosFicha($aluno);
        $etapas = [];
        foreach (self::CAMPOS as $id => $campos) {
            $pendentes = array_values(array_filter($campos, fn ($campo) => trim((string) ($dados[$campo] ?? '')) === ''));
            $etapas[] = ['id' => $id, 'concluida' => count($pendentes) === 0, 'pendentes' => $pendentes];
        }
        $ficha = $aluno->hasMany(\App\Models\Documento::class)->whereNull('estagio_id')->where('tipo', TipoDocumento::FICHA_MATRICULA->value)->latest('id')->first();
        $etapas[] = ['id' => 'ficha-matricula', 'concluida' => $ficha?->status === \App\Enums\StatusDocumento::DEFERIDO, 'pendentes' => $ficha?->status === \App\Enums\StatusDocumento::DEFERIDO ? [] : ['ficha_matricula']];
        $concluidas = count(array_filter($etapas, fn ($etapa) => $etapa['concluida']));

        return ['etapas' => $etapas, 'percentual' => (int) round($concluidas / count($etapas) * 100), 'completo' => $concluidas === count($etapas)];
    }
}
