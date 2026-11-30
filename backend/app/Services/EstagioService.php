<?php

namespace App\Services;

use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\TipoDocumento;
use App\Models\Aluno;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\ProfessorOrientador;
use App\Models\SupervisorEmpresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EstagioService
{
    public function criar(array $dados): Estagio
    {
        return DB::transaction(function () use ($dados) {
            $empresa = EmpresaConcedente::whereKey($dados['empresa_concedente_id'])->lockForUpdate()->firstOrFail();
            $orientador = isset($dados['professor_orientador_id'])
                ? ProfessorOrientador::whereKey($dados['professor_orientador_id'])->lockForUpdate()->firstOrFail()
                : null;
            $aluno = Aluno::findOrFail($dados['aluno_id']);
            $supervisor = SupervisorEmpresa::findOrFail($dados['supervisor_empresa_id']);
            $this->validarVinculos($empresa, $orientador, $aluno, $supervisor);
            $dados['status'] = StatusEstagio::RASCUNHO;
            $dados['curso_id'] = $aluno->turma->curso_id;
            if (isset($dados['meta_horas_tce'])) {
                app(ContratoEstagioService::class)->validar(new Estagio($dados));
            }

            return Estagio::create($dados);
        });
    }

    public function atualizar(Estagio $estagio, array $dados): Estagio
    {
        return DB::transaction(function () use ($estagio, $dados) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            if ($estagio->estaFinalizado()) {
                throw ValidationException::withMessages(['estagio' => 'Contrato finalizado não pode ser alterado.']);
            }
            $estagio->fill($dados);
            if ($estagio->curso_id === null) {
                $cursoId = $estagio->aluno->turma?->curso_id;
                if (! $cursoId) {
                    throw ValidationException::withMessages(['curso_id' => 'Regularize o vínculo acadêmico do aluno.']);
                }
                $estagio->curso_id = $cursoId;
            }
            if ($estagio->status !== StatusEstagio::RASCUNHO || ($estagio->supervisor_empresa_id && $estagio->modalidade
                && $estagio->data_inicio && $estagio->data_termino && $estagio->carga_horaria_diaria
                && $estagio->carga_horaria_semanal && $estagio->meta_horas_tce)) {
                app(ContratoEstagioService::class)->validar($estagio);
            }
            $estagio->save();

            return $estagio;
        }, 3);
    }

    private function validarVinculos(EmpresaConcedente $empresa, ?ProfessorOrientador $orientador, Aluno $aluno, SupervisorEmpresa $supervisor): void
    {
        if (! $aluno->turma?->curso || ! $aluno->usuario) {
            throw ValidationException::withMessages(['aluno_id' => 'Aluno precisa possuir vínculos acadêmicos completos.']);
        }
        if ($orientador && ! $orientador->usuario) {
            throw ValidationException::withMessages(['aluno_id' => 'Orientador precisa possuir vínculos completos.']);
        }
        if (! $empresa->convenioAtivo()) {
            throw ValidationException::withMessages(['empresa_concedente_id' => 'A empresa não possui convênio ativo.']);
        }
        if ($supervisor->empresa_concedente_id !== $empresa->id) {
            throw ValidationException::withMessages(['supervisor_empresa_id' => 'O supervisor não pertence à empresa.']);
        }
        $alunoAtivo = ($aluno->usuario->status instanceof \BackedEnum ? $aluno->usuario->status->value : $aluno->usuario->status) === 'ativo';
        $turmaAtiva = ($aluno->turma->status instanceof \BackedEnum ? $aluno->turma->status->value : $aluno->turma->status) === 'ativa';
        $cursoAtivo = ($aluno->turma->curso->status instanceof \BackedEnum ? $aluno->turma->curso->status->value : $aluno->turma->curso->status) === 'ativo';

        if (($orientador && ! $orientador->contaAtiva()) || ! $alunoAtivo || ! $turmaAtiva || ! $cursoAtivo) {
            throw ValidationException::withMessages(['estagio' => 'Aluno, orientador, curso e turma devem estar ativos.']);
        }
        if ($orientador && ! $orientador->podeOrientarMais()) {
            throw ValidationException::withMessages(['professor_orientador_id' => 'O professor atingiu o limite de orientados.']);
        }
    }

    public function transicionar(Estagio $estagio, StatusEstagio $destino, User $autor, ?string $motivo): Estagio
    {
        return DB::transaction(function () use ($estagio, $destino, $autor, $motivo) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            $origem = $estagio->status;
            $concluindo = $destino === StatusEstagio::CONCLUIDO;
            $homologandoConclusao = $concluindo && $autor->temPerfil('DIRETOR');
            if ($concluindo) {
                $habilidade = $autor->temPerfil('ALUNO') ? 'submit' : 'transition';
                Gate::forUser($autor)->authorize($habilidade, $estagio);
                if ($estagio->conclusaoHomologada() || ($origem === StatusEstagio::CONCLUIDO && ! $homologandoConclusao)) {
                    return $estagio;
                }
            }
            $encerrando = in_array($destino, [StatusEstagio::ENCERRADO, StatusEstagio::CANCELADO_DESVIO_FUNCAO], true);
            if ($encerrando) {
                $habilidade = $destino === StatusEstagio::CANCELADO_DESVIO_FUNCAO ? 'cancelarDesvioFuncao' : 'transition';
                Gate::forUser($autor)->authorize($habilidade, $estagio);
                if (! $motivo) {
                    throw ValidationException::withMessages(['motivo' => 'Informe o motivo do encerramento.']);
                }
                if ($origem === $destino) {
                    return $estagio;
                }
            }
            $permitidos = match ($origem) {
                StatusEstagio::RASCUNHO => [StatusEstagio::EM_ANALISE, StatusEstagio::EM_ANDAMENTO, StatusEstagio::ENCERRADO],
                StatusEstagio::EM_ANALISE => [StatusEstagio::EM_ANDAMENTO, StatusEstagio::ENCERRADO, StatusEstagio::CANCELADO_DESVIO_FUNCAO],
                StatusEstagio::EM_ANDAMENTO => [StatusEstagio::CONCLUIDO, StatusEstagio::ENCERRADO, StatusEstagio::CANCELADO_DESVIO_FUNCAO],
                StatusEstagio::CONCLUIDO => [StatusEstagio::CONCLUIDO],
                default => [],
            };
            if (! in_array($destino, $permitidos, true)) {
                throw ValidationException::withMessages(['status' => 'Transição de status não permitida.']);
            }
            if ($destino === StatusEstagio::EM_ANDAMENTO) {
                app(ContratoEstagioService::class)->validar($estagio);
                if ($estagio->professor_orientador_id === null) {
                    throw ValidationException::withMessages(['professor_orientador_id' => 'Vincule um orientador antes de ativar o estágio.']);
                }
                if ($estagio->data_termino->isBefore(today())) {
                    throw ValidationException::withMessages(['data_termino' => 'Não é possível ativar um estágio cujo período já terminou.']);
                }
                $empresa = EmpresaConcedente::whereKey($estagio->empresa_concedente_id)->lockForUpdate()->firstOrFail();
                $orientador = ProfessorOrientador::whereKey($estagio->professor_orientador_id)->lockForUpdate()->firstOrFail();
                $this->validarVinculos($empresa, $orientador, $estagio->aluno, $estagio->supervisor);
                $tipos = [TipoDocumento::TCE->value, TipoDocumento::PLANO_ATIVIDADES->value];
                $aprovados = $estagio->documentos()->where('status', StatusDocumento::DEFERIDO)->whereIn('tipo', $tipos)->distinct()->count('tipo');
                if ($aprovados !== count($tipos)) {
                    throw ValidationException::withMessages(['documentos' => 'A ativação exige o TCE e o plano de estágio aprovados.']);
                }
            }
            if ($concluindo && $origem !== StatusEstagio::CONCLUIDO) {
                $tiposFinais = [
                    TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES, TipoDocumento::RELATORIO_ESTAGIO,
                    TipoDocumento::AVALIACAO_ALUNO, TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA,
                ];
                $aprovados = $estagio->documentos()->whereIn('tipo', $tiposFinais)
                    ->where('status', StatusDocumento::DEFERIDO)->distinct()->count('tipo');
                if (! $estagio->meta_horas_tce || $estagio->horasCumpridas() < (float) $estagio->meta_horas_tce || $aprovados !== count($tiposFinais)) {
                    throw ValidationException::withMessages(['status' => 'A conclusão exige a meta de horas do TCE e todos os documentos do estágio concluídos.']);
                }
            }
            if ($homologandoConclusao) {
                // Vínculos já concluídos podem ter o relatório aprovado no fluxo anterior ao catálogo.
                $relatorio = $estagio->documentos()->where('tipo', TipoDocumento::RELATORIO_ESTAGIO)->latest('id')->first();
                $relatorioAprovado = $relatorio
                    ? $relatorio->status === StatusDocumento::DEFERIDO
                    : ($origem === StatusEstagio::CONCLUIDO && $estagio->relatorio()->where('aprovado', true)->exists());
                if (! $relatorioAprovado || $estagio->aluno->cargaHorariaRestante() > 0) {
                    throw ValidationException::withMessages(['status' => 'A homologação exige relatório aprovado e carga horária do curso cumprida.']);
                }
                $estagio->forceFill([
                    'homologado_em' => now(),
                    'homologado_por' => $autor->id,
                    'horas_homologadas' => $estagio->horasCumpridas(),
                ]);
            }
            if (in_array($destino, [StatusEstagio::EM_ANALISE, StatusEstagio::EM_ANDAMENTO], true)) {
                app(ContratoEstagioService::class)->validar($estagio);
            }
            if ($encerrando) {
                $estagio->fill(['encerrado_em' => now(), 'motivo_encerramento' => $motivo]);
            }
            $estagio->update(['status' => $destino]);
            DB::table('historico_estagios')->insert(['estagio_id' => $estagio->id, 'usuario_id' => $autor->id, 'status_anterior' => $origem->value, 'status_novo' => $destino->value, 'motivo' => $motivo, 'created_at' => now()]);

            return $estagio;
        }, 3);
    }
}
