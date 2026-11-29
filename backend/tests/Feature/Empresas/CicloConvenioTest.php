<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusConvenio;
use App\Jobs\NotificarDecisaoConvenioJob;
use App\Models\HistoricoConvenio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;

#[Group('empresa')]
class CicloConvenioTest extends CasoEmpresa
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-11-25T13:00:00Z'));
    }

    public static function transicoes(): iterable
    {
        // Saídas esperadas. Valor nulo significa que a ação deve falhar sem efeito colateral.
        $tabela = [
            'pendente' => [null, 'AJUSTES_SOLICITADOS', 'REJEITADO', null, null],
            'ajustes' => [null, null, null, null, 'PENDENTE_ANALISE'],
            'vigente' => [null, null, null, 'ATIVO', null],
            'vencido' => [null, null, null, 'ATIVO', null],
            'rejeitado' => [null, null, null, null, 'PENDENTE_ANALISE'],
            'sem datas' => [null, null, null, null, null],
        ];
        $acoes = ['homologar', 'devolver', 'rejeitar', 'renovar', 'reenviar'];
        foreach ($tabela as $situacao => $saidas) {
            foreach ($acoes as $i => $acao) {
                yield "$situacao → $acao" => [$situacao, $acao, $saidas[$i]];
            }
        }
    }

    #[DataProvider('transicoes')]
    public function test_transicoes_guardam_estado_historico_autor_documento_e_notificacao(string $situacao, string $acao, ?string $esperado): void
    {
        $empresa = $this->empresa();
        $convenio = $this->convenio($empresa, $situacao);
        $anterior = $convenio->statusEfetivo()->value;
        $registroOriginal = $convenio->fresh()->getRawOriginal();
        $autor = $acao === 'reenviar' ? $empresa->user : User::factory()->diretor()->create();
        $this->autenticar($autor);
        $url = $acao === 'reenviar' ? '/api/empresas/me/reenviar' : "/api/convenios/{$convenio->id}/$acao";
        $dados = match ($acao) {
            'devolver' => ['itens_pendencia' => ['Endereço', 'Representante'], 'parecer' => 'Corrigir dados.'],
            'rejeitar' => ['parecer' => 'Motivo da rejeição.'],
            'renovar' => ['termo_renovacao' => $this->pdf('termo.pdf')],
            'reenviar' => ['declaracao' => '1', 'solicitacao_assinada' => $this->pdf('ficha.pdf')],
            default => [],
        };
        $resposta = $this->post($url, $dados, ['Accept' => 'application/json']);
        if ($esperado === null) {
            $resposta->assertUnprocessable()->assertJsonValidationErrors($situacao === 'pendente' && $acao === 'homologar' ? 'documentos' : 'status');
            $this->assertSame($registroOriginal, $convenio->fresh()->getRawOriginal());
            $this->assertDatabaseEmpty('historicos_convenio');
            $this->assertDatabaseEmpty('documentos_empresa');
            $this->assertSame([], Storage::disk('local')->allFiles());
            Queue::assertNothingPushed();

            return;
        }

        $resposta->assertOk()->assertJsonPath($acao === 'reenviar' ? 'data.convenio.status' : 'data.status', $esperado);
        $this->assertSame($esperado, $convenio->fresh()->status->value);
        $this->assertSame($esperado, $empresa->fresh()->status_convenio->value);
        $historico = $convenio->historico()->sole();
        $this->assertSame($autor->id, $historico->usuario_id);
        $this->assertSame($anterior, $historico->status_anterior);
        $this->assertSame($esperado, $historico->status_novo);
        $this->assertSame(match ($acao) {
            'homologar' => 'homologacao', 'devolver' => 'devolucao', 'rejeitar' => 'rejeicao', 'renovar' => 'renovacao', 'reenviar' => 'reenvio',
        }, $historico->acao);
        $this->assertDatabaseCount('documentos_empresa', in_array($acao, ['renovar', 'reenviar'], true) ? 1 : 0);
        if ($acao === 'reenviar') {
            Queue::assertNothingPushed();
        } else {
            Queue::assertPushed(NotificarDecisaoConvenioJob::class, fn ($job) => $job->historicoId === $historico->id);
        }
    }

    public static function datasDaVigencia(): iterable
    {
        yield 'segundo antes da meia-noite em Almenara' => ['2026-11-25T02:59:59Z', '2026-11-25', '2031-11-25', false];
        yield 'começo do primeiro dia' => ['2026-11-25T03:00:00Z', '2026-11-25', '2031-11-25', true];
        yield 'começo do último dia' => ['2031-11-25T03:00:00Z', '2026-11-25', '2031-11-25', true];
        yield 'último segundo do último dia' => ['2031-11-26T02:59:59Z', '2026-11-25', '2031-11-25', true];
        yield 'segundo seguinte ao encerramento do prazo' => ['2031-11-26T03:00:00Z', '2026-11-25', '2031-11-25', false];
        yield 'sem data inicial' => ['2026-11-25T12:00:00Z', null, '2031-11-25', false];
        yield 'sem vencimento' => ['2026-11-25T12:00:00Z', '2026-11-25', null, false];
        yield 'início e vencimento no mesmo dia' => ['2026-11-25T12:00:00Z', '2026-11-25', '2026-11-25', true];
    }

    #[DataProvider('datasDaVigencia')]
    public function test_vigencia_do_detalhe_corresponde_ao_filtro_e_ao_contador(string $instante, ?string $inicio, ?string $fim, bool $vigente): void
    {
        $this->travelTo(CarbonImmutable::parse($instante));
        $empresa = $this->empresa();
        $convenio = $this->convenio($empresa);
        $convenio->update(['data_inicio' => $inicio, 'data_vencimento' => $fim]);
        $this->autenticar($empresa->user);
        $status = $vigente ? 'ATIVO' : 'EXPIRADO';
        $outro = $vigente ? 'EXPIRADO' : 'ATIVO';
        $this->getJson("/api/convenios/{$convenio->id}")->assertOk()->assertJsonPath('data.status', $status);
        $this->getJson("/api/convenios?status=$status")->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath("data.contadores.$status", 1)->assertJsonPath("data.contadores.$outro", 0);
        $this->getJson("/api/convenios?status=$outro")->assertOk()->assertJsonPath('data.total', 0);
        $this->assertSame(StatusConvenio::ATIVO, $convenio->fresh()->status);
    }

    public static function devolucoesInvalidas(): iterable
    {
        yield 'sem itens' => ['itens_pendencia', [], ['itens_pendencia']];
        yield 'lista associativa' => ['itens_pendencia', ['campo' => 'Endereço'], ['itens_pendencia']];
        yield 'mais de 12 itens' => ['itens_pendencia', array_map(fn ($i) => "Item $i", range(1, 13)), ['itens_pendencia']];
        yield 'item com mais de 160 caracteres' => ['itens_pendencia', [str_repeat('á', 161)], ['itens_pendencia.0']];
        yield 'itens repetidos apesar da caixa' => ['itens_pendencia', ['Contrato', 'contrato'], ['itens_pendencia.0', 'itens_pendencia.1']];
        yield 'item em branco' => ['itens_pendencia', ['   '], ['itens_pendencia.0']];
        yield 'parecer vazio' => ['parecer', '', ['parecer']];
        yield 'parecer longo' => ['parecer', str_repeat('a', 2001), ['parecer']];
        yield 'parecer estruturado' => ['parecer', ['dados'], ['parecer']];
    }

    #[DataProvider('devolucoesInvalidas')]
    public function test_devolucao_invalida_nao_envia_notificacao(string $campo, mixed $valor, array $erros): void
    {
        $convenio = $this->convenio($this->empresa(), 'pendente');
        $this->autenticar(User::factory()->diretor()->create());
        $this->postJson("/api/convenios/{$convenio->id}/devolver", [
            'itens_pendencia' => ['Endereço'], 'parecer' => 'Corrija o cadastro.', $campo => $valor,
        ])->assertUnprocessable()->assertJsonValidationErrors($erros);
        $this->assertSame(StatusConvenio::PENDENTE_ANALISE, $convenio->fresh()->status);
        $this->assertDatabaseEmpty('historicos_convenio');
        Queue::assertNothingPushed();
    }

    public function test_diretor_pode_descrever_correcao_em_um_unico_campo(): void
    {
        $convenio = $this->convenio($this->empresa(), 'pendente');
        $this->autenticar(User::factory()->diretor()->create());
        $this->postJson("/api/convenios/{$convenio->id}/devolver", [
            'parecer' => 'Corrija o endereço e reenvie o convênio assinado.',
        ])->assertOk()->assertJsonPath('data.status', 'AJUSTES_SOLICITADOS');
        $this->assertSame([], $convenio->historico()->sole()->itens_pendencia);
    }

    public static function termosInvalidos(): iterable
    {
        yield 'ausente' => ['ausente'];
        yield 'nome com outra extensão' => ['extensão'];
        yield 'conteúdo de texto' => ['texto'];
        yield 'acima do limite' => ['grande'];
    }

    #[DataProvider('termosInvalidos')]
    public function test_renovacao_valida_tipo_tamanho_e_presenca_do_pdf(string $tipo): void
    {
        $convenio = $this->convenio($this->empresa());
        $termo = match ($tipo) {
            'ausente' => null,
            'extensão' => $this->pdf('termo.jpg'),
            'texto' => $this->arquivoComConteudo('termo.pdf', 'Um termo de teste em texto simples.'),
            'grande' => UploadedFile::fake()->create('termo.pdf', 5121, 'application/pdf'),
        };
        $this->autenticar(User::factory()->diretor()->create());
        $this->post("/api/convenios/{$convenio->id}/renovar", ['termo_renovacao' => $termo])
            ->assertUnprocessable()->assertJsonValidationErrors('termo_renovacao');
        $this->assertSame($convenio->data_vencimento->toDateString(), $convenio->fresh()->data_vencimento->toDateString());
        $this->assertDatabaseEmpty('historicos_convenio');
        $this->assertDatabaseEmpty('documentos_empresa');
        Queue::assertNothingPushed();
    }

    public function test_renovacao_desfaz_prazo_arquivo_e_status_se_o_historico_falhar(): void
    {
        $empresa = $this->empresa();
        $convenio = $this->convenio($empresa, 'vencido');
        $anterior = $convenio->fresh()->getRawOriginal();
        $this->autenticar(User::factory()->diretor()->create());
        HistoricoConvenio::creating(static fn () => throw new RuntimeException('Falha simulada ao gravar histórico.'));
        $this->post("/api/convenios/{$convenio->id}/renovar", ['termo_renovacao' => $this->pdf()])
            ->assertServerError();
        $this->assertSame($anterior, $convenio->fresh()->getRawOriginal());
        $this->assertSame(StatusConvenio::ATIVO, $empresa->fresh()->status_convenio);
        $this->assertDatabaseEmpty('historicos_convenio');
        $this->assertDatabaseEmpty('documentos_empresa');
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_reenvio_preserva_duas_versoes_do_documento_e_descreve_a_nova_no_historico(): void
    {
        $empresa = $this->empresa();
        $convenio = $this->convenio($empresa, 'ajustes');
        $anterior = $this->documento($empresa);
        $anterior->update(['tipo' => 'solicitacao_assinada']);
        $this->autenticar($empresa->user);
        $this->post('/api/empresas/me/reenviar', ['declaracao' => '1', 'solicitacao_assinada' => $this->pdf('ficha.pdf', 'Versão revisada')])
            ->assertOk()->assertJsonPath('data.convenio.status', 'PENDENTE_ANALISE');
        $novo = $empresa->documentosCadastro()->firstOrFail();
        $this->assertNotSame($anterior->id, $novo->id);
        $this->assertNotSame($anterior->sha256, $novo->sha256);
        $this->assertNotSame($anterior->path, $novo->path);
        Storage::disk('local')->assertExists([$anterior->path, $novo->path]);
        $this->assertSame([$novo->id], $convenio->historico()->sole()->dados['documentos']);
        $this->assertDatabaseCount('documentos_empresa', 2);
    }

    public function test_numero_de_processo_duplicado_nao_altera_o_convenio_e_pode_ser_limpo(): void
    {
        $original = $this->convenio($this->empresa());
        $original->update(['numero_processo' => '23200.000001']);
        $outro = $this->convenio($this->empresa());
        $this->autenticar(User::factory()->diretor()->create());
        $this->putJson("/api/convenios/{$outro->id}", ['numero_processo' => '23200.000001'])
            ->assertUnprocessable()->assertJsonValidationErrors('numero_processo');
        $this->assertNull($outro->fresh()->numero_processo);
        $this->assertDatabaseEmpty('historicos_convenio');
        $this->putJson("/api/convenios/{$original->id}", ['numero_processo' => null])
            ->assertOk()->assertJsonPath('data.numero_processo', null);
        $this->assertDatabaseHas('historicos_convenio', ['convenio_id' => $original->id, 'acao' => 'edicao']);
    }
}
