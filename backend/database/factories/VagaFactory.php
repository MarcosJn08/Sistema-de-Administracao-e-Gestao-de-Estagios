<?php

namespace Database\Factories;

use App\Enums\StatusConvenio;
use App\Enums\StatusVaga;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\EmpresaConcedente;
use App\Models\Vaga;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vaga> */
class VagaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'empresa_id' => EmpresaConcedente::factory(),
            'curso_id' => Curso::factory(),
            'titulo' => 'Estágio em '.fake()->jobTitle(),
            'area' => 'Tecnologia',
            'modalidade' => 'hibrido',
            'tipo_estagio' => 'nao_obrigatorio',
            'localizacao' => 'Almenara - MG',
            'bolsa' => '900.00',
            'carga_horaria_semanal' => 20,
            'horario' => '14h às 18h',
            'quantidade' => 2,
            'descricao' => 'Apoio à equipe técnica em atividades supervisionadas.',
            'requisitos' => ['Lógica de programação'],
            'beneficios' => ['Auxílio-transporte'],
            'status' => StatusVaga::RASCUNHO,
        ];
    }

    public function comStatus(StatusVaga $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'data_publicacao' => $status === StatusVaga::RASCUNHO ? null : now(),
        ]);
    }

    public function publicada(): static
    {
        return $this->comStatus(StatusVaga::ATIVA)->state([
            'empresa_id' => EmpresaConcedente::factory()
                ->state(['status_convenio' => StatusConvenio::ATIVO])
                ->has(Convenio::factory()->vigente(), 'convenio'),
        ]);
    }
}
