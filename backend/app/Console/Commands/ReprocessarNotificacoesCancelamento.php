<?php

namespace App\Console\Commands;

use App\Services\NotificacoesCancelamentoEstagioService;
use Illuminate\Console\Command;

class ReprocessarNotificacoesCancelamento extends Command
{
    protected $signature = 'estagios:reprocessar-notificacoes-cancelamento';

    protected $description = 'Reprocessa notificações de cancelamento que ainda não foram encaminhadas à fila';

    public function handle(NotificacoesCancelamentoEstagioService $notificacoes): int
    {
        $this->info($notificacoes->reprocessarPendentes().' notificação(ões) processada(s).');

        return self::SUCCESS;
    }
}
