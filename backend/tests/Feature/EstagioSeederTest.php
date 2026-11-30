<?php

namespace Tests\Feature;

use App\Enums\StatusEstagio;
use App\Models\Estagio;
use App\Models\User;
use App\Services\ContratoEstagioService;
use Database\Seeders\ApresentacaoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EstagioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EstagioSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_consistent_links_without_existing_records(): void
    {
        $estagio = Estagio::factory()->trintaHoras()->create();
        $this->assertSame($estagio->aluno->turma->curso_id, $estagio->curso_id);
        $this->assertSame($estagio->supervisor->empresa_concedente_id, $estagio->empresa_concedente_id);
        $this->assertSame('30.00', $estagio->carga_horaria_semanal);
        $this->assertSame(StatusEstagio::RASCUNHO, $estagio->status);
        app(ContratoEstagioService::class)->validar($estagio);
    }

    public function test_seeder_is_repeatable_and_preserves_existing_contract_edits(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('usuarios', 23);
        foreach (User::all() as $usuario) {
            $apresentacao = in_array($usuario->email, [
                'trs@aluno.ifnmg.edu.br', 'kvr@aluno.ifnmg.edu.br', 'grv@aluno.ifnmg.edu.br', 'mjrs@aluno.ifnmg.edu.br',
                'marcos.vinicius@ifnmg.edu.br', 'joaquim.neto@ifnmg.edu.br',
            ], true);
            $this->assertTrue(Hash::check($apresentacao ? ApresentacaoSeeder::SENHA : 'password123', $usuario->password));
        }
        $this->assertDatabaseCount('alunos', 14);
        $this->assertDatabaseCount('professores_orientadores', 6);
        $this->assertDatabaseCount('empresas_concedentes', 2);
        $this->assertDatabaseCount('cursos', 3);
        $this->assertDatabaseCount('turmas', 3);
        $estagio = Estagio::firstOrFail();
        $estagio->update(['cargo' => 'Cargo alterado pelo usuário']);
        $users = User::count();
        $documentos = \App\Models\Documento::orderBy('id')->pluck('id')->all();
        $this->seed(EstagioSeeder::class);
        $this->assertDatabaseCount('estagios', 8);
        $this->assertSame($users, User::count());
        $this->assertSame($documentos, \App\Models\Documento::orderBy('id')->pluck('id')->all());
        $this->assertSame('Cargo alterado pelo usuário', $estagio->fresh()->cargo);
        foreach (Estagio::all() as $contrato) {
            app(ContratoEstagioService::class)->validar($contrato);
            $this->assertNotNull($contrato->apolice);
            $this->assertNotNull($contrato->plano);
            $documentosEsperados = match ($contrato->aluno->usuario->email) {
                'mjrs@aluno.ifnmg.edu.br' => 6,
                'kvr@aluno.ifnmg.edu.br', 'grv@aluno.ifnmg.edu.br' => 2,
                default => 3,
            };
            $this->assertSame($documentosEsperados, $contrato->documentos()->count());
            if (! str_starts_with($contrato->aluno->matricula, 'APRES')) {
                $this->assertNotNull($contrato->supervisor->usuario_id);
            }
        }
    }
}
