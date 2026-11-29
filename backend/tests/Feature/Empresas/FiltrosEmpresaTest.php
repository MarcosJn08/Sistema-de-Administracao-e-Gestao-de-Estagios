<?php

namespace Tests\Feature\Empresas;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class FiltrosEmpresaTest extends CasoEmpresa
{
    public static function filtrosInvalidos(): iterable
    {
        $listagens = [
            'vitrine' => ['/api/vagas', 'anônimo', [
                'curso zero' => ['curso_id', 0], 'curso como lista' => ['curso_id', [1]], 'modalidade fora do catálogo' => ['modalidade', 'misto'],
            ]],
            'vagas da empresa' => ['/api/empresa/vagas', 'empresa', [
                'status fora do catálogo' => ['status', 'publicada'], 'área acima de 100 caracteres' => ['area', str_repeat('a', 101)],
            ]],
            'convênios' => ['/api/convenios', 'diretor', [
                'status fora do catálogo' => ['status', 'ATIVOS'], 'status como lista' => ['status', ['ATIVO']],
            ]],
            'histórico do aluno' => ['/api/aluno/candidaturas', 'aluno', [
                'vaga zero' => ['vaga_id', 0], 'vaga fracionária' => ['vaga_id', 1.25], 'status fora do catálogo' => ['status', 'pendente'],
            ]],
            'candidatos da vaga' => ['/api/empresa/vagas/{vaga}/candidatos', 'empresa', [
                'status fora do catálogo' => ['status', 'contratado'], 'status como lista' => ['status', ['aprovado']],
            ]],
        ];
        $comuns = [
            'página zero' => ['page', 0],
            'página fracionária' => ['page', 1.5],
            'página como lista' => ['page', [1]],
            'página com zero itens' => ['per_page', 0],
            'página com mais de 50 itens' => ['per_page', 51],
            'busca com mais de 100 caracteres' => ['busca', str_repeat('á', 101)],
            'busca como lista' => ['busca', ['texto']],
        ];
        foreach ($listagens as $nome => [$rota, $perfil, $especificos]) {
            foreach ([...$comuns, ...$especificos] as $caso => [$chave, $valor]) {
                yield "$nome · $caso" => [$rota, $perfil, $chave, $valor];
            }
        }
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_listagens_rejeitam_filtros_e_paginacao_invalidos(string $rota, string $perfil, string $chave, mixed $valor): void
    {
        if ($perfil === 'empresa') {
            $empresa = $this->empresaVigente();
            $this->autenticar($empresa->user);
            if (str_contains($rota, '{vaga}')) {
                $rota = str_replace('{vaga}', (string) $this->vaga($empresa, $this->curso())->id, $rota);
            }
        } elseif ($perfil !== 'anônimo') {
            $this->autenticar($perfil === 'diretor' ? User::factory()->diretor()->create() : User::factory()->create());
        }

        $this->getJson($rota.'?'.http_build_query([$chave => $valor]))->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('data', null)->assertJsonValidationErrors($chave);
    }

    public static function rotasSemPrefixoDeVersao(): iterable
    {
        yield 'vitrine' => ['GET', '/vagas', 200];
        yield 'catálogo de cursos públicos' => ['GET', '/vagas/cursos', 200];
        yield 'cadastro' => ['POST', '/empresas/cadastro', 422];
        yield 'listagem de convênios autenticada' => ['GET', '/convenios', 401];
        yield 'listagem de candidaturas autenticada' => ['GET', '/aluno/candidaturas', 401];
        yield 'painel da empresa autenticado' => ['GET', '/empresa/vagas', 401];
    }

    #[DataProvider('rotasSemPrefixoDeVersao')]
    public function test_rotas_respeitam_contrato_api_sem_prefixo_de_versao(string $metodo, string $rota, int $status): void
    {
        $this->json($metodo, '/api'.$rota)->assertStatus($status);
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())->contains(
            fn ($registro) => in_array($metodo, $registro->methods(), true)
                && preg_match('~^api/v[0-9]+'.preg_quote($rota, '~').'$~', $registro->uri()),
        ));
    }
}
