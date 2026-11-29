<?php

namespace App\Services;

use App\Enums\StatusConvenio;
use App\Enums\StatusEstagio;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use Illuminate\Support\Facades\Cache;

class LandingPageService
{
    public function estatisticas(): array
    {
        $hoje = today()->toDateString();

        return Cache::remember('landing-page.estatisticas.'.$hoje, 30 * 60, static function () use ($hoje): array {
            return [
                'estagios_vigentes' => Estagio::query()
                    ->where('status', StatusEstagio::EM_ANDAMENTO)
                    ->whereDate('data_inicio', '<=', $hoje)
                    ->whereDate('data_termino', '>=', $hoje)
                    ->count(),
                'empresas_conveniadas_ativas' => EmpresaConcedente::query()
                    ->where('status_convenio', StatusConvenio::ATIVO)
                    ->count(),
            ];
        });
    }
}
