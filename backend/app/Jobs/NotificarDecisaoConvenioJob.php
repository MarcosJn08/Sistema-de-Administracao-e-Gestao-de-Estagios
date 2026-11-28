<?php

namespace App\Jobs;

use App\Mail\DecisaoConvenioMail;
use App\Models\HistoricoConvenio;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class NotificarDecisaoConvenioJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly int $historicoId) {}

    public function handle(): void
    {
        $registro = HistoricoConvenio::with('convenio.empresa.user')->find($this->historicoId);
        $empresa = $registro?->convenio->empresa;
        $email = $empresa?->user?->email;
        if ($email !== null) {
            Mail::to($email)->send(new DecisaoConvenioMail($registro, $empresa->representante_legal));
        }
    }
}
