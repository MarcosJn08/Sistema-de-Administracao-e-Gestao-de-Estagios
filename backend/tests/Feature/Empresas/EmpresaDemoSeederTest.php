<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusCandidatura;
use App\Enums\StatusConvenio;
use App\Enums\StatusVaga;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use App\Models\HistoricoConvenio;
use App\Models\Turma;
use App\Models\User;
use App\Models\Vaga;
use Database\Seeders\AuthDemoSeeder;
use Database\Seeders\CandidaturasEmpresaDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmpresaDemoSeeder;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

#[Group('empresa')]
class EmpresaDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private const TITULO_VAGA_ORIGINAL = 'Estágio em Desenvolvimento Web (Demo)';

    private const COMPLEMENTO_VAGAS = 'complemento_vagas_demo';

    public function test_seed_padrao_local_vincula_a_empresa_legada_e_popula_a_gestao_de_vagas(): void
    {
        $this->discoDemo();
        $this->seed(DatabaseSeeder::class);
        $conta = User::query()->where('email', 'contato@techinovacoes.com.br')->sole();
        $empresa = EmpresaConcedente::query()->where('cnpj', $conta->cnpj)->sole();
        $this->assertNull($empresa->user_id);
        $convenioLegado = $empresa->convenio()->create(['status' => StatusConvenio::PENDENTE_ANALISE]);

        $this->app->instance('env', 'local');
        $this->seed(DatabaseSeeder::class);

        $empresa->refresh();
        $this->assertSame($conta->id, $empresa->user_id);
        $this->assertSame('Tech Inovações LTDA', $empresa->razao_social);
        $this->assertSame($convenioLegado->id, $empresa->convenio->id);
        $this->assertTrue($empresa->convenio->estaVigente());
        $this->assertCount(3, $empresa->documentosCadastro);
        $this->assertSame(9, $empresa->vagas()->count());
        $this->assertSame(6, $empresa->vagas()->publicadas()->count());
        $vaga = $empresa->vagas()->publicadas()->where('titulo', self::TITULO_VAGA_ORIGINAL)->sole();
        $this->assertSame(3, $vaga->candidaturas()->count());

        $empresa->vagas()->whereKey($vaga->id)->update(['titulo' => 'Título alterado localmente']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame('Título alterado localmente', $vaga->fresh()->titulo);
        $this->assertSame(9, $empresa->vagas()->count());
        $this->assertSame(3, $vaga->candidaturas()->count());
        $this->assertDatabaseHas('empresas_concedentes', ['id' => $empresa->id, 'user_id' => $conta->id]);

        $this->actingAs($conta, 'sanctum')->getJson('/api/empresa/vagas')->assertOk()
            ->assertJsonPath('data.cadastro_vinculado', true)->assertJsonPath('data.pode_publicar', true)
            ->assertJsonPath('data.total', 9);
    }

    public function test_complementa_cenario_antigo_local_e_preserva_edicoes_ao_reexecutar(): void
    {
        $disk = $this->discoDemo();
        $this->app->instance('env', 'local');
        $this->seed(DatabaseSeeder::class);

        $empresa = User::query()->where('email', 'contato@techinovacoes.com.br')->sole()->empresaConcedente;
        $historico = $empresa->convenio->historico();
        $vaga = $empresa->vagas()->where('titulo', self::TITULO_VAGA_ORIGINAL)->sole();
        // Reconstitui o cenário anterior ao complemento.
        $empresa->vagas()->publicadas()->whereKeyNot($vaga->id)->delete();
        $historico->where('acao', self::COMPLEMENTO_VAGAS)->delete();
        $vaga->update(['titulo' => 'Título editado antes do complemento']);
        $vagasAntes = $empresa->vagas()->orderBy('id')->get()->map->getRawOriginal()->keyBy('id')->all();
        $candidaturasAntes = $vaga->candidaturas()->orderBy('id')->get()->map->getRawOriginal()->all();
        $arquivosAntes = $disk->allFiles();
        $this->assertCount(4, $vagasAntes);
        $this->getJson('/api/public/vagas-recentes')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data.vagas_abertas', 2);

        $this->artisan('db:seed', ['--class' => EmpresaDemoSeeder::class])->assertSuccessful();

        $this->assertSame(9, $empresa->vagas()->count());
        $this->assertSame($vagasAntes, $empresa->vagas()->whereKey(array_keys($vagasAntes))->orderBy('id')->get()->map->getRawOriginal()->keyBy('id')->all());
        $this->assertSame($candidaturasAntes, $vaga->candidaturas()->orderBy('id')->get()->map->getRawOriginal()->all());
        $this->assertSame($arquivosAntes, $disk->allFiles());
        $this->assertSame([$vaga->curso_id], $empresa->vagas()->publicadas()->distinct()->pluck('curso_id')->all());
        $this->getJson('/api/vagas')->assertOk()->assertJsonPath('data.total', 7);
        $this->getJson('/api/public/vagas-recentes')->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.*.inscricoes_abertas', array_fill(0, 6, true));
        $this->getJson('/api/public/estatisticas')->assertOk()->assertJsonPath('data.vagas_abertas', 7);

        $complementares = $empresa->vagas()->publicadas()->whereKeyNot($vaga->id);
        $editada = (clone $complementares)->firstOrFail();
        $editada->update(['titulo' => 'Título editado após o complemento']);
        $this->artisan('db:seed', ['--class' => EmpresaDemoSeeder::class])->assertSuccessful();
        $this->assertSame(6, $empresa->vagas()->publicadas()->count());
        $this->assertSame(9, $empresa->vagas()->count());
        $this->assertSame('Título editado após o complemento', $editada->fresh()->titulo);

        $complementares->update(['status' => StatusVaga::PAUSADA]);
        $this->artisan('db:seed', ['--class' => EmpresaDemoSeeder::class])->assertSuccessful();
        $this->assertSame(1, $empresa->vagas()->publicadas()->count());
        $this->assertSame(9, $empresa->vagas()->count());
        $this->assertSame(['origem' => 'empresa_demo'], $empresa->convenio->historico()->where('acao', self::COMPLEMENTO_VAGAS)->sole()->dados);
    }

    public function test_o_cenario_demo_aparece_na_vitrine_e_permite_baixar_os_pdfs_privados(): void
    {
        $disk = $this->discoDemo();
        Bus::fake();
        $this->criarContasDemo();
        $this->seed(EmpresaDemoSeeder::class);
        Bus::assertNothingDispatched();

        $empresa = EmpresaConcedente::query()->sole();
        $convenio = $empresa->convenio;
        $this->assertTrue($convenio->estaVigente());
        $this->assertSame(Convenio::hoje()->addYearsNoOverflow(5)->toDateString(), $convenio->data_vencimento->toDateString());
        $this->assertSame([self::COMPLEMENTO_VAGAS, 'homologacao', 'cadastro'], $convenio->historico->pluck('acao')->all());
        $this->assertCount(3, $empresa->documentosCadastro);
        foreach ($empresa->documentosCadastro as $documento) {
            $pdf = $disk->get($documento->path);
            $this->assertStringStartsWith('%PDF-1.4', $pdf);
            $this->assertSame(strlen($pdf), $documento->tamanho);
            $this->assertSame(hash('sha256', $pdf), $documento->sha256);
        }

        $vaga = $empresa->vagas()->publicadas()->where('titulo', self::TITULO_VAGA_ORIGINAL)->sole();
        $vitrine = $this->getJson('/api/vagas')->assertOk()
            ->assertJsonPath('data.total', 6)
            ->assertJsonCount(6, 'data.items');
        $this->assertContains($vaga->id, $vitrine->json('data.items.*.id'));
        $this->assertCount(6, array_unique($vitrine->json('data.items.*.titulo')));

        $this->getJson('/api/public/vagas-recentes')->assertOk()
            ->assertJsonPath('data', $vitrine->json('data.items'))
            ->assertJsonPath('data.*.inscricoes_abertas', array_fill(0, 6, true));

        $auth = $this->postJson('/api/auth/login', [
            'identifier' => 'empresa.demo@example.com',
            'password' => 'DemoEmpresa123!',
        ])->assertOk();
        $this->withToken($auth->json('token'));
        $this->getJson('/api/empresa/vagas')->assertOk()->assertJsonPath('data.total', 9);
        $this->getJson("/api/empresa/vagas/{$vaga->id}/candidatos")->assertOk()
            ->assertJsonPath('data.metricas', ['total' => 3, 'em_analise' => 1, 'aprovado' => 1, 'reprovado' => 1]);

        $candidatura = $vaga->candidaturas()->where('status', StatusCandidatura::EM_ANALISE)->sole();
        $this->assertSame($vaga->curso_id, $candidatura->aluno->turma->curso_id);
        $this->get("/api/empresa/candidatos/{$candidatura->id}/curriculo")
            ->assertOk()->assertDownload('curriculo.pdf')->assertHeader('Content-Type', 'application/pdf');
        $documento = $empresa->documentosCadastro->first();
        $this->get("/api/convenios/{$convenio->id}/documentos/{$documento->id}/download")
            ->assertOk()->assertDownload($documento->nomeDownload());
    }

    public function test_reexecutar_preserva_edicoes_e_nao_cria_duplicatas(): void
    {
        $disk = $this->discoDemo();
        $this->criarContasDemo();
        $this->seed(EmpresaDemoSeeder::class);
        $empresa = EmpresaConcedente::query()->sole();
        $vaga = $empresa->vagas()->publicadas()->where('titulo', self::TITULO_VAGA_ORIGINAL)->sole();
        $vaga->update(['titulo' => 'Título editado após o seed']);
        $empresa->convenio->update(['numero_processo' => 'Processo editado']);
        $arquivos = $disk->allFiles();

        $this->seed(EmpresaDemoSeeder::class);

        $this->assertSame($arquivos, $disk->allFiles());
        $this->assertModelExists($vaga);
        $this->assertSame('Título editado após o seed', $vaga->fresh()->titulo);
        $this->assertSame('Processo editado', $empresa->convenio()->sole()->numero_processo);
        $this->assertDatabaseCount('vagas', 9);
        $this->assertDatabaseCount('candidaturas', 3);
        $this->assertDatabaseCount('historicos_convenio', 3);
        $this->assertDatabaseCount('usuarios', 6);
    }

    public function test_seed_reaproveita_o_curso_do_aluno_demo_sem_mudar_sua_turma(): void
    {
        $this->discoDemo();
        $this->criarContasDemo();
        $conta = User::query()->where('email', 'aluno.demo@aluno.ifnmg.edu.br')->sole();
        $turma = Turma::factory()->create();
        $aluno = Aluno::factory()->create(['usuario_id' => $conta->id, 'turma_id' => $turma->id]);

        $this->seed(EmpresaDemoSeeder::class);

        $this->assertSame($turma->id, $aluno->fresh()->turma_id);
        $this->assertSame([$turma->curso_id], Vaga::query()->publicadas()->distinct()->pluck('curso_id')->all());
        $this->assertDatabaseCount('cursos', 1);
        $this->assertSame(1, $turma->alunos()->count());
    }

    public function test_falha_na_carga_remove_registros_e_pdfs_gravados_na_execucao(): void
    {
        $disk = $this->discoDemo();
        $disk->put('documentos_empresa/existente.txt', 'não apagar');
        $this->criarContasDemo();
        Curso::factory()->create(['codigo' => 'DEMO-SI', 'nome' => 'Curso existente']);

        try {
            $this->seed(EmpresaDemoSeeder::class);
            $this->fail('Uma colisão de curso deveria interromper a carga.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('DEMO-SI', $e->getMessage());
        }

        $this->assertDatabaseCount('empresas_concedentes', 0);
        $this->assertDatabaseCount('documentos_empresa', 0);
        $this->assertDatabaseCount('vagas', 0);
        $this->assertSame(['documentos_empresa/existente.txt'], $disk->allFiles());
    }

    public function test_requer_contas_demo_e_nao_modifica_empresa_ja_vinculada(): void
    {
        $disk = $this->discoDemo();
        try {
            $this->seed(EmpresaDemoSeeder::class);
            $this->fail('As contas de demonstração deveriam ser obrigatórias.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AuthDemoSeeder', $e->getMessage());
        }

        $this->criarContasDemo();
        $conta = User::query()->where('email', 'empresa.demo@example.com')->sole();
        $empresa = EmpresaConcedente::factory()->for($conta, 'user')->create();

        $this->expectExceptionMessage('já tem uma empresa vinculada');
        try {
            $this->seed(EmpresaDemoSeeder::class);
        } finally {
            $this->assertSame($empresa->razao_social, $empresa->fresh()->razao_social);
            $this->assertNull($empresa->convenio);
            $this->assertSame([], $disk->allFiles());
        }
    }

    public function test_bloqueia_execucao_fora_de_local_e_testing(): void
    {
        $this->app->instance('env', 'production');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('local/testing');

        Artisan::call('db:seed', ['--class' => EmpresaDemoSeeder::class, '--force' => true]);
    }

    public function test_conta_local_com_cadastro_de_outra_origem_nao_recebe_o_complemento(): void
    {
        $conta = User::factory()->create(['email' => 'contato@techinovacoes.com.br', 'role' => 'empresa', 'cnpj' => '11222333000181']);
        $empresa = EmpresaConcedente::factory()->for($conta, 'user')->create(['cnpj' => $conta->cnpj]);
        $convenio = Convenio::factory()->vigente()->for($empresa, 'empresa')->create();
        HistoricoConvenio::factory()->for($convenio)->create(['acao' => 'cadastro', 'dados' => ['origem' => 'outro_cadastro']]);
        Vaga::factory()->comStatus(StatusVaga::ATIVA)->for($empresa, 'empresa')->create();

        $this->expectExceptionMessage('AuthDemoSeeder');
        try {
            $this->seed(EmpresaDemoSeeder::class);
        } finally {
            $this->assertDatabaseCount('vagas', 1);
            $this->assertDatabaseCount('historicos_convenio', 1);
        }
    }

    public function test_popula_triagem_da_empresa_demo_ja_vinculada_sem_alterar_os_dados_existentes(): void
    {
        $disk = $this->discoDemo();
        $this->criarContasDemo();
        config(['auth.demo_password' => null]);
        $conta = User::query()->where('email', 'empresa.demo@example.com')->sole();
        $empresa = EmpresaConcedente::factory()->for($conta, 'user')->create([
            'cnpj' => '12345678000190',
            'status_convenio' => StatusConvenio::ATIVO,
        ]);
        $convenio = Convenio::factory()->vigente()->create(['empresa_id' => $empresa->id]);
        $curso = Curso::factory()->create();
        $outraVaga = Vaga::factory()->comStatus(StatusVaga::ATIVA)->create(['empresa_id' => $empresa->id]);
        $fechada = Vaga::factory()->comStatus(StatusVaga::ENCERRADA)->create(['empresa_id' => $empresa->id, 'curso_id' => $curso->id]);
        $vaga = Vaga::factory()->comStatus(StatusVaga::ATIVA)->create(['empresa_id' => $empresa->id, 'curso_id' => $curso->id]);
        $aluno = User::query()->where('email', 'aluno.demo@aluno.ifnmg.edu.br')->sole();
        $turma = Turma::factory()->for($curso)->create();
        $vinculo = Aluno::factory()->create(['usuario_id' => $aluno->id, 'turma_id' => $turma->id]);
        $empresaAntes = $empresa->fresh()->getRawOriginal();
        $convenioAntes = $convenio->fresh()->getRawOriginal();
        $vagasAntes = $empresa->vagas()->orderBy('id')->get()->map->getRawOriginal()->all();

        $this->seed(CandidaturasEmpresaDemoSeeder::class);

        $this->assertSame($empresaAntes, $empresa->fresh()->getRawOriginal());
        $this->assertSame($convenioAntes, $convenio->fresh()->getRawOriginal());
        $this->assertSame($vagasAntes, $empresa->vagas()->orderBy('id')->get()->map->getRawOriginal()->all());
        $this->assertSame($conta->password, $conta->fresh()->password);
        $this->assertSame($turma->id, $vinculo->fresh()->turma_id);
        $this->assertDatabaseCount('vagas', 3);
        $this->assertDatabaseCount('documentos_empresa', 0);
        $this->assertSame(0, $outraVaga->candidaturas()->count());
        $this->assertSame(0, $fechada->candidaturas()->count());
        $this->assertSame(3, $vaga->candidaturas()->count());

        $inscricao = $vaga->candidaturas()->where('aluno_id', $vinculo->id)->sole();
        $disk->assertExists($inscricao->curriculo_path);
        $inscricao->update(['status' => StatusCandidatura::APROVADO]);
        $arquivos = $disk->allFiles();
        $vaga->forceFill(['status' => StatusVaga::PAUSADA])->save();

        $this->seed(CandidaturasEmpresaDemoSeeder::class);

        $this->assertDatabaseCount('candidaturas', 3);
        $this->assertSame($arquivos, $disk->allFiles());
        $this->assertSame(StatusCandidatura::APROVADO, $inscricao->fresh()->status);
    }

    public function test_nao_popula_triagem_se_a_empresa_demo_nao_tem_vaga_publicada(): void
    {
        $disk = $this->discoDemo();
        $this->criarContasDemo();
        $conta = User::query()->where('email', 'empresa.demo@example.com')->sole();
        $empresa = EmpresaConcedente::factory()->for($conta, 'user')->create();
        Vaga::factory()->comStatus(StatusVaga::ATIVA)->create(['empresa_id' => $empresa->id]);

        $this->expectExceptionMessage('Não há vaga publicada');
        try {
            $this->seed(CandidaturasEmpresaDemoSeeder::class);
        } finally {
            $this->assertDatabaseCount('alunos', 0);
            $this->assertDatabaseCount('candidaturas', 0);
            $this->assertSame([], $disk->allFiles());
        }
    }

    public function test_factories_criam_relacoes_e_estados_compativeis(): void
    {
        $candidatura = Candidatura::factory()->comStatus(StatusCandidatura::APROVADO)->create();
        $this->assertSame(StatusCandidatura::APROVADO, $candidatura->status);
        $this->assertTrue($candidatura->vaga->estaPublicada());
        $this->assertSame($candidatura->vaga->curso_id, $candidatura->aluno->turma->curso_id);
        $this->assertSame($candidatura->aluno->usuario->matricula, $candidatura->aluno->matricula);
        $this->assertSame(StatusVaga::RASCUNHO, Vaga::factory()->create()->status);
        $this->assertSame(StatusConvenio::EXPIRADO, Convenio::factory()->vencido()->create()->statusEfetivo());
        $this->assertModelExists(DocumentoEmpresa::factory()->create());
        $this->assertSame('cadastro', HistoricoConvenio::factory()->create()->acao);
    }

    private function criarContasDemo(): void
    {
        config(['auth.demo_password' => 'DemoEmpresa123!', 'auth.demo_reset_passwords' => false]);
        $this->seed(AuthDemoSeeder::class);
    }

    private function discoDemo(): LocalFilesystemAdapter
    {
        $disk = Storage::fake('empresa-demo');
        Storage::set('local', $disk);

        return $disk;
    }
}
