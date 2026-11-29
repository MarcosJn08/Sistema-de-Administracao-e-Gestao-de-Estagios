<?php

namespace Database\Factories;

use App\Enums\StatusConvenio;
use App\Models\Convenio;
use App\Models\HistoricoConvenio;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HistoricoConvenio> */
class HistoricoConvenioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'convenio_id' => Convenio::factory(),
            'acao' => 'cadastro',
            'status_novo' => StatusConvenio::PENDENTE_ANALISE->value,
        ];
    }
}
