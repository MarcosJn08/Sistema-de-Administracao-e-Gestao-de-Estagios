<?php

namespace App\Services;

use App\Enums\StatusCandidatura;
use App\Models\Candidatura;
use App\Models\Curso;
use App\Models\EmpresaConcedente;
use App\Models\Turma;
use App\Models\User;
use App\Models\Vaga;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class CandidaturaService
{
    public function __construct(private readonly ArquivosCandidaturaService $arquivos) {}

    public function candidatar(User $usuario, Vaga $vaga, array $dados): Candidatura
    {
        $gravados = [];

        try {
            return DB::transaction(function () use ($usuario, $vaga, $dados, &$gravados): Candidatura {
                // Mesma ordem de bloqueio que a gestão de vagas: empresa, vaga, curso.
                $empresa = EmpresaConcedente::query()->lockForUpdate()->findOrFail($vaga->empresa_id);
                $registro = $empresa->vagas()->lockForUpdate()->findOrFail($vaga->id);
                $empresa->setRelation('convenio', $empresa->convenio()->lockForUpdate()->first());
                $registro->setRelation('empresa', $empresa);
                $registro->setRelation('curso', Curso::query()->lockForUpdate()->findOrFail($registro->curso_id));

                $aluno = $usuario->aluno()->lockForUpdate()->first();
                if ($aluno) {
                    $aluno->setRelation('turma', Turma::query()->lockForUpdate()->find($aluno->turma_id));
                }
                Gate::forUser($usuario)->authorize('create', [Candidatura::class, $registro, $aluno]);
                $curriculo = $dados['curriculo'] ?? null;
                if ($registro->curriculo_obrigatorio && $curriculo === null) {
                    throw ValidationException::withMessages(['curriculo' => 'Esta vaga exige o envio de um currículo em PDF.']);
                }

                $candidatura = $registro->candidaturas()->firstOrNew(['aluno_id' => $aluno->id]);
                if ($candidatura->exists) {
                    $anteriores = $candidatura->anexos()->pluck('path')->all();
                    if ($candidatura->curriculo_path) {
                        $anteriores[] = $candidatura->curriculo_path;
                    }
                    $candidatura->anexos()->delete();
                    DB::afterCommit(static function () use ($anteriores) {
                        rescue(fn () => Storage::disk('local')->delete($anteriores));
                    });
                }
                $candidatura->fill([
                    'status' => StatusCandidatura::EM_ANALISE,
                    'carta_apresentacao' => $dados['carta_apresentacao'],
                    'curriculo_path' => $curriculo === null ? null : $this->arquivos->salvarCurriculo($curriculo, $gravados),
                    'data_candidatura' => now(),
                    'habilidades' => $dados['habilidades'] ?? [],
                    'resumo' => $dados['resumo'] ?? null,
                    'experiencia' => $dados['experiencia'] ?? null,
                ])->save();
                foreach ($dados['anexos'] ?? [] as $anexo) {
                    $this->arquivos->salvarAnexo($candidatura, $anexo, $gravados);
                }

                return $candidatura->setRelation('vaga', $registro)->load(['anexos', 'aluno.turma.curso']);
            });
        } catch (Throwable $error) {
            if ($gravados !== []) {
                Storage::disk('local')->delete($gravados);
            }

            throw $error;
        }
    }

    public function consulta(User $usuario, array $filtros): Builder
    {
        return Candidatura::query()->whereHas('aluno', fn (Builder $q) => $q->where('usuario_id', $usuario->id))
            ->with(['vaga.empresa.convenio', 'vaga.curso', 'anexos', 'aluno.turma.curso'])
            ->when(isset($filtros['vaga_id']), fn (Builder $q) => $q->where('vaga_id', $filtros['vaga_id']))
            ->when(isset($filtros['status']), fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when($filtros['excluir_aprovadas'] ?? false, fn (Builder $q) => $q->where('status', '!=', StatusCandidatura::APROVADO))
            ->when(isset($filtros['busca']), fn (Builder $q) => $q->whereHas('vaga', fn (Builder $vaga) => VagaService::buscar($vaga, $filtros['busca'])))
            ->latest('data_candidatura')->latest('id');
    }
}
