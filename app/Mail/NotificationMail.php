<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/** E-mail d'une notification de l'application, avec lien de désinscription en un clic de ce type d'e-mail. */
class NotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $texte, public string $lien, public string $desinscription, public string $categorie)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' : '.\Illuminate\Support\Str::limit(strip_tags($this->texte), 80));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notification');
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe'      => '<'.$this->desinscription.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
