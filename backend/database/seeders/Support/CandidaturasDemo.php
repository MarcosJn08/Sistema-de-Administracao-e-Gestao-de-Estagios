<?php

namespace Database\Seeders\Support;

use App\Enums\StatusCandidatura;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Convenio;
use App\Models\Turma;
use App\Models\User;
use App\Models\Vaga;
use Illuminate\Support\Str;
use RuntimeException;

final class CandidaturasDemo
{
    /** @param list<string> $gravados */
    public function criar(Vaga $vaga, User $contaAluno, array &$gravados, string $diretorio = 'curriculos'): void
    {
        $aluno = $contaAluno->aluno()->with('turma')->first();
        if ($aluno !== null && $aluno->turma->curso_id !== $vaga->curso_id) {
            throw new RuntimeException('A vaga de demonstração deve ser do mesmo curso do aluno demo.');
        }

        $turma = $vaga->curso->turmas()->firstOrCreate([
            'nome' => 'Turma de demonstração SAGE',
            'ano' => Convenio::hoje()->year,
            'semestre' => 1,
        ], ['turno' => 'noturno']);
        $aluno ??= Aluno::factory()->create([
            'usuario_id' => $contaAluno->id,
            'turma_id' => $turma->id,
            'cpf' => '12345678909',
        ]);

        $candidatos = [
            [$aluno, StatusCandidatura::EM_ANALISE],
            [$this->criarCandidato($turma, 2, '11144477735'), StatusCandidatura::APROVADO],
            [$this->criarCandidato($turma, 3, '39053344705'), StatusCandidatura::REPROVADO],
        ];
        $conteudo = PdfDemo::conteudo('Curriculo demonstrativo - nao contem dados pessoais');
        foreach ($candidatos as [$candidato, $status]) {
            Candidatura::factory()->comStatus($status)->create([
                'vaga_id' => $vaga->id,
                'aluno_id' => $candidato->id,
                'curriculo_path' => PdfDemo::gravar($diretorio, $conteudo, $gravados),
            ]);
        }
    }

    private function criarCandidato(Turma $turma, int $numero, string $cpf): Aluno
    {
        $usuario = User::factory()->create([
            'name' => "Candidato de demonstração {$numero}",
            'email' => "candidato{$numero}.empresa.demo@aluno.ifnmg.edu.br",
            'matricula' => "20269999999{$numero}",
            'password' => Str::random(48),
            'is_active' => false,
        ]);

        return Aluno::factory()->create([
            'usuario_id' => $usuario->id,
            'turma_id' => $turma->id,
            'cpf' => $cpf,
        ]);
    }
}
