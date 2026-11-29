<?php

namespace Database\Factories;

use App\Enums\StatusConvenio;
use App\Models\Convenio;
use App\Models\EmpresaConcedente;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Convenio> */
class ConvenioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'empresa_id' => EmpresaConcedente::factory(),
            'status' => StatusConvenio::PENDENTE_ANALISE,
        ];
    }

    public function vigente(): static
    {
        return $this->homologado(false);
    }

    public function vencido(): static
    {
        return $this->homologado(true);
    }

    private function homologado(bool $vencido): static
    {
        return $this->state(function () use ($vencido): array {
            $hoje = Convenio::hoje();
            $inicio = $vencido ? $hoje->subYearsNoOverflow(5)->subDays(2) : $hoje;

            return [
                'empresa_id' => EmpresaConcedente::factory()->state(['status_convenio' => StatusConvenio::ATIVO]),
                'status' => StatusConvenio::ATIVO,
                'data_inicio' => $inicio,
                'data_vencimento' => $inicio->addYearsNoOverflow(5),
                'homologado_por' => User::factory()->diretor(),
                'homologado_em' => $vencido ? $inicio : now(),
            ];
        });
    }
}
