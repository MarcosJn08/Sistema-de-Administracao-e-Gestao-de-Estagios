<?php

namespace Database\Factories;

use App\Enums\StatusCandidatura;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Turma;
use App\Models\Vaga;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Candidatura> */
class CandidaturaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vaga_id' => Vaga::factory()->publicada(),
            'aluno_id' => function (array $dados): int {
                $vaga = Vaga::query()->findOrFail($dados['vaga_id']);

                return Aluno::factory()->create([
                    'turma_id' => Turma::factory()->state(['curso_id' => $vaga->curso_id]),
                ])->id;
            },
            'status' => StatusCandidatura::EM_ANALISE,
            'carta_apresentacao' => 'Tenho interesse em aplicar os conhecimentos do curso nesta vaga de estágio.',
            'curriculo_path' => 'curriculos/'.Str::uuid().'.pdf',
            'data_candidatura' => now(),
        ];
    }

    public function comStatus(StatusCandidatura $status): static
    {
        return $this->state(['status' => $status]);
    }
}
