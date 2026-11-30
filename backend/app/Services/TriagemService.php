<?php

namespace App\Services;

use App\Enums\StatusCandidatura;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Estagio;
use App\Models\User;
use App\Models\Vaga;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TriagemService
{
    public const RELACOES = ['aluno.usuario', 'aluno.turma.curso'];

    public const RELACOES_DETALHES = ['aluno.usuario.perfilAluno', 'aluno.turma.curso', 'anexos'];

    public function consulta(User $usuario, Vaga $vaga, array $filtros): Builder
    {
        Gate::forUser($usuario)->authorize('triagem', [Candidatura::class, $vaga]);

        return $vaga->candidaturas()->getQuery()->with(self::RELACOES)
            ->when(isset($filtros['status']), fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when(isset($filtros['busca']), fn (Builder $q) => $q->whereHas('aluno.usuario', fn (Builder $u) => $u
                ->whereRaw("LOWER(nome) LIKE ? ESCAPE '!'", [VagaService::termoBusca($filtros['busca'])])))
            ->latest('data_candidatura')->latest('id');
    }

    public function atualizar(User $usuario, Candidatura $candidatura, StatusCandidatura $status): Candidatura
    {
        return DB::transaction(function () use ($usuario, $candidatura, $status): Candidatura {
            // Serializa triagens e alterações de quantidade que disputam as mesmas vagas.
            $vaga = Vaga::query()->lockForUpdate()->findOrFail($candidatura->vaga_id);
            Aluno::query()->lockForUpdate()->findOrFail($candidatura->aluno_id);
            $registro = $vaga->candidaturas()->lockForUpdate()->findOrFail($candidatura->id)->setRelation('vaga', $vaga);
            Gate::forUser($usuario)->authorize('update', $registro);
            if ($status === StatusCandidatura::APROVADO && $registro->status !== StatusCandidatura::APROVADO
                && $vaga->candidaturasAprovadas()->count() >= $vaga->quantidade) {
                throw ValidationException::withMessages(['status' => 'Esta vaga já atingiu o limite de candidatos aprovados.']);
            }
            if ($registro->status === StatusCandidatura::RETIRADA) {
                throw ValidationException::withMessages(['status' => 'Esta candidatura foi retirada.']);
            }
            $novaAprovacao = $status === StatusCandidatura::APROVADO && $registro->status !== $status;
            if ($novaAprovacao && Candidatura::comAprovacaoVigente($registro->aluno_id)->whereKeyNot($registro->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'O aluno já foi aprovado em outra vaga.']);
            }
            if ($novaAprovacao) {
                Candidatura::where('aluno_id', $registro->aluno_id)->whereKeyNot($registro->id)
                    ->where('status', StatusCandidatura::EM_ANALISE)->update(['status' => StatusCandidatura::RETIRADA]);
            }
            if ($novaAprovacao || ($registro->status === StatusCandidatura::APROVADO && $registro->status !== $status)) {
                DB::afterCommit(fn () => app(LandingPageService::class)->invalidarCache());
            }
            $registro->update(['status' => $status]);
            if ($status === StatusCandidatura::APROVADO) {
                $estagio = Estagio::query()->firstOrCreate(['candidatura_id' => $registro->id], [
                    'aluno_id' => $registro->aluno_id,
                    'empresa_concedente_id' => $vaga->empresa_id,
                    'curso_id' => $vaga->curso_id,
                    'cargo' => $vaga->titulo,
                    'supervisor_empresa_id' => $vaga->supervisor_empresa_id,
                    'data_inicio' => $vaga->data_inicio_prevista,
                    'data_termino' => $vaga->data_termino_prevista,
                    'carga_horaria_diaria' => $vaga->carga_horaria_diaria,
                    'meta_horas_tce' => $vaga->meta_horas_tce,
                    'modalidade' => $vaga->modalidade_estagio,
                    'carga_horaria_semanal' => $vaga->carga_horaria_semanal,
                    'bolsa_auxilio' => $vaga->bolsa,
                    'status' => \App\Enums\StatusEstagio::RASCUNHO,
                ]);
                if ($estagio->wasRecentlyCreated) {
                    if ($vaga->numero_apolice && $vaga->nome_seguradora) {
                        $estagio->apolice()->create(['numero_apolice' => $vaga->numero_apolice, 'nome_seguradora' => $vaga->nome_seguradora]);
                    }
                    if ($vaga->atividades_principais) {
                        $estagio->plano()->create(['objetivos' => $vaga->atividades_principais, 'atividades_previstas' => $vaga->atividades_principais, 'cronograma' => 'Conforme o período previsto do estágio.']);
                    }
                }
            }

            return $registro->load(self::RELACOES_DETALHES);
        }, attempts: 3);
    }
}
