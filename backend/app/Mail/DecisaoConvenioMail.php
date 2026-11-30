<?php

namespace App\Mail;

use App\Models\HistoricoConvenio;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DecisaoConvenioMail extends Mailable
{
    public function __construct(public readonly HistoricoConvenio $registro, public readonly string $representante) {}

    public function envelope(): Envelope
    {
        $assunto = match ($this->registro->acao) {
            'devolucao' => 'Convênio devolvido para ajustes',
            'homologacao' => 'Convênio homologado',
            'renovacao' => 'Convênio renovado',
            'rejeicao' => 'Proposta de convênio rejeitada',
            default => 'Atualização do convênio',
        };

        return new Envelope(subject: 'SAGE — '.$assunto);
    }

    public function content(): Content
    {
        $caminho = $this->registro->acao === 'rejeicao'
            ? '/sage/empresa/convenio-rejeitado'
            : '/sage/empresa/convenio';

        return new Content(view: 'emails.convenios.decisao', with: [
            'url' => rtrim(config('app.frontend_url'), '/').$caminho,
        ]);
    }
}
