<?php

namespace App\Listeners;

use App\Events\CicloDocumentoRegistrado;
use App\Jobs\EnviarEmailConfirmacaoSubmissaoJob;
use App\Jobs\EnviarEmailStatusDocumentoJob;
use Illuminate\Contracts\Bus\Dispatcher;

class AgendarEmailDocumento
{
    public function handle(CicloDocumentoRegistrado $evento): void
    {
        $job = in_array($evento->template, ['submissao', 'reenvio'], true)
            ? new EnviarEmailConfirmacaoSubmissaoJob($evento)
            : new EnviarEmailStatusDocumentoJob($evento);

        // A fila usa o mesmo banco da transação: o worker só vê o job depois do commit.
        app(Dispatcher::class)->dispatch($job->onConnection('documentos')->beforeCommit());
    }
}
