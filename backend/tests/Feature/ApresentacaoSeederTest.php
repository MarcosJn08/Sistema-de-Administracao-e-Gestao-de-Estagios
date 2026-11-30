<?php

namespace Tests\Feature;

use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\TipoDocumento;
use App\Models\Aluno;
use App\Models\Documento;
use App\Models\Estagio;
use App\Models\User;
use App\Services\ContratoEstagioService;
use App\Services\EstagioService;
use App\Services\PdfGeneratorService;
use App\Services\PerfilAlunoService;
use Database\Seeders\ApresentacaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApresentacaoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_contas_autenticam_e_cenarios_percorrem_os_fluxos_reais(): void
    {
        Storage::fake('local');
        $this->seed(ApresentacaoSeeder::class);
        $this->assertDatabaseCount('usuarios', 6);
        $this->assertDatabaseCount('alunos', 4);
        $this->assertDatabaseCount('professores_orientadores', 1);
        $this->assertDatabaseCount('estagios', 3);

        foreach (User::all() as $usuario) {
            $this->assertTrue(Hash::check('password', $usuario->password));
            $this->postJson('/api/auth/login', ['identifier' => $usuario->email, 'password' => 'password'])
                ->assertOk()->assertJsonPath('data.email', $usuario->email);
        }
        foreach (Documento::all() as $documento) {
            Storage::disk('local')->assertExists($documento->arquivo_path);
            $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($documento->arquivo_path));
        }
        foreach (Estagio::all() as $estagio) {
            app(ContratoEstagioService::class)->validar($estagio);
            $this->assertSame('marcos.vinicius@ifnmg.edu.br', $estagio->orientador->usuario->email);
            $this->assertTrue($estagio->empresa->convenioAtivo());
        }

        $trs = $this->aluno('trs');
        $this->assertFalse(app(PerfilAlunoService::class)->checklist($trs)['completo']);
        $this->assertSame(StatusDocumento::EM_ANALISE, Documento::where('aluno_id', $trs->id)->firstOrFail()->status);
        $kvr = $this->aluno('kvr')->estagios()->firstOrFail();
        $this->assertSame(StatusEstagio::EM_ANALISE, $kvr->status);
        $this->assertSame(2, $kvr->documentos()->where('status', StatusDocumento::AGUARDANDO_ORIENTADOR)->count());
        $grv = $this->aluno('grv')->estagios()->firstOrFail();
        $this->assertSame(StatusEstagio::EM_ANDAMENTO, $grv->status);
        $this->assertSame(72.0, $grv->horasCumpridas());

        $mjrs = $this->aluno('mjrs')->estagios()->firstOrFail();
        $this->assertSame(400.0, $mjrs->horasCumpridas());
        $this->assertTrue(app(PerfilAlunoService::class)->checklist($mjrs->aluno)['completo']);
        $diretor = User::where('email', 'joaquim.neto@ifnmg.edu.br')->firstOrFail();
        $concluido = app(EstagioService::class)->transicionar($mjrs, StatusEstagio::CONCLUIDO, $diretor, null);
        $this->assertTrue($concluido->conclusaoHomologada());
        $pdf = app(PdfGeneratorService::class)->certidao($concluido);
        $this->assertNotNull($pdf->id);
    }

    public function test_reexecutar_preserva_progresso_arquivos_e_outros_usuarios(): void
    {
        Storage::fake('local');
        $outro = User::factory()->create(['password' => 'senha-original']);
        $this->seed(ApresentacaoSeeder::class);
        $kvr = $this->aluno('kvr')->estagios()->firstOrFail();
        $documento = $kvr->documentos()->where('tipo', TipoDocumento::TCE)->firstOrFail();
        $documento->update(['status' => StatusDocumento::NECESSITA_AJUSTES, 'observacoes' => 'Correção feita durante a apresentação.']);
        $arquivos = Storage::disk('local')->allFiles();
        $ids = Documento::orderBy('id')->pluck('id')->all();
        $conta = User::where('email', 'trs@aluno.ifnmg.edu.br')->firstOrFail();
        $conta->update(['password' => 'senha-alterada']);

        $this->seed(ApresentacaoSeeder::class);
        $this->assertDatabaseCount('usuarios', 7);
        $this->assertDatabaseCount('estagios', 3);
        $this->assertSame($ids, Documento::orderBy('id')->pluck('id')->all());
        $this->assertSame($arquivos, Storage::disk('local')->allFiles());
        $this->assertSame(StatusDocumento::NECESSITA_AJUSTES, $documento->fresh()->status);
        $this->assertSame('Correção feita durante a apresentação.', $documento->fresh()->observacoes);
        $this->assertTrue(Hash::check('password', $conta->fresh()->password));
        $this->assertTrue(Hash::check('senha-original', $outro->fresh()->password));
    }

    private function aluno(string $login): Aluno
    {
        return User::where('email', "{$login}@aluno.ifnmg.edu.br")->firstOrFail()->aluno;
    }
}
