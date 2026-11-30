<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERFIS = ['ALUNO', 'PROFESSOR', 'DIRETOR', 'EMPRESA'];

    private const LEGADOS = ['name', 'role', 'is_active'];

    public function up(): void
    {
        $legados = array_filter(self::LEGADOS, fn (string $coluna) => Schema::hasColumn('usuarios', $coluna));
        $campos = ['id', 'nome', 'perfil', 'status', 'deleted_at', ...$legados];

        // Nunca converta uma divergência de perfil em uma concessão automática de acesso.
        $conflitos = [];
        foreach (DB::table('usuarios')->select($campos)->lazyById() as $usuario) {
            $perfil = $this->normalizarPerfil($usuario->perfil);
            $role = $this->normalizarPerfil($usuario->role ?? null);
            if (($perfil !== null && ! in_array($perfil, self::PERFIS, true))
                || ($role !== null && ! in_array($role, self::PERFIS, true))
                || ($perfil !== null && $role !== null && $perfil !== $role)) {
                $conflitos[] = $usuario->id;
                if (count($conflitos) === 20) {
                    break;
                }
            }
        }
        if ($conflitos !== []) {
            throw new RuntimeException('Resolva os perfis inválidos ou divergentes antes de migrar. IDs de usuários: '.implode(', ', $conflitos));
        }

        // Uma conta sem perfil fica sem autorização, em vez de herdar um perfil padrão do banco.
        Schema::table('usuarios', fn (Blueprint $table) => $table->string('perfil', 20)->nullable()->change());

        DB::transaction(function () use ($campos): void {
            foreach (DB::table('usuarios')->select($campos)->lazyById() as $usuario) {
                $perfil = $this->normalizarPerfil($usuario->perfil) ?? $this->normalizarPerfil($usuario->role ?? null);
                $nome = trim((string) $usuario->nome) !== '' ? $usuario->nome : ($usuario->name ?? $usuario->nome);
                $ativo = $perfil !== null && $usuario->deleted_at === null
                    && $usuario->status === 'ativo' && (! isset($usuario->is_active) || (bool) $usuario->is_active);
                $status = $ativo ? 'ativo' : 'inativo';

                if ($nome !== $usuario->nome || $perfil !== $usuario->perfil || $status !== $usuario->status) {
                    DB::table('usuarios')->where('id', $usuario->id)->update(compact('nome', 'perfil', 'status'));
                }
            }
        });

        foreach (Schema::getIndexes('usuarios') as $indice) {
            if ($indice['columns'] === ['role']) {
                Schema::table('usuarios', fn (Blueprint $table) => $table->dropIndex($indice['name']));
            }
        }

        Schema::table('usuarios', function (Blueprint $table) use ($legados): void {
            if ($legados !== []) {
                $table->dropColumn(array_values($legados));
            }
            $table->index('perfil', 'usuarios_perfil_canonico_index');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropIndex('usuarios_perfil_canonico_index');
            $table->string('name')->nullable();
            $table->string('role', 20)->nullable()->index();
            $table->boolean('is_active')->default(true);
        });

        DB::table('usuarios')->update([
            'name' => DB::raw('nome'),
            'role' => DB::raw('LOWER(perfil)'),
            'is_active' => DB::raw("CASE WHEN status = 'ativo' THEN 1 ELSE 0 END"),
        ]);
    }

    private function normalizarPerfil(?string $perfil): ?string
    {
        $perfil = strtoupper(trim((string) $perfil));

        return $perfil === '' ? null : $perfil;
    }
};
