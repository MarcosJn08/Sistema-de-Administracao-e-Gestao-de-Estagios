<?php

namespace App\Listeners;

use App\Events\EstagioCanceladoDesvioFuncaoEvent;
use App\Services\NotificacoesCancelamentoEstagioService;

class NotificarCancelamentoDesvioFuncao
{
    public function __construct(private readonly NotificacoesCancelamentoEstagioService $notificacoes) {}

    public function handle(EstagioCanceladoDesvioFuncaoEvent $evento): void
    {
        $this->notificacoes->processar($evento->estagio->id);
    }
}
