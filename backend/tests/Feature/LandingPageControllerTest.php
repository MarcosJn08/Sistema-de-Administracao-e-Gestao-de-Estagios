<?php

namespace Tests\Feature;

use App\Enums\StatusConvenio;
use App\Enums\StatusEstagio;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\SupervisorEmpresa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LandingPageControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_estatisticas_publicas_retornam_apenas_os_contadores_filtrados(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));

        $empresasAtivas = EmpresaConcedente::factory()->count(2)->create(['status_convenio' => StatusConvenio::ATIVO]);
        EmpresaConcedente::factory()->create(['status_convenio' => StatusConvenio::EXPIRADO]);
        EmpresaConcedente::factory()->create(['status_convenio' => StatusConvenio::PENDENTE_ANALISE]);

        $supervisor = SupervisorEmpresa::factory()->for($empresasAtivas->first(), 'empresa')->create();
        $estagios = Estagio::factory()->for($supervisor, 'supervisor')->state([
            'status' => StatusEstagio::EM_ANDAMENTO,
            'data_inicio' => today()->subDay(),
            'data_termino' => today()->addDay(),
        ]);

        $estagios->create();
        $estagios->create(['data_inicio' => today()]);
        $estagios->create(['data_termino' => today()]);
        $estagios->create(['data_inicio' => today()->addDay(), 'data_termino' => today()->addDays(2)]);
        $estagios->create(['data_inicio' => today()->subDays(2), 'data_termino' => today()->subDay()]);
        $estagios->create(['status' => StatusEstagio::CONCLUIDO]);
        $estagios->create(['status' => StatusEstagio::RASCUNHO]);

        $this->getJson('/api/public/estatisticas')->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Estatísticas consultadas com sucesso.',
            'data' => [
                'estagios_vigentes' => 3,
                'empresas_conveniadas_ativas' => 2,
            ],
            'errors' => [],
        ]);
    }

    public function test_estatisticas_ficam_em_cache_por_trinta_minutos(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));
        $contadoresZerados = ['estagios_vigentes' => 0, 'empresas_conveniadas_ativas' => 0];

        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data', $contadoresZerados);

        $empresa = EmpresaConcedente::factory()->create(['status_convenio' => StatusConvenio::ATIVO]);
        $supervisor = SupervisorEmpresa::factory()->for($empresa, 'empresa')->create();

        Estagio::factory()->for($supervisor, 'supervisor')->create(['status' => StatusEstagio::EM_ANDAMENTO]);

        $this->travel(1799)->seconds();
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data', $contadoresZerados);

        $this->travel(1)->second();
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data', [
            'estagios_vigentes' => 1,
            'empresas_conveniadas_ativas' => 1,
        ]);
    }

    public function test_estatisticas_consideram_a_nova_data_na_virada_do_dia(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 23:59:00'));
        Estagio::factory()->create(['status' => StatusEstagio::EM_ANDAMENTO, 'data_termino' => today()]);

        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data.estagios_vigentes', 1);

        $this->travel(1)->minute();
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data.estagios_vigentes', 0);
    }
}
