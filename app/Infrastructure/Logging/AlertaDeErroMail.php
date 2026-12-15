<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class AlertaDeErroMail extends Mailable
{
    public function __construct(public readonly DetalhesDoErro $erro) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->erro->ambiente}] {$this->erro->resumo()}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.alerta-de-erro-texto');
    }
}
