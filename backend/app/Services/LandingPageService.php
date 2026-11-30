<?php

namespace App\Services;

use App\Enums\StatusConvenio;
use App\Enums\StatusEstagio;
use App\Http\Resources\VagaPublicaResource;
use App\Models\Convenio;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\Vaga;
use Illuminate\Support\Facades\Cache;

class LandingPageService
{
    private const CACHE_TTL = 30 * 60;

    public function estatisticas(): array
    {
        $hoje = today()->toDateString();

        return Cache::remember($this->chaveEstatisticas($hoje), self::CACHE_TTL, static function () use ($hoje): array {
            return [
                'estagios_vigentes' => Estagio::query()
                    ->where('status', StatusEstagio::EM_ANDAMENTO)
                    ->whereDate('data_inicio', '<=', $hoje)
                    ->whereDate('data_termino', '>=', $hoje)
                    ->count(),
                'empresas_conveniadas_ativas' => EmpresaConcedente::query()
                    ->where('status_convenio', StatusConvenio::ATIVO)
                    ->count(),
                'vagas_abertas' => Vaga::query()->publicadas()->count(),
            ];
        });
    }

    public function vagasRecentes(): array
    {
        return Cache::remember($this->chaveVagasRecentes(), self::CACHE_TTL, static function (): array {
            $vagas = Vaga::query()
                ->publicadas()
                ->withCount('candidaturasAprovadas as aprovados_count')->with(['empresa', 'curso'])
                ->latest('data_publicacao')
                ->latest('id')
                ->limit(6)
                ->get();

            return VagaPublicaResource::collection($vagas)->resolve();
        });
    }

    public function invalidarCache(): void
    {
        Cache::forget($this->chaveEstatisticas(today()->toDateString()));
        Cache::forget($this->chaveVagasRecentes());
    }

    private function chaveEstatisticas(string $hoje): string
    {
        return 'landing-page.estatisticas.'.$hoje.'.'.Convenio::hoje()->toDateString();
    }

    private function chaveVagasRecentes(): string
    {
        return 'landing-page.vagas-recentes.v2.'.Convenio::hoje()->toDateString();
    }
}
