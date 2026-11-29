<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusCandidatura;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class LimiteAprovacaoTest extends CasoEmpresa
{
    public static function statusQueNaoOcupamVaga(): iterable
    {
        yield 'em análise' => [StatusCandidatura::EM_ANALISE];
        yield 'reprovado' => [StatusCandidatura::REPROVADO];
    }

    #[DataProvider('statusQueNaoOcupamVaga')]
    public function test_bloqueia_nova_aprovacao_acima_do_limite_e_libera_ao_reverter_decisao(StatusCandidatura $status): void
    {
        Storage::fake('local');
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso, dados: ['quantidade' => 1]);
        $primeiro = $this->candidatura($vaga, $this->aluno($curso));
        $segundo = $this->candidatura($vaga, $this->aluno($curso), $status);
        $this->autenticar($empresa->user);
        $url = fn (int $id) => "/api/empresa/candidaturas/{$id}/status";

        $this->patchJson($url($primeiro->id), ['status' => 'aprovado'])->assertOk();
        $this->patchJson($url($primeiro->id), ['status' => 'aprovado'])->assertOk();
        $this->patchJson($url($segundo->id), ['status' => 'aprovado'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame($status, $segundo->fresh()->status);
        $this->getJson("/api/empresa/vagas/{$vaga->id}/candidatos")->assertOk()->assertJsonPath('data.metricas.aprovado', 1);

        $this->patchJson($url($primeiro->id), ['status' => $status->value])->assertOk();
        $this->patchJson($url($segundo->id), ['status' => 'aprovado'])->assertOk()->assertJsonPath('data.status', 'aprovado');
        $this->assertSame(1, $vaga->candidaturasAprovadas()->count());
    }

    public function test_quantidade_nao_pode_ser_reduzida_abaixo_das_aprovacoes_da_mesma_vaga(): void
    {
        Storage::fake('local');
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso, dados: ['quantidade' => 3]);
        $outra = $this->vaga($empresa, $curso, dados: ['quantidade' => 2]);
        $this->candidatura($vaga, $this->aluno($curso), StatusCandidatura::APROVADO);
        $this->candidatura($vaga, $this->aluno($curso), StatusCandidatura::APROVADO);
        $this->candidatura($vaga, $this->aluno($curso), StatusCandidatura::EM_ANALISE);
        $this->candidatura($outra, $this->aluno($curso), StatusCandidatura::APROVADO);
        $this->autenticar($empresa->user);
        $url = "/api/empresa/vagas/{$vaga->id}";

        $this->putJson($url, ['quantidade' => 1, 'titulo' => 'Título não aplicado em erro'])
            ->assertUnprocessable()->assertJsonValidationErrors('quantidade');
        $this->assertSame(3, $vaga->fresh()->quantidade);
        $this->assertSame($vaga->titulo, $vaga->fresh()->titulo);
        $this->putJson($url, ['quantidade' => 2])->assertOk()
            ->assertJsonPath('data.quantidade', 2)->assertJsonPath('data.candidaturas.aprovados', 2);
        $this->putJson($url, ['quantidade' => 4])->assertOk()->assertJsonPath('data.quantidade', 4);
    }

    public function test_vagas_com_limites_separados_nao_compartilham_as_aprovacoes(): void
    {
        Storage::fake('local');
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $vagaCheia = $this->vaga($empresa, $curso, dados: ['quantidade' => 1]);
        $outra = $this->vaga($empresa, $curso, dados: ['quantidade' => 1]);
        $aluno = $this->aluno($curso);
        $this->candidatura($vagaCheia, $aluno, StatusCandidatura::APROVADO);
        $candidatura = $this->candidatura($outra, $aluno);
        $this->autenticar($empresa->user);

        $this->patchJson("/api/empresa/candidaturas/{$candidatura->id}/status", ['status' => 'aprovado'])->assertOk();
        $this->assertSame(1, $vagaCheia->candidaturasAprovadas()->count());
        $this->assertSame(1, $outra->candidaturasAprovadas()->count());
    }
}
