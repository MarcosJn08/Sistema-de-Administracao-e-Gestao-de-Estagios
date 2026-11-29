<?php

namespace Tests\Feature\Empresas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Tests\TestCase;

class PreviaDocumentosCadastroTest extends TestCase
{
    use RefreshDatabase;

    private function dados(string $tipo = 'juridica'): array
    {
        $base = [
            'tipo' => $tipo, 'razao_social' => 'Concedente Exemplo', 'cnpj_cpf' => $tipo === 'fisica' ? '52998224725' : '12ABC34501DE35',
            'ramo_atividade' => 'Tecnologia', 'email' => 'teste@example.com', 'telefone' => '33900002222',
            'endereco' => 'Rua Exemplo', 'numero' => '10', 'bairro' => 'Centro', 'cidade' => 'Almenara',
            'estado' => 'MG', 'cep' => '39900000', 'identidade_responsavel' => 'MG1234567',
            'remuneracao' => false, 'alimentacao' => true, 'hospedagem' => false, 'transporte' => true,
            'inicio_pretendido' => now()->addDay()->toDateString(), 'fim_pretendido' => now()->addYears(2)->toDateString(),
            'supervisor_nome' => 'Supervisor Teste', 'supervisor_cargo' => 'Analista', 'supervisor_email' => 'supervisor@example.com',
        ];
        return $tipo === 'fisica' ? [...$base,
            'habilitacao' => 'Engenharia', 'conselho_fiscalizacao' => 'CREA', 'numero_registro' => '123',
            'cursos_ofertados' => ['Técnico em Informática'], 'limite_estagiarios' => 5, 'periodo_oferta' => 'Todo o ano',
        ] : [...$base, 'representante_legal' => 'Representante Teste', 'cpf_representante' => '52998224725', 'cargo_representante' => 'Gerente'];
    }

    public function test_gera_os_dois_modelos_e_o_termo_com_dados_preenchidos(): void
    {
        foreach (['fisica' => 'FICHA CADASTRAL', 'juridica' => 'CONVÊNIO'] as $tipo => $titulo) {
            $resposta = $this->postJson('/api/empresas/cadastro/previa', $this->dados($tipo));
            $resposta->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $resposta->getContent());
            $termo = $this->postJson('/api/empresas/cadastro/previa-salubridade', $this->dados($tipo));
            $termo->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $termo->getContent());
        }
    }

    public function test_rejeita_inicio_passado_e_vigencia_superior_a_cinco_anos(): void
    {
        $dados = $this->dados();
        $this->postJson('/api/empresas/cadastro/previa', [...$dados, 'inicio_pretendido' => now()->subDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('inicio_pretendido');
        $this->postJson('/api/empresas/cadastro/previa', [...$dados, 'fim_pretendido' => now()->addYears(6)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('fim_pretendido');
    }

    public function test_cadastro_guarda_os_dois_documentos_e_os_dados_da_ficha(): void
    {
        Storage::fake('local');
        $dados = $this->dados('fisica');
        unset($dados['supervisor_nome'], $dados['supervisor_cargo'], $dados['supervisor_email']);
        $resposta = $this->post('/api/empresas/cadastro', [...$dados,
            'password' => 'SenhaSegura123', 'declaracao' => '1',
            'solicitacao_assinada' => UploadedFile::fake()->create('ficha.pdf', 10, 'application/pdf'),
            'salubridade_assinada' => UploadedFile::fake()->create('salubridade.pdf', 10, 'application/pdf'),
        ]);
        $resposta->assertCreated();
        $this->assertDatabaseCount('documentos_empresa', 2);
        $this->assertSame(5, \App\Models\EmpresaConcedente::sole()->dados_documentais['limite_estagiarios']);

        $diretor = User::factory()->diretor()->create();
        $this->withToken($diretor->createToken('consulta-diretor')->plainTextToken);
        $lista = $this->getJson('/api/convenios?status=PENDENTE_ANALISE');
        $lista->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.empresa.razao_social', 'Concedente Exemplo');

        $id = $lista->json('data.items.0.id');
        $detalhe = $this->getJson("/api/convenios/{$id}");
        $detalhe->assertOk();
        $tipos = collect($detalhe->json('data.documentos'))->pluck('tipo')->sort()->values()->all();
        $this->assertSame(['salubridade_assinada', 'solicitacao_assinada'], $tipos);
        foreach ($detalhe->json('data.documentos') as $documento) {
            $this->get("/api/convenios/{$id}/documentos/{$documento['id']}/download")
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }

        $this->post("/api/convenios/{$id}/documentos", [
            'tipo' => 'solicitacao_direcao',
            'arquivo' => UploadedFile::fake()->create('parecer.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $this->assertDatabaseCount('documentos_empresa', 3);
        $primeiraVersao = $this->getJson("/api/convenios/{$id}")->json('data.documentos');
        $primeiroId = collect($primeiraVersao)->firstWhere('tipo', 'solicitacao_direcao')['id'];
        $this->post("/api/convenios/{$id}/documentos", [
            'tipo' => 'solicitacao_direcao',
            'arquivo' => UploadedFile::fake()->create('parecer-atualizado.pdf', 12, 'application/pdf'),
        ])->assertOk();
        $documentosAtuais = $this->getJson("/api/convenios/{$id}")->json('data.documentos');
        $this->assertCount(1, collect($documentosAtuais)->where('tipo', 'solicitacao_direcao'));
        $this->assertNotSame($primeiroId, collect($documentosAtuais)->firstWhere('tipo', 'solicitacao_direcao')['id']);
        $this->assertDatabaseCount('documentos_empresa', 4);
        $this->postJson("/api/convenios/{$id}/homologar")->assertUnprocessable()->assertJsonValidationErrors('documentos');

        Queue::fake();
        $this->postJson("/api/convenios/{$id}/rejeitar", ['parecer' => 'Corrigir a assinatura da ficha.'])->assertOk();
        $empresa = User::where('email', 'teste@example.com')->firstOrFail();
        Auth::forgetGuards();
        $this->withToken($empresa->createToken('consulta-empresa')->plainTextToken);
        $situacao = $this->getJson("/api/convenios/{$id}");
        $situacao->assertOk()->assertJsonPath('data.status', 'REJEITADO');
        $this->assertSame('Corrigir a assinatura da ficha.', collect($situacao->json('data.historico'))->first()['parecer']);
        $this->putJson('/api/empresas/me', ['endereco' => 'Rua Corrigida, 20'])->assertOk()
            ->assertJsonPath('data.endereco', 'Rua Corrigida, 20');
        $this->post('/api/empresas/me/reenviar', [
            'declaracao' => '1',
            'solicitacao_assinada' => UploadedFile::fake()->create('ficha-corrigida.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $this->assertDatabaseHas('convenios', ['id' => $id, 'status' => 'PENDENTE_ANALISE']);

        Auth::forgetGuards();
        $this->withToken($diretor->createToken('devolucao-diretor')->plainTextToken);
        $this->postJson("/api/convenios/{$id}/devolver", [
            'itens_pendencia' => ['Termo de salubridade ilegível'],
            'parecer' => 'Reenviar o termo legível.',
        ])->assertOk();
        Auth::forgetGuards();
        $this->withToken($empresa->createToken('reenvio-empresa')->plainTextToken);
        $this->post('/api/empresas/me/reenviar', [
            'declaracao' => '1',
            'salubridade_assinada' => UploadedFile::fake()->create('salubridade-corrigida.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $this->assertDatabaseHas('convenios', ['id' => $id, 'status' => 'PENDENTE_ANALISE']);

        Auth::forgetGuards();
        $this->withToken($diretor->createToken('homologacao-diretor')->plainTextToken);
        $this->postJson("/api/convenios/{$id}/homologar")->assertUnprocessable()->assertJsonValidationErrors('documentos');
        $this->post("/api/convenios/{$id}/documentos", [
            'tipo' => 'solicitacao_direcao',
            'arquivo' => UploadedFile::fake()->create('ficha-revisada.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $this->postJson("/api/convenios/{$id}/homologar")->assertUnprocessable()->assertJsonValidationErrors('documentos');
        $this->post("/api/convenios/{$id}/documentos", [
            'tipo' => 'salubridade_direcao',
            'arquivo' => UploadedFile::fake()->create('salubridade-revisada.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $this->postJson("/api/convenios/{$id}/homologar")->assertOk();
        $this->assertDatabaseHas('convenios', ['id' => $id, 'status' => 'ATIVO']);
    }
}
