<?php

namespace Database\Factories;

use App\Models\Aluno;
use App\Models\Turma;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Aluno> */
class AlunoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'usuario_id' => User::factory(),
            'turma_id' => Turma::factory(),
            'matricula' => fn (array $dados): string => User::query()->findOrFail($dados['usuario_id'])->matricula,
            'cpf' => fake()->unique()->numerify('###########'),
            'telefone' => fake()->numerify('339########'),
        ];
    }
}
