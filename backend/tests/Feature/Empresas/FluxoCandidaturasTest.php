<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusCandidatura;
use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use App\Models\Candidatura;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;

#[Group('empresa')]
class FluxoCandidaturasTest extends CasoEmpresa
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public static function elegibilidade(): iterable
    {
        $situacoes = [
            'publicada' => [StatusVaga::ATIVA, 'vigente', StatusCurso::ATIVO, true],
            'rascunho' => [StatusVaga::RASCUNHO, 'vigente', StatusCurso::ATIVO, false],
            'pausada' => [StatusVaga::PAUSADA, 'vigente', StatusCurso::ATIVO, false],
            'encerrada' => [StatusVaga::ENCERRADA, 'vigente', StatusCurso::ATIVO, false],
            'convênio vencido' => [StatusVaga::ATIVA, 'vencido', StatusCurso::ATIVO, false],
            'convênio futuro' => [StatusVaga::ATIVA, 'futuro', StatusCurso::ATIVO, false],
            'convênio inexistente' => [StatusVaga::ATIVA, 'ausente', StatusCurso::ATIVO, false],
            'curso desativado' => [StatusVaga::ATIVA, 'vigente', StatusCurso::INATIVO, false],
        ];
        foreach ($situacoes as $nome => [$statusVaga, $convenio, $statusCurso, $visivel]) {
            foreach (['mesmo curso', 'outro curso', 'sem vínculo'] as $vinculo) {
                yield "$nome · $vinculo" => [$statusVaga, $convenio, $statusCurso, $visivel, $vinculo];
            }
        }
    }

    #[DataProvider('elegibilidade')]
    public function test_visibilidade_e_candidatura_respeitam_publicacao_curso_e_vinculo(
        StatusVaga $statusVaga,
        string $situacao,
        StatusCurso $statusCurso,
        bool $visivel,
        string $vinculo,
    ): void {
        $empresa = $this->empresa();
        $this->convenio($empresa, $situacao);
        $curso = $this->curso(status: $statusCurso);
        $vaga = $this->vaga($empresa, $curso, $statusVaga);
        $aluno = match ($vinculo) {
            'mesmo curso' => $this->aluno($curso)->usuario,
            'outro curso' => $this->aluno($this->curso('Outro curso'))->usuario,
            'sem vínculo' => User::factory()->create(),
        };
        $this->autenticar($aluno);
        $url = "/api/vagas/{$vaga->id}";
        $this->getJson($url)->assertStatus($visivel ? 200 : 404);
        $this->getJson('/api/vagas/cursos')->assertOk()->assertJsonCount($visivel ? 1 : 0, 'data');
        $resposta = $this->post("$url/candidatar", $this->inscricao());
        if (! $visivel) {
            $resposta->assertNotFound();
        } elseif ($vinculo !== 'mesmo curso') {
            $resposta->assertUnprocessable()->assertJsonValidationErrors('vaga');
        } else {
            $resposta->assertCreated()->assertJsonPath('data.status', 'em_analise')
                ->assertJsonPath('data.vaga.id', $vaga->id)->assertJsonMissingPath('data.curriculo_path');
            $this->assertDatabaseHas('candidaturas', ['vaga_id' => $vaga->id, 'aluno_id' => $aluno->aluno->id]);
            $this->assertCount(1, Storage::disk('local')->allFiles('curriculos'));

            return;
        }
        $this->assertDatabaseEmpty('candidaturas');
        $this->assertSame([], Storage::disk('local')->allFiles('curriculos'));
    }

    public static function inscricoesInvalidas(): iterable
    {
        yield 'carta ausente' => ['carta_apresentacao', null];
        yield 'carta em branco' => ['carta_apresentacao', " \t\n "];
        yield 'carta acima de 2000 caracteres' => ['carta_apresentacao', str_repeat('á', 2001)];
        yield 'carta não é string' => ['carta_apresentacao', ['carta']];
        yield 'currículo não é upload' => ['curriculo', 'curriculo.pdf'];
        yield 'currículo vazio' => ['curriculo', 'vazio'];
        yield 'currículo PDF com outra extensão' => ['curriculo', 'extensão'];
        yield 'currículo não é PDF' => ['curriculo', 'texto'];
        yield 'currículo acima de 5 MiB' => ['curriculo', 'grande'];
    }

    #[DataProvider('inscricoesInvalidas')]
    public function test_carta_e_curriculo_invalidos_nao_criam_candidatura(string $campo, mixed $valor): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $this->autenticar($this->aluno($curso)->usuario);
        $valor = match ($valor) {
            'vazio' => $this->arquivoComConteudo('curriculo.pdf', ''),
            'extensão' => $this->pdf('curriculo.txt'),
            'texto' => $this->arquivoComConteudo('curriculo.pdf', 'Descrição em texto simples.'),
            'grande' => UploadedFile::fake()->create('curriculo.pdf', 5121, 'application/pdf'),
            default => $valor,
        };
        $this->post("/api/vagas/{$vaga->id}/candidatar", [...$this->inscricao(), $campo => $valor])
            ->assertUnprocessable()->assertJsonValidationErrors($campo);
        $this->assertDatabaseEmpty('candidaturas');
        $this->assertSame([], Storage::disk('local')->allFiles('curriculos'));
    }

    public function test_limites_validos_e_campos_sensiveis_sao_definidos_pelo_servidor(): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $aluno = $this->aluno($curso);
        $outro = $this->aluno($curso);
        $this->autenticar($aluno->usuario);
        $carta = str_repeat('á', 2000);
        $pdf = str_pad(self::pdfBytes(), 5 * 1024 * 1024, "\n");
        $id = $this->post("/api/vagas/{$vaga->id}/candidatar", [
            'carta_apresentacao' => " $carta ", 'curriculo' => $this->arquivoComConteudo('curriculo.pdf', $pdf),
            'aluno_id' => $outro->id, 'vaga_id' => $vaga->id + 1, 'status' => 'aprovado', 'data_candidatura' => '2000-01-01',
            'curriculo_path' => 'curriculos/arquivo-escolhido.pdf',
        ])->assertCreated()->assertJsonPath('data.status', 'em_analise')->assertJsonPath('data.carta_apresentacao', $carta)
            ->assertJsonMissingPath('data.curriculo_path')->json('data.id');
        $candidatura = Candidatura::findOrFail($id);
        $this->assertSame($vaga->id, $candidatura->vaga_id);
        $this->assertSame($aluno->id, $candidatura->aluno_id);
        $this->assertSame(now()->toDateString(), $candidatura->data_candidatura->toDateString());
        $this->assertMatchesRegularExpression('~^curriculos/[0-9a-f-]{36}\.pdf$~', $candidatura->curriculo_path);
        $this->assertSame(strlen($pdf), Storage::disk('local')->size($candidatura->curriculo_path));
        $this->assertSame(hash('sha256', $pdf), hash_file('sha256', Storage::disk('local')->path($candidatura->curriculo_path)));
    }

    public function test_falha_na_gravacao_remove_curriculo_e_permite_nova_tentativa(): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $this->autenticar($this->aluno($curso)->usuario);
        $primeira = true;
        Candidatura::creating(static function () use (&$primeira): void {
            if ($primeira) {
                $primeira = false;
                throw new RuntimeException('Falha simulada ao inserir a candidatura.');
            }
        });
        $url = "/api/vagas/{$vaga->id}/candidatar";
        $this->post($url, $this->inscricao())->assertServerError();
        $this->assertDatabaseEmpty('candidaturas');
        $this->assertSame([], Storage::disk('local')->allFiles('curriculos'));
        $this->post($url, $this->inscricao())->assertCreated();
        $this->assertDatabaseCount('candidaturas', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('curriculos'));
    }

    public static function decisoesTriagem(): iterable
    {
        foreach (StatusCandidatura::cases() as $origem) {
            foreach (StatusCandidatura::cases() as $destino) {
                yield "{$origem->value} → {$destino->value}" => [$origem, $destino];
            }
        }
    }

    #[DataProvider('decisoesTriagem')]
    public function test_empresa_atualiza_apenas_status_e_aluno_ve_decisao_mesmo_com_vaga_encerrada(
        StatusCandidatura $origem,
        StatusCandidatura $destino,
    ): void {
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso, StatusVaga::ENCERRADA);
        $aluno = $this->aluno($curso);
        $candidatura = $this->candidatura($vaga, $aluno, $origem);
        $this->autenticar($empresa->user);
        $resposta = $this->patchJson("/api/empresa/candidaturas/{$candidatura->id}/status", [
            'status' => $destino->value, 'carta_apresentacao' => 'Outro texto',
            'aluno_id' => $aluno->id + 1, 'curriculo_path' => 'curriculos/outro.pdf',
        ]);
        if ($origem === StatusCandidatura::RETIRADA || $destino === StatusCandidatura::RETIRADA) {
            $resposta->assertUnprocessable();
            $this->assertSame($origem, $candidatura->fresh()->status);
            return;
        }
        $resposta->assertOk()->assertJsonPath('data.status', $destino->value)->assertJsonPath('data.carta_apresentacao', 'Carta de teste');
        $nova = $candidatura->fresh();
        $this->assertSame($destino, $nova->status);
        $this->assertSame($aluno->id, $nova->aluno_id);
        $this->assertSame($candidatura->curriculo_path, $nova->curriculo_path);
        $this->assertSame($candidatura->data_candidatura->toIso8601String(), $nova->data_candidatura->toIso8601String());
        $this->assertSame(StatusVaga::ENCERRADA, $vaga->fresh()->status);

        $this->autenticar($aluno->usuario);
        $this->getJson("/api/aluno/candidaturas?status={$destino->value}")->assertOk()
            ->assertJsonPath('data.items.0.status', $destino->value)->assertJsonPath('data.items.0.vaga.publicada', false);
    }

    public function test_pagina_da_triagem_preserva_metricas_e_nao_mistura_candidatos_de_outra_vaga(): void
    {
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $outra = $this->vaga($empresa, $curso);
        $ana = $this->candidatura($vaga, $this->aluno($curso, 'Ana Beatriz'), StatusCandidatura::APROVADO);
        $bia = $this->candidatura($vaga, $this->aluno($curso, 'Bia Alves'), StatusCandidatura::REPROVADO);
        $analia = $this->candidatura($vaga, $this->aluno($curso, 'Analia de Souza'), StatusCandidatura::APROVADO);
        $analia->update(['data_candidatura' => now()->subDay()]);
        $this->candidatura($outra, $this->aluno($curso, 'Ana de Outra Vaga'), StatusCandidatura::APROVADO);

        $this->autenticar($empresa->user);
        $url = "/api/empresa/vagas/{$vaga->id}/candidatos";
        $this->getJson("$url?busca=ANA&status=aprovado&per_page=1")->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.paginas', 2)->assertJsonPath('data.items.0.id', $ana->id)
            ->assertJsonPath('data.metricas', ['total' => 3, 'em_analise' => 0, 'aprovado' => 2, 'reprovado' => 1])
            ->assertJsonMissingPath('data.items.0.curriculo');
        $this->getJson("$url?busca=ANA&status=aprovado&per_page=1&page=2")->assertOk()
            ->assertJsonPath('data.items.0.id', $analia->id);
        $this->getJson("$url?status=reprovado")->assertOk()->assertJsonPath('data.items.0.id', $bia->id);
    }

    public function test_historico_paginado_nao_mistura_alunos_nem_expoe_curriculo(): void
    {
        $empresa = $this->empresa();
        $curso = $this->curso();
        $aluno = $this->aluno($curso);
        $outro = $this->aluno($curso);
        $vaga = $this->vaga($empresa, $curso, dados: ['titulo' => 'Desenvolvimento']);
        $outraVaga = $this->vaga($empresa, $curso, dados: ['titulo' => 'Suporte']);
        $principal = $this->candidatura($vaga, $aluno);
        $segundo = $this->candidatura($outraVaga, $aluno);
        $segundo->update(['data_candidatura' => now()->subDay()]);
        $this->candidatura($vaga, $outro, StatusCandidatura::REPROVADO);

        $this->autenticar($aluno->usuario);
        $this->getJson('/api/aluno/candidaturas?per_page=1')->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.items.0.id', $principal->id)
            ->assertJsonPath('data.items.0.curriculo.url', "/api/aluno/candidaturas/{$principal->id}/curriculo")
            ->assertJsonMissingPath('data.items.0.curriculo_path');
        $this->getJson('/api/aluno/candidaturas?per_page=1&page=2')->assertOk()->assertJsonPath('data.items.0.id', $segundo->id);
        $this->getJson('/api/aluno/candidaturas?busca=SUPORTE')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $segundo->id);
        $this->getJson('/api/aluno/candidaturas?status=reprovado')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_curriculo_e_entregue_como_anexo_privado_e_nao_expoe_arquivo_ausente(): void
    {
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $candidatura = $this->candidatura($this->vaga($empresa, $curso), $this->aluno($curso));
        $this->autenticar($empresa->user);
        $url = "/api/empresa/candidatos/{$candidatura->id}/curriculo";
        $resposta = $this->getJson($url)->assertOk()->assertDownload('curriculo.pdf')->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $resposta->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $resposta->headers->get('Cache-Control'));
        $this->assertSame(self::pdfBytes('Currículo de teste'), $resposta->streamedContent());
        Storage::disk('local')->delete($candidatura->curriculo_path);
        $this->getJson($url)->assertNotFound();
    }

    public function test_banco_rejeita_duplicidade_mesmo_fora_do_controller(): void
    {
        $curso = $this->curso();
        $candidatura = $this->candidatura($this->vaga($this->empresa(), $curso), $this->aluno($curso));
        $this->expectException(UniqueConstraintViolationException::class);
        $candidatura->replicate()->save();
    }

    public static function referenciasPreservadas(): iterable
    {
        yield 'vaga com candidatura' => ['vaga'];
        yield 'aluno com candidatura' => ['aluno'];
    }

    #[DataProvider('referenciasPreservadas')]
    public function test_banco_preserva_historico_vinculado(string $relacao): void
    {
        $empresa = $this->empresa();
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso, StatusVaga::ENCERRADA);
        $candidatura = $this->candidatura($vaga, $this->aluno($curso));
        $this->autenticar($empresa->user);
        $this->deleteJson("/api/empresa/vagas/{$vaga->id}")->assertMethodNotAllowed();
        try {
            DB::transaction(fn () => $candidatura->$relacao->delete());
            $this->fail('A referência não pode ser removida com candidatura existente.');
        } catch (QueryException $erro) {
            $this->assertStringContainsString('FOREIGN KEY', $erro->getMessage());
        }
        $this->assertDatabaseHas('candidaturas', ['id' => $candidatura->id]);
    }

    private function inscricao(): array
    {
        return ['carta_apresentacao' => 'Gostaria de colaborar com a equipe.', 'curriculo' => $this->pdf('curriculo.pdf')];
    }
}
