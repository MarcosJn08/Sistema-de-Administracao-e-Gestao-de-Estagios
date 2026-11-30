<?php

namespace Database\Seeders;

use App\Models\Candidatura;
use App\Models\User;
use App\Services\ArquivosEmpresaService;
use Database\Seeders\Support\CandidaturasDemo;
use Illuminate\Database\Seeder;
use RuntimeException;

class CandidaturasEmpresaDemoSeeder extends Seeder
{
    private const DIRETORIO = 'curriculos/empresa-demo-existente';

    public function run(ArquivosEmpresaService $arquivos, CandidaturasDemo $candidaturas): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Os dados de demonstração da empresa só podem ser carregados em local/testing.');
        }

        $vagaId = $arquivos->emTransacao(function (array &$gravados) use ($candidaturas): ?int {
            $conta = $this->contaDemo('empresa.demo@example.com', 'empresa');
            $empresa = $conta->empresaConcedente()->lockForUpdate()->first();
            if ($empresa === null) {
                throw new RuntimeException('A conta demo não tem empresa vinculada. Execute php artisan db:seed --class=EmpresaDemoSeeder para criar o cenário completo.');
            }

            if (Candidatura::query()->whereHas('vaga', fn ($query) => $query->where('empresa_id', $empresa->id))
                ->where('curriculo_path', 'like', self::DIRETORIO.'/%')->exists()) {
                return null;
            }

            $aluno = $this->contaDemo('aluno.demo@aluno.ifnmg.edu.br', 'aluno');
            $cursoId = $aluno->aluno()->with('turma')->first()?->turma->curso_id;
            $vaga = $empresa->vagas()->publicadas()
                ->when($cursoId !== null, fn ($query) => $query->where('curso_id', $cursoId))
                ->whereDoesntHave('candidaturas')->orderBy('id')->lockForUpdate()->first();
            if ($vaga === null) {
                throw new RuntimeException('Não há vaga publicada sem candidaturas e compatível com o curso do aluno demo. Nenhum dado foi alterado.');
            }

            $candidaturas->criar($vaga, $aluno, $gravados, self::DIRETORIO);

            return $vaga->id;
        });

        $this->command?->info($vagaId === null
            ? 'As candidaturas de demonstração já foram carregadas. Seus dados foram preservados.'
            : "Três candidaturas demo adicionadas à vaga #{$vagaId}. A empresa, o convênio e as vagas existentes não foram alterados.");
    }

    private function contaDemo(string $email, string $perfil): User
    {
        $usuario = User::query()->where('email', $email)->where('perfil', strtoupper($perfil))->lockForUpdate()->first();
        if ($usuario === null || ! $usuario->canAuthenticate()) {
            throw new RuntimeException("Conta de demonstração indisponível: {$email}. Execute php artisan db:seed --class=AuthDemoSeeder.");
        }

        return $usuario;
    }
}
