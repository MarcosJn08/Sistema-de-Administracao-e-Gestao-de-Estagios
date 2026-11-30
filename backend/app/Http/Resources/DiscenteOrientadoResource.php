<?php

namespace App\Http\Resources;

use App\Enums\StatusDocumento;
use App\Models\Documento;
use App\Models\Estagio;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiscenteOrientadoResource extends JsonResource
{
    public static function agrupar(Collection $estagios): array
    {
        return $estagios->groupBy('aluno_id')->values()->map(fn (Collection $vinculos) => new static($vinculos))->all();
    }

    public function toArray(Request $request): array
    {
        $aluno = $this->resource->first()->aluno;
        $turma = $aluno->turma;
        $curso = $turma?->curso;

        return [
            'id' => $aluno->id,
            'nome' => $aluno->usuario->nome ?? $aluno->usuario->name,
            'email' => $aluno->usuario->email,
            'matricula' => $aluno->matricula,
            'curso' => $curso?->nome,
            'semestre' => $turma?->semestre,
            'carga_horaria_exigida' => $curso ? $aluno->cargaHorariaExigida() : null,
            'horas_curriculares' => $aluno->carga_horaria_cumprida,
            'horas_projetos_homologadas' => $aluno->horasProjetosHomologadas(),
            'estagios' => $this->resource->map(fn (Estagio $estagio) => [
                'id' => $estagio->id,
                'status' => $estagio->status->value,
                'homologado_em' => $estagio->homologado_em?->toIso8601String(),
                'certidao_disponivel' => $estagio->conclusaoHomologada(),
                'motivo_encerramento' => $estagio->motivo_encerramento,
                'empresa' => $estagio->empresa->razao_social,
                'supervisor' => $estagio->supervisor?->nome,
                'data_inicio' => $estagio->data_inicio?->toDateString(),
                'data_termino' => $estagio->data_termino?->toDateString(),
                'horas_cumpridas' => $estagio->horasCumpridas(),
                'horas_registradas' => $estagio->horasRegistradas(),
                'documentos' => $estagio->documentos->map(fn (Documento $documento) => [
                    'id' => $documento->id,
                    'tipo' => $documento->tipo->value,
                    'status' => $documento->status->value,
                    'data_envio' => $documento->created_at?->toDateString(),
                    'observacoes' => $documento->observacoes,
                    'tem_arquivo' => (bool) $documento->arquivo_path,
                    'tem_arquivo_orientador' => (bool) $documento->arquivo_orientador_path,
                    'pode_avaliar' => (! $estagio->estaFinalizado() || str_starts_with($documento->tipo->value, 'AVALIACAO_'))
                        && ($documento->status === (in_array($documento->tipo->value, ['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO'], true)
                            ? StatusDocumento::AGUARDANDO_ORIENTADOR : StatusDocumento::EM_ANALISE)
                            || ($documento->status === StatusDocumento::NECESSITA_AJUSTES && $documento->etapa === 'orientador'))
                        && (bool) $documento->arquivo_path,
                ])->all(),
            ])->values()->all(),
        ];
    }
}
