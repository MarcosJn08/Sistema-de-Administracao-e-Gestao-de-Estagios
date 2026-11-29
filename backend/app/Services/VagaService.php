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
use Carbon\CarbonImmutable;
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
            $this->validarPeriodoECalcularHoras($empresa, $dados);
            $curso = $this->exigirCursoAtivo($dados['curso_id']);
            $dados['modalidade_estagio'] ??= $curso->modalidade_estagio === 'supervisionado_campo' ? 'SUPERVISIONADO_CAMPO' : 'ORIENTADO';
            $dados = $this->prepararSupervisor($empresa, $dados);

            return Vaga::create([...$dados, 'empresa_id' => $empresa->id, 'beneficios' => $dados['beneficios'] ?? []]);
        }, attempts: 3);
    }

    public function atualizar(Vaga $vaga, User $usuario, array $dados): Vaga
    {
        return DB::transaction(function () use ($vaga, $usuario, $dados): Vaga {
            [$empresa, $registro] = $this->bloquear($vaga, $usuario);
            $this->validarPeriodoECalcularHoras($empresa, $dados, $registro);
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
                $curso = $this->exigirCursoAtivo($dados['curso_id']);
                $dados['modalidade_estagio'] ??= $curso->modalidade_estagio === 'supervisionado_campo' ? 'SUPERVISIONADO_CAMPO' : 'ORIENTADO';
            } elseif ($registro->modalidade_estagio === null) {
                $curso = Curso::findOrFail($registro->curso_id);
                $dados['modalidade_estagio'] ??= $curso->modalidade_estagio === 'supervisionado_campo' ? 'SUPERVISIONADO_CAMPO' : 'ORIENTADO';
            }
            $dados = $this->prepararSupervisor($registro->empresa, $dados);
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
                $dadosPeriodo = [];
                $this->validarPeriodoECalcularHoras($empresa, $dadosPeriodo, $registro);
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

    private function exigirCursoAtivo(int $id): Curso
    {
        $curso = Curso::query()->lockForUpdate()->find($id);
        if ($curso?->status !== StatusCurso::ATIVO) {
            throw ValidationException::withMessages(['curso_id' => 'Selecione um curso ativo.']);
        }

        return $curso;
    }

    private function validarPeriodoECalcularHoras(EmpresaConcedente $empresa, array &$dados, ?Vaga $vaga = null): void
    {
        $inicio = $dados['data_inicio_prevista'] ?? $vaga?->data_inicio_prevista?->toDateString();
        $termino = $dados['data_termino_prevista'] ?? $vaga?->data_termino_prevista?->toDateString();
        if (isset($dados['carga_horaria_diaria'])) {
            $dados['carga_horaria_semanal'] = round(5 * (float) $dados['carga_horaria_diaria'], 2);
        }
        if ($inicio && $termino) {
            $convenio = $empresa->convenio;
            if (! $convenio?->data_inicio || ! $convenio->data_vencimento
                || $inicio < $convenio->data_inicio->toDateString() || $termino > $convenio->data_vencimento->toDateString()) {
                throw ValidationException::withMessages(['data_inicio_prevista' => 'O início e o término previstos devem estar dentro da vigência do convênio.']);
            }
            $horasDia = $dados['carga_horaria_diaria'] ?? $vaga?->carga_horaria_diaria;
            if ($horasDia !== null) {
                $diasUteis = 0;
                for ($dia = CarbonImmutable::parse($inicio); $dia->toDateString() <= $termino; $dia = $dia->addDay()) {
                    if ($dia->isWeekday()) $diasUteis++;
                }
                if ($diasUteis === 0) {
                    throw ValidationException::withMessages(['data_termino_prevista' => 'O período precisa incluir ao menos um dia útil.']);
                }
                $dados['meta_horas_tce'] = round($diasUteis * (float) $horasDia, 2);
            }
        }
    }

    private function prepararSupervisor(EmpresaConcedente $empresa, array $dados): array
    {
        if (isset($dados['supervisor_empresa_id'])) {
            if (! $empresa->supervisores()->whereKey($dados['supervisor_empresa_id'])->exists()) {
                throw ValidationException::withMessages(['supervisor_empresa_id' => 'Selecione um supervisor desta empresa.']);
            }
            unset($dados['supervisor']);

            return $dados;
        }
        if (! isset($dados['supervisor'])) {
            return $dados;
        }

        $supervisor = $empresa->supervisores()->firstOrNew(['email' => $dados['supervisor']['email']]);
        $supervisor->fill($dados['supervisor']);
        $supervisor->save();
        $dados['supervisor_empresa_id'] = $supervisor->id;
        unset($dados['supervisor']);

        return $dados;
    }

    /** @return array{EmpresaConcedente, Vaga} */
    private function bloquear(Vaga $vaga, User $usuario): array
    {
        $empresa = $usuario->empresaConcedente()->lockForUpdate()->firstOrFail();
        $registro = Vaga::query()->where('empresa_id', $empresa->id)->lockForUpdate()->findOrFail($vaga->id);

        return [$empresa, $registro];
    }
}
