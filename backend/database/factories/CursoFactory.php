<?php

namespace Database\Factories;

use App\Enums\StatusCurso;
use App\Models\Curso;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Curso> */
class CursoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nome' => 'Curso de teste '.fake()->unique()->bothify('??-####'),
            'codigo' => fake()->unique()->bothify('CUR-####??'),
            'carga_horaria_estagio' => 400,
            'status' => StatusCurso::ATIVO,
        ];
    }
}
