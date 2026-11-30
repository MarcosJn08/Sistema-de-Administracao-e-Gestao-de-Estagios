<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class ContratoVagasTest extends CasoEmpresa
{
    public static function transicoesVaga(): iterable
    {
        $permitidas = [
            'rascunho' => ['rascunho', 'ativa', 'encerrada'],
            'ativa' => ['ativa', 'pausada', 'encerrada'],
            'pausada' => ['ativa', 'pausada', 'encerrada'],
            'encerrada' => ['encerrada'],
        ];
        foreach ($permitidas as $origem => $saidas) {
            foreach (array_keys($permitidas) as $destino) {
                yield "$origem → $destino" => [$origem, $destino, in_array($destino, $saidas, true)];
            }
        }
    }

    #[DataProvider('transicoesVaga')]
    public function test_transicoes_mantem_primeira_publicacao_e_afetam_vitrine(string $origem, string $destino, bool $permitida): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25T15:00:00Z'));
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $vaga = $this->vaga($empresa, $this->curso(), StatusVaga::from($origem));
        $anterior = $vaga->fresh()->data_publicacao?->toIso8601String();
        $this->autenticar($empresa->user);

        $resposta = $this->patchJson("/api/empresa/vagas/{$vaga->id}/status", ['status' => $destino]);
        $final = $permitida ? $destino : $origem;
        $publicadaEm = $anterior ?? ($final === 'ativa' ? now()->toIso8601String() : null);
        if ($permitida) {
            $resposta->assertOk()->assertJsonPath('data.status', $final)
                ->assertJsonPath('data.publicada', $final === 'ativa')->assertJsonPath('data.data_publicacao', $publicadaEm);
        } else {
            $resposta->assertUnprocessable()->assertJsonValidationErrors('status');
        }
        $this->assertSame($final, $vaga->fresh()->status->value);
        $this->assertSame($publicadaEm, $vaga->fresh()->data_publicacao?->toIso8601String());
        $this->getJson("/api/vagas/{$vaga->id}")->assertStatus($final === 'ativa' ? 200 : 404);
    }

    public static function requisitosPublicacao(): iterable
    {
        foreach (['vigente', 'vencido', 'futuro', 'pendente', 'ajustes', 'rejeitado', 'sem datas', 'ausente'] as $situacao) {
            foreach ([StatusCurso::ATIVO, StatusCurso::INATIVO] as $statusCurso) {
                yield "$situacao com curso {$statusCurso->value}" => [$situacao, $statusCurso];
            }
        }
    }

    #[DataProvider('requisitosPublicacao')]
    public function test_publicacao_depende_do_convenio_e_do_curso(string $situacao, StatusCurso $statusCurso): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa, $situacao);
        $vaga = $this->vaga($empresa, $this->curso(status: $statusCurso), StatusVaga::RASCUNHO);
        $this->autenticar($empresa->user);
        $publica = $situacao === 'vigente' && $statusCurso === StatusCurso::ATIVO;
        $resposta = $this->patchJson("/api/empresa/vagas/{$vaga->id}/status", ['status' => 'ativa']);
        if ($publica) {
            $resposta->assertOk()->assertJsonPath('data.publicada', true);
            $this->assertNotNull($vaga->fresh()->data_publicacao);
        } else {
            if ($situacao === 'vigente') {
                $resposta->assertUnprocessable()->assertJsonValidationErrors('curso_id');
            } else {
                $resposta->assertForbidden();
            }
            $this->assertNull($vaga->fresh()->data_publicacao);
        }
        $this->assertSame($publica ? StatusVaga::ATIVA : StatusVaga::RASCUNHO, $vaga->fresh()->status);
        $painel = $this->getJson('/api/empresa/vagas');
        if ($situacao === 'vigente') {
            $painel->assertOk()->assertJsonPath('data.pode_publicar', true)
                ->assertJsonPath('data.metricas.vagas_ativas', $publica ? 1 : 0);
        } else {
            $painel->assertForbidden();
        }
        $this->getJson('/api/vagas')->assertOk()->assertJsonPath('data.total', $publica ? 1 : 0);
    }

    public static function dadosInvalidos(): iterable
    {
        $casos = [
            'curso inexistente' => ['curso_id', 99999],
            'curso fracionário' => ['curso_id', 1.2],
            'título em branco' => ['titulo', ' '],
            'título curto' => ['titulo', 'AB'],
            'título acima de 160 caracteres' => ['titulo', str_repeat('á', 161)],
            'área acima de 100 caracteres' => ['area', str_repeat('a', 101)],
            'área como lista' => ['area', ['área']],
            'modalidade fora do enum' => ['modalidade', 'Híbrido'],
            'modalidade numérica' => ['modalidade', 0],
            'tipo fora do enum' => ['tipo_estagio', 'temporario'],
            'localização acima de 120 caracteres' => ['localizacao', str_repeat('a', 121)],
            'bolsa negativa' => ['bolsa', '-0.01'],
            'bolsa acima do limite' => ['bolsa', '100000000.00'],
            'bolsa com três casas' => ['bolsa', '12.345'],
            'bolsa com vírgula' => ['bolsa', '12,50'],
            'horário acima de 120 caracteres' => ['horario', str_repeat('a', 121)],
            'carga zero' => ['carga_horaria_semanal', 0],
            'carga acima de 40' => ['carga_horaria_semanal', 41],
            'carga com três casas decimais' => ['carga_horaria_semanal', 20.555],
            'quantidade zero' => ['quantidade', 0],
            'quantidade acima de 1000' => ['quantidade', 1001],
            'descrição vazia' => ['descricao', ''],
            'descrição acima de 5000 caracteres' => ['descricao', str_repeat('á', 5001)],
            'requisitos vazios' => ['requisitos', []],
            'requisitos associativos' => ['requisitos', ['principal' => 'SQL']],
            'requisitos acima de 30 itens' => ['requisitos', array_map(fn ($i) => "Req $i", range(1, 31))],
            'requisito vazio' => ['requisitos', [null], 'requisitos.0'],
            'requisito repetido pela caixa' => ['requisitos', ['PHP', 'php'], 'requisitos.0'],
            'requisito acima de 160 caracteres' => ['requisitos', [str_repeat('a', 161)], 'requisitos.0'],
            'benefício não é lista' => ['beneficios', 'Seguro'],
            'benefício é um objeto' => ['beneficios', ['principal' => 'Seguro']],
            'benefício repetido pela caixa' => ['beneficios', ['Seguro', 'seguro'], 'beneficios.0'],
            'benefício acima de 160 caracteres' => ['beneficios', [str_repeat('a', 161)], 'beneficios.0'],
            'empresa não é enviada pelo cliente' => ['empresa_id', 99],
            'status não é editado pelo formulário' => ['status', 'ativa'],
            'data de publicação não é enviada pelo cliente' => ['data_publicacao', '2026-11-25'],
        ];
        foreach ($casos as $nome => $caso) {
            [$campo, $valor] = $caso;
            $erro = $caso[2] ?? $campo;
            yield "criação: $nome" => ['POST', $campo, $valor, $erro];
            yield "edição: $nome" => ['PUT', $campo, $valor, $erro];
        }
    }

    #[DataProvider('dadosInvalidos')]
    public function test_criacao_e_edicao_validam_campos_sem_gravacao_parcial(string $metodo, string $campo, mixed $valor, string $erro): void
    {
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $this->autenticar($empresa->user);
        $url = '/api/empresa/vagas';
        $vaga = null;
        $dados = $this->dadosVaga($curso);
        if ($metodo === 'PUT') {
            $vaga = $this->vaga($empresa, $curso, StatusVaga::RASCUNHO);
            $antes = $vaga->fresh()->getRawOriginal();
            $url .= '/'.$vaga->id;
            $dados = ['titulo' => 'Edição de teste'];
        }
        $this->json($metodo, $url, [...$dados, $campo => $valor])
            ->assertUnprocessable()->assertJsonValidationErrors($erro);
        $this->assertDatabaseCount('vagas', $vaga ? 1 : 0);
        if ($vaga) {
            $this->assertSame($antes, $vaga->fresh()->getRawOriginal());
        }
    }

    public static function limitesValidos(): iterable
    {
        yield 'sem bolsa' => ['bolsa', null, null];
        yield 'bolsa de zero' => ['bolsa', 0, '0.00'];
        yield 'bolsa no limite' => ['bolsa', '99999999.99', '99999999.99'];
        yield 'carga mínima' => ['carga_horaria_semanal', 1, 1];
        yield 'carga máxima' => ['carga_horaria_semanal', 40, 40];
        yield 'carga fracionária' => ['carga_horaria_semanal', 20.5, 20.5];
        yield 'quantidade mínima' => ['quantidade', 1, 1];
        yield 'quantidade máxima' => ['quantidade', 1000, 1000];
        yield 'descrição no limite' => ['descricao', str_repeat('á', 5000), str_repeat('á', 5000)];
        yield 'título no limite' => ['titulo', str_repeat('é', 160), str_repeat('é', 160)];
        yield 'modalidade remota' => ['modalidade', 'remoto', 'remoto'];
        yield 'modalidade presencial' => ['modalidade', 'presencial', 'presencial'];
        yield 'estágio obrigatório' => ['tipo_estagio', 'obrigatorio', 'obrigatorio'];
    }

    #[DataProvider('limitesValidos')]
    public function test_limites_validos_no_rascunho_com_convenio_vigente(string $campo, mixed $valor, mixed $normalizado): void
    {
        $empresa = $this->empresaVigente();
        $this->autenticar($empresa->user);
        $this->postJson('/api/empresa/vagas', [...$this->dadosVaga($this->curso()), $campo => $valor])
            ->assertCreated()->assertJsonPath("data.$campo", $normalizado)
            ->assertJsonPath('data.status', 'rascunho')->assertJsonPath('data.publicada', false);
    }

    public function test_editar_rascunho_preserva_a_carga_fracionaria(): void
    {
        $empresa = $this->empresaVigente();
        $vaga = $this->vaga($empresa, $this->curso(), StatusVaga::RASCUNHO);
        $this->autenticar($empresa->user);

        $url = "/api/empresa/vagas/{$vaga->id}";
        $this->putJson($url, ['carga_horaria_semanal' => 20.5])
            ->assertOk()->assertJsonPath('data.carga_horaria_semanal', 20.5);
        $this->getJson($url)->assertOk()->assertJsonPath('data.carga_horaria_semanal', 20.5);
    }

    public function test_vitrine_pagina_por_publicacao_antes_da_ordem_de_id_e_busca_nome_fantasia(): void
    {
        $empresa = $this->empresa(['nome_fantasia' => 'Marca Beta']);
        $this->convenio($empresa);
        $curso = $this->curso();
        $maisRecente = $this->vaga($empresa, $curso, dados: ['titulo' => 'Primeira cadastrada']);
        $maisRecente->forceFill(['data_publicacao' => now()])->save();
        $mesmaData = $this->vaga($empresa, $curso, dados: ['titulo' => 'Segunda cadastrada']);
        $mesmaData->forceFill(['data_publicacao' => $maisRecente->data_publicacao])->save();
        $maisAntiga = $this->vaga($empresa, $curso, dados: ['titulo' => 'Terceira cadastrada']);
        $this->getJson('/api/vagas?busca=MARCA%20BETA&per_page=2')->assertOk()
            ->assertJsonPath('data.total', 3)->assertJsonPath('data.paginas', 2)
            ->assertJsonPath('data.items.0.id', $mesmaData->id)->assertJsonPath('data.items.1.id', $maisRecente->id);
        $this->getJson('/api/vagas?busca=MARCA%20BETA&per_page=2&page=2')->assertOk()
            ->assertJsonPath('data.pagina', 2)->assertJsonPath('data.items.0.id', $maisAntiga->id);
    }

    public function test_busca_de_caracteres_literais_na_vitrine_e_no_painel(): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $literal = $this->vaga($empresa, $curso, dados: ['titulo' => 'Vaga 100%_! presencial']);
        $this->vaga($empresa, $curso, dados: ['titulo' => 'Vaga 100 horas presencial']);
        $this->autenticar($empresa->user);
        foreach (['/api/vagas', '/api/empresa/vagas'] as $rota) {
            $this->getJson($rota.'?busca='.rawurlencode('%_!'))->assertOk()->assertJsonPath('data.total', 1)
                ->assertJsonPath('data.items.0.id', $literal->id);
        }
    }
}
