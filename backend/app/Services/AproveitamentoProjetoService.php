<?php

namespace App\Services;

use App\Enums\StatusAproveitamentoProjeto;
use App\Models\Aluno;
use App\Models\AproveitamentoProjeto;
use App\Models\Estagio;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AproveitamentoProjetoService
{
    public function solicitar(Estagio $estagio, array $dados): AproveitamentoProjeto
    {
        $curso = $estagio->curso ?? $estagio->aluno->curso;
        if (! $curso?->permite_aproveitamento_projetos) {
            throw ValidationException::withMessages(['curso' => 'O curso do estágio não permite aproveitamento de projetos.']);
        }

        $arquivos = [];
        try {
            foreach (['certificado', 'declaracao_horas'] as $campo) {
                $caminho = $dados[$campo]->store("estagios/{$estagio->id}/aproveitamento-projetos", 'local');
                if ($caminho === false) {
                    throw new RuntimeException('Não foi possível armazenar os anexos do projeto.');
                }
                $arquivos[$campo.'_path'] = $caminho;
            }

            return $estagio->aproveitamentosProjetos()->create([
                'titulo' => $dados['titulo'],
                'tipo' => $dados['tipo'],
                'horas_solicitadas' => $dados['horas_solicitadas'],
                ...$arquivos,
            ]);
        } catch (Throwable $erro) {
            Storage::disk('local')->delete(array_values($arquivos));

            throw $erro;
        }
    }

    public function listar(Aluno $aluno): array
    {
        return [
            'solicitacoes' => $aluno->aproveitamentosProjetos()->latest('aproveitamentos_projetos.id')->get()->makeHidden('laravel_through_key'),
            'progresso' => $this->progresso($aluno),
        ];
    }

    public function analisar(AproveitamentoProjeto $solicitacao, User $autor, array $dados): array
    {
        $alunoId = $solicitacao->estagio()->value('aluno_id');

        return DB::transaction(function () use ($alunoId, $solicitacao, $autor, $dados): array {
            // Todas as análises do mesmo aluno passam pelo mesmo bloqueio, inclusive em estágios distintos.
            $aluno = Aluno::query()->lockForUpdate()->findOrFail($alunoId);
            $solicitacao = AproveitamentoProjeto::query()->lockForUpdate()->findOrFail($solicitacao->id);
            if ($solicitacao->status !== StatusAproveitamentoProjeto::PENDENTE) {
                throw ValidationException::withMessages(['status' => 'Esta solicitação já foi analisada.']);
            }

            $status = StatusAproveitamentoProjeto::from($dados['status']);
            $horas = 0.0;
            if ($status === StatusAproveitamentoProjeto::HOMOLOGADO) {
                $horas = (float) $dados['horas_homologadas'];
                if ($horas > $solicitacao->horas_solicitadas) {
                    throw ValidationException::withMessages(['horas_homologadas' => 'As horas homologadas não podem exceder as horas solicitadas.']);
                }
                if (round($aluno->horasProjetosHomologadas() + $horas, 2) > AproveitamentoProjeto::LIMITE_HORAS) {
                    throw ValidationException::withMessages(['horas_homologadas' => 'O total homologado para o aluno não pode ultrapassar 40 horas.']);
                }
            }

            $solicitacao->update([
                'status' => $status,
                'parecer' => $dados['parecer'],
                'horas_homologadas' => $horas,
                'analisado_por' => $autor->id,
                'analisado_em' => now(),
            ]);

            DB::afterCommit(fn () => Cache::forget("dashboard:aluno:{$aluno->id}"));

            return ['solicitacao' => $solicitacao, 'progresso' => $this->progresso($aluno)];
        }, 3);
    }

    private function progresso(Aluno $aluno): array
    {
        $aluno->loadSum('aproveitamentosProjetosHomologados as horas_projetos_homologadas', 'aproveitamentos_projetos.horas_homologadas');

        return [
            'horas_curriculares' => $aluno->carga_horaria_cumprida,
            'horas_exigidas' => $aluno->cargaHorariaExigida(),
            'horas_projetos_homologadas' => $aluno->horasProjetosHomologadas(),
            'limite_horas_projetos' => AproveitamentoProjeto::LIMITE_HORAS,
        ];
    }
}
