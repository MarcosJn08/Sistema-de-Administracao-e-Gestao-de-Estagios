<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UsuarioSeeder extends Seeder
{
    public const SENHA_DEMO = 'password123';

    public function run(): void
    {
        if (! User::where('perfil', 'DIRETOR')->exists()) {
            User::factory()->diretor()->create([
                'name' => 'Diretor Geral',
                'email' => 'diretor@ifnmg.edu.br',
                'siape' => '1000001',
                'password' => self::SENHA_DEMO,
            ]);
        }

        if (! User::where('perfil', 'EMPRESA')->exists()) {
            User::factory()->empresa()->create([
                'name' => 'Tech Inovações LTDA',
                'email' => 'contato@techinovacoes.com.br',
                'cnpj' => '11222333000181',
                'password' => self::SENHA_DEMO,
            ]);
        }
    }
}
