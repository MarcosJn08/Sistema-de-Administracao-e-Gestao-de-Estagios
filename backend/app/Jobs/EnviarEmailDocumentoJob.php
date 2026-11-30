<?php

namespace App\Jobs;

use App\Events\CicloDocumentoRegistrado;
use App\Mail\CicloDocumentoMail;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

abstract class EnviarEmailDocumentoJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 45;

    public function __construct(public readonly CicloDocumentoRegistrado $evento) {}

    public function backoff(): array
    {
        return [30, 60, 120, 240];
    }

    public function handle(): void
    {
        $usuario = User::find($this->evento->destinatarioId);
        if (! $usuario?->canAuthenticate()) {
            Log::info('documento.email', $this->contexto('destinatario_indisponivel'));

            return;
        }

        try {
            Mail::to($usuario->email)->send(new CicloDocumentoMail($this->evento, $usuario->nome ?? $usuario->name));
            Log::info('documento.email', $this->contexto('enviado'));
        } catch (Throwable $erro) {
            Log::warning('documento.email', $this->contexto('tentativa_falhou') + ['erro' => $erro::class]);
            throw $erro;
        }
    }

    public function failed(?Throwable $erro): void
    {
        Log::error('documento.email', $this->contexto('falhou') + ['erro' => $erro ? $erro::class : null]);
    }

    private function contexto(string $status): array
    {
        return [
            'documento_id' => $this->evento->documentoId,
            'destinatario_id' => $this->evento->destinatarioId,
            'template' => $this->evento->template,
            'status' => $status,
            'tentativas' => $this->attempts(),
        ];
    }
}
