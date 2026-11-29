<?php

namespace App\Services;

use App\Enums\StatusEstagio;
use App\Models\Estagio;
use App\Models\ProfessorOrientador;
use App\Models\SolicitacaoOrientacao;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SolicitacaoOrientacaoService
{
    public function solicitar(User $aluno, Estagio $estagio, int $orientadorId): SolicitacaoOrientacao
    {
        return DB::transaction(function () use ($aluno, $estagio, $orientadorId) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            abort_unless($aluno->temPerfil('ALUNO') && $estagio->aluno?->usuario_id === $aluno->id, 403);
            if (! $estagio->candidatura_id || $estagio->status !== StatusEstagio::RASCUNHO || $estagio->professor_orientador_id) {
                throw ValidationException::withMessages(['estagio' => 'Este estágio não está aguardando a escolha de orientador.']);
            }
            if (SolicitacaoOrientacao::where('estagio_id', $estagio->id)->where('status', 'PENDENTE')->exists()) {
                throw ValidationException::withMessages(['orientador' => 'Já existe uma solicitação aguardando resposta.']);
            }
            $orientador = ProfessorOrientador::with('usuario')->find($orientadorId);
            if (! $orientador?->contaAtiva() || ! $orientador->podeOrientarMais()) {
                throw ValidationException::withMessages(['orientador' => 'Selecione um professor orientador disponível.']);
            }

            return SolicitacaoOrientacao::create(['estagio_id' => $estagio->id, 'professor_orientador_id' => $orientador->id, 'status' => 'PENDENTE']);
        }, 3);
    }

    public function responder(User $usuario, SolicitacaoOrientacao $solicitacao, bool $aceitar): SolicitacaoOrientacao
    {
        return DB::transaction(function () use ($usuario, $solicitacao, $aceitar) {
            $estagio = Estagio::whereKey($solicitacao->estagio_id)->lockForUpdate()->firstOrFail();
            $solicitacao = SolicitacaoOrientacao::whereKey($solicitacao->id)->lockForUpdate()->firstOrFail();
            $orientador = ProfessorOrientador::whereKey($solicitacao->professor_orientador_id)->lockForUpdate()->firstOrFail();
            abort_unless($usuario->temPerfil('PROFESSOR') && $orientador->usuario_id === $usuario->id, 403);
            if ($solicitacao->status !== 'PENDENTE' || $estagio->status !== StatusEstagio::RASCUNHO || $estagio->professor_orientador_id) {
                throw ValidationException::withMessages(['solicitacao' => 'Esta solicitação não está mais pendente.']);
            }
            if ($aceitar) {
                $orientador->load('usuario');
                if (! $orientador->contaAtiva() || ! $orientador->podeOrientarMais()) {
                    throw ValidationException::withMessages(['orientador' => 'O professor não está disponível para este vínculo.']);
                }
                $estagio->orientador()->associate($orientador);
                $estagio->save();
            }
            $solicitacao->status = $aceitar ? 'ACEITA' : 'RECUSADA';
            $solicitacao->save();

            return $solicitacao;
        }, 3);
    }
}
