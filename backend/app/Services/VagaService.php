<?php

namespace App\Services;

use App\Enums\StatusCandidatura;
use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use App\Models\Candidatura;
use App\Models\Curso;
use App\Models\EmpresaConcedente;
use App\Models\User;
use App\Models\Vaga;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VagaService
{
    public function consulta(User $usuario): Builder
    {
        return Vaga::query()->whereHas('empresa', fn (Builder $q) => $q->where('user_id', $usuario->id));
    }

    public function filtrar(Builder $query, array $filtros): Builder
    {
        return $query
            ->when(isset($filtros['status']), fn ($q) => $q->where('status', $filtros['status']))
            ->when(isset($filtros['area']), fn ($q) => $q->where('area', $filtros['area']))
            ->when(isset($filtros['busca']), fn ($q) => $q->whereRaw("LOWER(titulo) LIKE ? ESCAPE '!'", [self::termoBusca($filtros['busca'])]));
    }

    public static function termoBusca(string $termo): string
    {
        return '%'.strtr(Str::lower(trim($termo)), ['!' => '!!', '_' => '!_', '%' => '!%']).'%';
    }

    public static function buscar(Builder $vagas, string $termo): Builder
    {
        $busca = self::termoBusca($termo);

        return $vagas->where(fn (Builder $q) => $q
            ->whereRaw("LOWER(titulo) LIKE ? ESCAPE '!'", [$busca])
            ->orWhereRaw("LOWER(area) LIKE ? ESCAPE '!'", [$busca])
            ->orWhereHas('empresa', fn (Builder $empresa) => $empresa
                ->whereRaw("LOWER(razao_social) LIKE ? ESCAPE '!'", [$busca])
                ->orWhereRaw("LOWER(nome_fantasia) LIKE ? ESCAPE '!'", [$busca])));
    }

    public function metricas(Builder $vagas): array
    {
        $candidaturas = Candidatura::query()->whereIn('vaga_id', (clone $vagas)->select('vagas.id'))
            ->selectRaw('status, COUNT(*) AS quantidade')->groupBy('status')->pluck('quantidade', 'status');

        return [
            'vagas_ativas' => (clone $vagas)->publicadas()->count(),
            'candidatos_totais' => (int) $candidaturas->sum(),
            'em_analise' => (int) $candidaturas->get(StatusCandidatura::EM_ANALISE->value, 0),
            'aprovados' => (int) $candidaturas->get(StatusCandidatura::APROVADO->value, 0),
            'reprovados' => (int) $candidaturas->get(StatusCandidatura::REPROVADO->value, 0),
        ];
    }

    public function cadastrar(User $usuario, array $dados): Vaga
    {
        return DB::transaction(function () use ($usuario, $dados): Vaga {
            $empresa = $usuario->empresaConcedente()->lockForUpdate()->firstOrFail();
            $this->exigirCursoAtivo($dados['curso_id']);

            return Vaga::create([...$dados, 'empresa_id' => $empresa->id, 'beneficios' => $dados['beneficios'] ?? []]);
        }, attempts: 3);
    }

    public function atualizar(Vaga $vaga, User $usuario, array $dados): Vaga
    {
        return DB::transaction(function () use ($vaga, $usuario, $dados): Vaga {
            [, $registro] = $this->bloquear($vaga, $usuario);
            if ($registro->status === StatusVaga::ENCERRADA) {
                throw ValidationException::withMessages(['status' => 'Uma vaga encerrada não pode ser editada.']);
            }
            if (isset($dados['curso_id']) && (int) $dados['curso_id'] !== $registro->curso_id && $registro->candidaturas()->exists()) {
                throw ValidationException::withMessages(['curso_id' => 'Não é possível trocar o curso de uma vaga com candidaturas.']);
            }
            if (isset($dados['quantidade']) && (int) $dados['quantidade'] < $registro->quantidade
                && (int) $dados['quantidade'] < $registro->candidaturasAprovadas()->count()) {
                throw ValidationException::withMessages(['quantidade' => 'A quantidade de vagas não pode ser menor que o número de candidatos aprovados.']);
            }
            if (isset($dados['curso_id'])) {
                $this->exigirCursoAtivo($dados['curso_id']);
            }
            $registro->update($dados);

            return $registro;
        }, attempts: 3);
    }

    public function mudarStatus(Vaga $vaga, User $usuario, StatusVaga $destino): Vaga
    {
        return DB::transaction(function () use ($vaga, $usuario, $destino): Vaga {
            [$empresa, $registro] = $this->bloquear($vaga, $usuario);
            if ($destino === StatusVaga::ATIVA) {
                if (! $empresa->convenio?->estaVigente()) {
                    throw ValidationException::withMessages(['status' => 'É necessário ter um convênio homologado e vigente para publicar vagas.']);
                }
                $this->exigirCursoAtivo($registro->curso_id);
            }
            if ($registro->status === $destino) {
                return $registro;
            }
            if (! $registro->status->permite($destino)) {
                throw ValidationException::withMessages(['status' => 'Essa mudança de status não é permitida.']);
            }
            $registro->status = $destino;
            if ($destino === StatusVaga::ATIVA && $registro->data_publicacao === null) {
                $registro->data_publicacao = now();
            }
            $registro->save();

            return $registro;
        }, attempts: 3);
    }

    private function exigirCursoAtivo(int $id): void
    {
        $curso = Curso::query()->lockForUpdate()->find($id);
        if ($curso?->status !== StatusCurso::ATIVO) {
            throw ValidationException::withMessages(['curso_id' => 'Selecione um curso ativo.']);
        }
    }

    /** @return array{EmpresaConcedente, Vaga} */
    private function bloquear(Vaga $vaga, User $usuario): array
    {
        $empresa = $usuario->empresaConcedente()->lockForUpdate()->firstOrFail();
        $registro = Vaga::query()->where('empresa_id', $empresa->id)->lockForUpdate()->findOrFail($vaga->id);

        return [$empresa, $registro];
    }
}
