<?php

namespace App\Services;

use App\Enums\StatusEstagio;
use App\Events\EstagioCanceladoDesvioFuncaoEvent;
use App\Models\Estagio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class EncerramentoEstagioService
{
    public function __construct(
        private readonly EstagioService $estagios,
        private readonly NotificacoesCancelamentoEstagioService $notificacoes,
    ) {}

    public function cancelarDesvioFuncao(Estagio $estagio, User $autor, string $parecer): Estagio
    {
        return DB::transaction(function () use ($estagio, $autor, $parecer): Estagio {
            $estagio = $this->estagios->transicionar($estagio, StatusEstagio::CANCELADO_DESVIO_FUNCAO, $autor, $parecer);

            if ($estagio->wasChanged('status')) {
                $this->notificacoes->registrar($estagio->id);
                DB::afterCommit(function () use ($estagio, $autor): void {
                    try {
                        EstagioCanceladoDesvioFuncaoEvent::dispatch($estagio, $autor);
                    } catch (Throwable $erro) {
                        report($erro);
                    }
                });
            }

            return $estagio;
        }, 3);
    }

    public function encerrar(Estagio $estagio, User $autor, ?string $motivo): Estagio
    {
        return $this->estagios->transicionar($estagio, StatusEstagio::ENCERRADO, $autor, $motivo);
    }
}
