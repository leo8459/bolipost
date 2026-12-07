<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NationalInfographicMail extends Mailable
{
    public function __construct(public array $report, private readonly string $image) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->report['title'].' | Nivel nacional | '.$this->report['generatedAt']->format('d/m/Y'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.national-infographic',
            text: 'emails.national-infographic-text',
            with: ['infographic' => $this->image],
        );
    }
}
