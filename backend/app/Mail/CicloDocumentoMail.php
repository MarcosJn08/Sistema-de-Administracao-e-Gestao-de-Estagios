<?php

namespace App\Mail;

use App\Events\CicloDocumentoRegistrado;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CicloDocumentoMail extends Mailable
{
    public function __construct(public readonly CicloDocumentoRegistrado $evento, public readonly string $nome) {}

    public function envelope(): Envelope
    {
        $categoria = $this->evento->categoria;

        return new Envelope(subject: match ($this->evento->template) {
            'aprovado' => "Documento aprovado: $categoria",
            'correcao_solicitada' => "Ação necessária: Ajustes solicitados em $categoria",
            'rejeitado' => "Documento não aceito: $categoria",
            default => "Confirmação de recebimento: $categoria",
        });
    }

    public function content(): Content
    {
        return new Content(view: 'emails.documentos.ciclo', text: 'emails.documentos.ciclo-texto', with: [
            'titulo' => match ($this->evento->template) {
                'aprovado' => 'Documento aprovado',
                'correcao_solicitada' => 'Ajustes solicitados',
                'rejeitado' => 'Documento não aceito',
                'reenvio' => 'Confirmação de reenvio',
                default => 'Confirmação de recebimento',
            },
            'url' => rtrim(config('app.frontend_url'), '/')."/sage/documentos/{$this->evento->documentoId}/reenvio",
        ]);
    }
}
