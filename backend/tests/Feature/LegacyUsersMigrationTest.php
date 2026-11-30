<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegacyUsersMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_migrations_run_on_a_new_database(): void
    {
        $this->assertFalse(Schema::hasTable('usuarios'));

        $this->migrarBancoCompleto();

        $this->assertTrue(Schema::hasColumns('usuarios', ['nome', 'perfil', 'status']));
        foreach (['name', 'role', 'is_active'] as $legado) {
            $this->assertFalse(Schema::hasColumn('usuarios', $legado));
        }
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertDatabaseCount('usuarios', 0);
    }

    public static function colunasLegadas(): array
    {
        return [
            'com role e is_active' => [true, true],
            'sem role e is_active' => [false, false],
            'somente role' => [true, false],
            'somente is_active' => [false, true],
        ];
    }

    #[DataProvider('colunasLegadas')]
    public function test_migrations_preserve_legacy_accounts(bool $comRole, bool $comIsActive): void
    {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/0001_01_01_000000_create_users_table.php',
        ])->assertSuccessful();

        // Simula a primeira migração registrada quando o projeto ainda criava users.
        Schema::drop('usuarios');
        Schema::create('users', function (Blueprint $table) use ($comRole, $comIsActive): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();

            if ($comRole) {
                $table->string('role', 20)->nullable()->index();
            }

            if ($comIsActive) {
                $table->boolean('is_active')->default(true);
            }
        });

        $contas = [
            ['id' => 17, 'name' => 'Direção de teste', 'email' => 'direcao@example.test', 'role' => 'diretor', 'is_active' => false],
            ['id' => 42, 'name' => 'Professor de teste', 'email' => 'professor@example.test', 'role' => 'professor', 'is_active' => true],
        ];

        foreach ($contas as &$conta) {
            $conta['password'] = password_hash('senha de teste '.$conta['id'], PASSWORD_BCRYPT, ['cost' => 4]);
            $dados = $conta;
            if (! $comRole) {
                unset($dados['role']);
            }
            if (! $comIsActive) {
                unset($dados['is_active']);
            }
            DB::table('users')->insert($dados);
        }
        unset($conta);

        $this->migrarBancoCompleto();

        $this->assertFalse(Schema::hasTable('users'));
        $this->assertDatabaseCount('usuarios', count($contas));
        foreach ($contas as $conta) {
            $this->assertDatabaseHas('usuarios', [
                'id' => $conta['id'],
                'nome' => $conta['name'],
                'email' => $conta['email'],
                'password' => $conta['password'],
                'perfil' => $comRole ? strtoupper($conta['role']) : 'ALUNO',
                'status' => $comIsActive && ! $conta['is_active'] ? 'inativo' : 'ativo',
            ]);
        }
    }

    public function test_upgrade_preserva_credenciais_e_vinculos_e_nao_reativa_contas(): void
    {
        $this->migrarBancoCompleto();
        $professor = User::factory()->professor()->create();
        $desativado = User::factory()->create();
        $inativo = User::factory()->create(['status' => 'inativo']);
        $semPerfil = User::factory()->create(['role' => null]);
        $token = $professor->createToken('emitido-antes-da-migracao');
        $senha = $professor->getAuthPassword();
        $migracao = $this->migracaoConsolidacao();
        $migracao->down();
        $this->assertDatabaseHas('usuarios', ['id' => $professor->id, 'name' => $professor->nome, 'role' => 'professor', 'is_active' => true]);
        DB::table('usuarios')->where('id', $professor->id)->update(['nome' => null, 'perfil' => null, 'name' => 'Nome legado']);
        DB::table('usuarios')->where('id', $desativado->id)->update(['is_active' => false, 'name' => 'Nome legado divergente']);
        DB::table('usuarios')->where('id', $inativo->id)->update(['is_active' => true]);
        $migracao->up();

        $professor->refresh();
        $this->assertSame($senha, $professor->getAuthPassword());
        $this->assertSame('Nome legado', $professor->nome);
        $this->assertSame(UserRole::PROFESSOR, $professor->perfil);
        $this->assertSame('inativo', $desativado->fresh()->status);
        $this->assertSame($desativado->nome, $desativado->fresh()->nome);
        $this->assertFalse($desativado->fresh()->canAuthenticate());
        $this->assertSame('inativo', $inativo->fresh()->status);
        $this->assertSame('inativo', $semPerfil->fresh()->status);
        $this->assertNull($semPerfil->fresh()->perfil);
        $this->withToken($token->plainTextToken)->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('data.name', 'Nome legado')->assertJsonPath('data.role', 'professor');
    }

    public function test_migracao_recusa_perfis_divergentes_sem_remover_colunas(): void
    {
        $this->migrarBancoCompleto();
        $usuario = User::factory()->create();
        $migracao = $this->migracaoConsolidacao();
        $migracao->down();
        DB::table('usuarios')->where('id', $usuario->id)->update(['role' => 'diretor']);

        try {
            $migracao->up();
            $this->fail('A migração deveria interromper diante de perfis divergentes.');
        } catch (\RuntimeException $erro) {
            $this->assertStringContainsString('perfis inválidos ou divergentes', $erro->getMessage());
            $this->assertStringContainsString((string) $usuario->id, $erro->getMessage());
        }
        $this->assertTrue(Schema::hasColumns('usuarios', ['name', 'role', 'is_active']));
        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'perfil' => 'ALUNO', 'role' => 'diretor']);
    }

    public function test_aliases_de_compatibilidade_nao_gravam_colunas_duplicadas(): void
    {
        $this->migrarBancoCompleto();
        $usuario = User::factory()->create(['name' => 'Antes']);
        $usuario->update(['name' => 'Depois', 'role' => 'professor', 'is_active' => false]);
        $usuario->refresh();

        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'nome' => 'Depois', 'perfil' => 'PROFESSOR', 'status' => 'inativo']);
        $this->assertSame('Depois', $usuario->name);
        $this->assertSame('professor', $usuario->role);
        $this->assertFalse($usuario->is_active);
        $usuario->update(['nome' => 'Canônico', 'perfil' => UserRole::ALUNO, 'status' => 'ativo']);
        $this->assertSame(['Canônico', 'aluno', true], [$usuario->name, $usuario->role, $usuario->is_active]);
    }

    private function migracaoConsolidacao(): object
    {
        return require database_path('migrations/2026_11_30_010000_consolidate_usuario_identity_columns.php');
    }

    private function migrarBancoCompleto(): void
    {
        $this->artisan('migrate')->assertSuccessful();

        $esperadas = array_map(
            fn (string $arquivo): string => pathinfo($arquivo, PATHINFO_FILENAME),
            glob(database_path('migrations/*.php')),
        );

        $this->assertEqualsCanonicalizing($esperadas, DB::table('migrations')->pluck('migration')->all());
    }
}
