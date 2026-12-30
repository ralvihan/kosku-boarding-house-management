<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DueReminderMail extends Mailable
{
    public function __construct(public string $judul, public string $nama, public string $kos, public string $isi) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->judul} - {$this->kos}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.due-reminder');
    }
}
