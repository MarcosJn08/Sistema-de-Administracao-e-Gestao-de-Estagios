<?php

namespace Tests\Feature;

use App\Enums\StatusConvenio;
use App\Enums\StatusCurso;
use App\Enums\StatusEstagio;
use App\Enums\StatusVaga;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\SupervisorEmpresa;
use App\Models\Vaga;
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
                'vagas_abertas' => 0,
            ],
            'errors' => [],
        ]);
    }

    public function test_estatisticas_ficam_em_cache_por_trinta_minutos(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));
        $contadoresZerados = ['estagios_vigentes' => 0, 'empresas_conveniadas_ativas' => 0, 'vagas_abertas' => 0];

        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data', $contadoresZerados);

        $vaga = Vaga::factory()->publicada()->create();
        $supervisor = SupervisorEmpresa::factory()->for($vaga->empresa, 'empresa')->create();

        Estagio::factory()->for($supervisor, 'supervisor')->create(['status' => StatusEstagio::EM_ANDAMENTO]);

        $this->travel(1799)->seconds();
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data', $contadoresZerados);

        $this->travel(1)->second();
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data', [
            'estagios_vigentes' => 1,
            'empresas_conveniadas_ativas' => 1,
            'vagas_abertas' => 1,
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

    public function test_vagas_recentes_publicas_listam_as_seis_vagas_abertas_mais_recentes(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));

        $idsPorDiasDesdePublicacao = [];
        foreach ([6, 2, 7, 4, 1, 5, 3] as $dias) {
            $vaga = Vaga::factory()->publicada()->create(['data_publicacao' => now()->subDays($dias)]);
            $idsPorDiasDesdePublicacao[$dias] = $vaga->id;
        }
        ksort($idsPorDiasDesdePublicacao);

        Vaga::factory()->publicada()->comStatus(StatusVaga::ENCERRADA)->create();
        Vaga::factory()->publicada()->for(Curso::factory()->state(['status' => StatusCurso::INATIVO]), 'curso')->create();
        $convenioVencido = Convenio::factory()->vencido()->create();
        Vaga::factory()->comStatus(StatusVaga::ATIVA)->for($convenioVencido->empresa, 'empresa')->create();

        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data.vagas_abertas', 7);

        $this->getJson('/api/public/vagas-recentes')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.*.id', array_slice($idsPorDiasDesdePublicacao, 0, 6))
            ->assertJsonPath('data.*.inscricoes_abertas', array_fill(0, 6, true));
    }

    public function test_vagas_recentes_ficam_em_cache_por_trinta_minutos_no_banco(): void
    {
        config([
            'cache.default' => 'database',
            'cache.stores.database.connection' => 'sqlite',
            'cache.stores.database.table' => 'cache',
        ]);
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));

        $vazia = $this->getJson('/api/public/vagas-recentes')->assertOk();
        $this->assertSame([], json_decode($vazia->getContent(), flags: JSON_THROW_ON_ERROR)->data);
        $this->assertDatabaseCount('cache', 1);

        $vaga = Vaga::factory()->publicada()->create();

        $this->travel(1799)->seconds();
        $this->getJson('/api/public/vagas-recentes')->assertOk()->assertJsonPath('data', []);

        $this->travel(1)->second();
        $primeira = $this->getJson('/api/public/vagas-recentes')->assertOk()->assertJsonPath('data.*.id', [$vaga->id]);

        $vaga->update(['titulo' => 'Título alterado após a primeira consulta']);

        $this->getJson('/api/public/vagas-recentes')->assertOk()->assertExactJson($primeira->json());
    }
}
