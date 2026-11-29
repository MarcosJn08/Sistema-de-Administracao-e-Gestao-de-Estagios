<?php

namespace Database\Factories;

use App\Enums\StatusConvenio;
use App\Models\EmpresaConcedente;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmpresaConcedente> */
class EmpresaConcedenteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->empresa(),
            'cnpj' => fn (array $dados): string => User::query()->findOrFail($dados['user_id'])->cnpj,
            'tipo' => 'juridica',
            'razao_social' => fake()->company(),
            'endereco_completo' => fake()->streetAddress(),
            'representante_legal' => fake()->name(),
            'status_convenio' => StatusConvenio::PENDENTE_ANALISE,
        ];
    }
}
