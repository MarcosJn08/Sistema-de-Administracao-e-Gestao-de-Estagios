<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusVaga;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class AcessoEmpresaTest extends CasoEmpresa
{
    public static function rotasEPerfis(): iterable
    {
        // Ordem: titular, outra empresa vinculada, empresa sem cadastro, diretor, professor, aluno.
        $rotas = [
            'ler cadastro próprio' => ['GET', '/api/empresas/me', [200, 200, 404, 403, 403, 403]],
            'editar cadastro próprio' => ['PUT', '/api/empresas/me', [200, 200, 404, 403, 403, 403]],
            'reenviar proposta própria' => ['POST', '/api/empresas/me/reenviar', [200, 200, 404, 403, 403, 403]],
            'listar convênios' => ['GET', '/api/convenios', [200, 200, 200, 200, 403, 403]],
            'ler convênio' => ['GET', '/api/convenios/{convenio}', [200, 404, 404, 200, 404, 404]],
            'baixar documento da concedente' => ['GET', '/api/convenios/{convenio}/documentos/{documento}/download', [200, 404, 404, 200, 404, 404]],
            'atualizar processo do convênio' => ['PUT', '/api/convenios/{convenio}', [403, 403, 403, 200, 403, 403]],
            'homologar convênio' => ['POST', '/api/convenios/{convenio}/homologar', [403, 403, 403, 200, 403, 403]],
            'devolver convênio' => ['POST', '/api/convenios/{convenio}/devolver', [403, 403, 403, 200, 403, 403]],
            'rejeitar convênio' => ['POST', '/api/convenios/{convenio}/rejeitar', [403, 403, 403, 200, 403, 403]],
            'renovar convênio' => ['POST', '/api/convenios/{convenio}/renovar', [403, 403, 403, 200, 403, 403]],
            'listar vagas da empresa' => ['GET', '/api/empresa/vagas', [200, 200, 403, 403, 403, 403]],
            'listar cursos da empresa' => ['GET', '/api/empresa/vagas/cursos', [200, 200, 403, 403, 403, 403]],
            'criar vaga' => ['POST', '/api/empresa/vagas', [201, 201, 403, 403, 403, 403]],
            'ler vaga da empresa' => ['GET', '/api/empresa/vagas/{vaga}', [200, 404, 403, 403, 403, 403]],
            'editar vaga' => ['PUT', '/api/empresa/vagas/{vaga}', [200, 404, 403, 403, 403, 403]],
            'pausar vaga' => ['PATCH', '/api/empresa/vagas/{vaga}/status', [200, 404, 403, 403, 403, 403]],
            'enviar candidatura' => ['POST', '/api/vagas/{vaga}/candidatar', [403, 403, 403, 403, 403, 201]],
            'listar candidaturas do aluno' => ['GET', '/api/aluno/candidaturas', [403, 403, 403, 403, 403, 200]],
            'listar candidatos de uma vaga' => ['GET', '/api/empresa/vagas/{vaga}/candidatos', [200, 404, 403, 403, 403, 403]],
            'abrir perfil de candidato' => ['GET', '/api/empresa/candidatos/{candidatura}', [200, 404, 403, 403, 403, 403]],
            'baixar currículo' => ['GET', '/api/empresa/candidatos/{candidatura}/curriculo', [200, 404, 403, 403, 403, 403]],
            'alterar status de candidatura' => ['PATCH', '/api/empresa/candidaturas/{candidatura}/status', [200, 404, 403, 403, 403, 403]],
        ];
        $perfis = ['titular', 'outra', 'sem cadastro', 'diretor', 'professor', 'aluno', 'anônimo', 'inativo'];
        foreach ($rotas as $operacao => [$metodo, $url, $status]) {
            foreach ($perfis as $i => $perfil) {
                yield "$operacao · $perfil" => [$operacao, $metodo, $url, $perfil, $status[$i] ?? ($perfil === 'anônimo' ? 401 : 403)];
            }
        }
    }

    #[DataProvider('rotasEPerfis')]
    public function test_acesso_de_cada_perfil_as_rotas_e_registros(string $operacao, string $metodo, string $rota, string $perfil, int $status): void
    {
        Queue::fake();
        Storage::fake('local');
        $empresa = $this->empresa();
        $situacao = match ($operacao) {
            'homologar convênio', 'devolver convênio', 'rejeitar convênio' => 'pendente',
            'reenviar proposta própria' => 'ajustes',
            default => 'vigente',
        };
        $convenio = $this->convenio($empresa, $situacao);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso, StatusVaga::ATIVA);
        $aluno = $this->aluno($curso);
        $candidatura = str_contains($rota, '{candidatura}') ? $this->candidatura($vaga, $aluno) : null;
        $documento = str_contains($rota, '{documento}') ? $this->documento($empresa) : null;
        $outra = $perfil === 'outra' ? $this->empresa(['razao_social' => 'Outra empresa']) : null;
        if ($outra) {
            $this->convenio($outra, $situacao);
        }
        $usuario = match ($perfil) {
            'titular' => $empresa->user,
            'outra' => $outra->user,
            'sem cadastro' => User::factory()->empresa()->create(),
            'aluno' => $aluno->usuario,
            'diretor' => User::factory()->diretor()->create(),
            'professor' => User::factory()->professor()->create(),
            'inativo' => User::factory()->empresa()->create(['is_active' => false, 'status' => 'inativo']),
            'anônimo' => null,
        };
        $tokenId = $usuario ? $this->autenticar($usuario) : null;

        if ($operacao === 'homologar convênio' && $perfil === 'diretor') {
            foreach (['solicitacao_direcao', 'salubridade_direcao'] as $tipo) {
                $this->postJson("/api/convenios/{$convenio->id}/documentos", [
                    'tipo' => $tipo, 'arquivo' => $this->pdf("$tipo.pdf", $tipo),
                ])->assertOk();
            }
        }

        $url = strtr($rota, [
            '{convenio}' => (string) $convenio->id,
            '{documento}' => (string) $documento?->id,
            '{vaga}' => (string) $vaga->id,
            '{candidatura}' => (string) $candidatura?->id,
        ]);
        $dados = match ($operacao) {
            'editar cadastro próprio' => ['telefone' => '(33) 99000-1234'],
            'reenviar proposta própria' => ['declaracao' => true, 'solicitacao_assinada' => $this->pdf()],
            'atualizar processo do convênio' => ['numero_processo' => 'TESTE/1'],
            'devolver convênio' => ['itens_pendencia' => ['Endereço'], 'parecer' => 'Ajuste necessário.'],
            'rejeitar convênio' => ['parecer' => 'Documentação incompatível.'],
            'renovar convênio' => ['termo_renovacao' => $this->pdf()],
            'criar vaga' => $this->dadosVaga($curso),
            'editar vaga' => ['titulo' => 'Título editado'],
            'pausar vaga' => ['status' => 'pausada'],
            'enviar candidatura' => ['curriculo' => $this->pdf(), 'carta_apresentacao' => 'Carta para a empresa.'],
            'alterar status de candidatura' => ['status' => 'aprovado'],
            default => [],
        };

        $resposta = $this->json($metodo, $url, $dados)->assertStatus($status);
        if ($status >= 400) {
            $resposta->assertJsonPath('success', false)->assertJsonPath('data', null);
            $this->assertDatabaseCount('vagas', 1);
            $this->assertDatabaseCount('candidaturas', $candidatura ? 1 : 0);
            $this->assertDatabaseEmpty('historicos_convenio');
            $this->assertSame('Desenvolvimento Web', $vaga->fresh()->titulo);
            $this->assertSame(StatusVaga::ATIVA, $vaga->fresh()->status);
            Queue::assertNothingPushed();
            if ($perfil === 'inativo') {
                $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
            }

            return;
        }

        if ($metodo === 'GET' && str_ends_with($url, '/download')) {
            $resposta->assertDownload($documento->nomeDownload());
        } elseif ($operacao === 'baixar currículo') {
            $resposta->assertDownload('curriculo.pdf');
        } else {
            $resposta->assertJsonPath('success', true);
        }
        if (in_array($operacao, ['ler cadastro próprio', 'editar cadastro próprio', 'reenviar proposta própria'], true)) {
            $resposta->assertJsonPath('data.id', ($outra ?? $empresa)->id);
        }
        if ($operacao === 'listar vagas da empresa') {
            $resposta->assertJsonPath('data.total', $perfil === 'titular' ? 1 : 0);
        }
        if ($operacao === 'criar vaga') {
            $resposta->assertJsonPath('data.empresa_id', ($outra ?? $empresa)->id)->assertJsonPath('data.status', 'rascunho');
        }
        if ($operacao === 'listar convênios') {
            $resposta->assertJsonPath('data.total', $perfil === 'sem cadastro' ? 0 : 1);
            if ($perfil !== 'sem cadastro') {
                $resposta->assertJsonPath('data.items.0.empresa.id', ($outra ?? $empresa)->id);
            }
        }
    }
}
