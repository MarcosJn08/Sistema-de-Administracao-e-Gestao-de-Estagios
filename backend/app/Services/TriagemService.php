<?php

namespace App\Services;

use App\Enums\StatusCandidatura;
use App\Models\Candidatura;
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
            $registro = $vaga->candidaturas()->lockForUpdate()->findOrFail($candidatura->id)->setRelation('vaga', $vaga);
            Gate::forUser($usuario)->authorize('update', $registro);
            if ($status === StatusCandidatura::APROVADO && $registro->status !== StatusCandidatura::APROVADO
                && $vaga->candidaturasAprovadas()->count() >= $vaga->quantidade) {
                throw ValidationException::withMessages(['status' => 'Esta vaga já atingiu o limite de candidatos aprovados.']);
            }
            $registro->update(['status' => $status]);

            return $registro->load(self::RELACOES_DETALHES);
        }, attempts: 3);
    }
}
