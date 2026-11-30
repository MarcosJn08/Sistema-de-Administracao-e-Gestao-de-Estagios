<?php

namespace Database\Seeders;

use App\Models\Aluno;
use App\Models\User;
use Illuminate\Database\Seeder;

class AlunoSeeder extends Seeder
{
    public function run(?int $turmaId = null): void
    {
        Aluno::factory()->count(10)->create([
            'usuario_id' => User::factory()->state(['password' => UsuarioSeeder::SENHA_DEMO]),
            ...($turmaId === null ? [] : ['turma_id' => $turmaId]),
        ]);
    }
}
