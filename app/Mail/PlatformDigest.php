<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The owners' daily digest of the platform (platform:daily-digest), the
 * same the panel's overview shows.
 */
class PlatformDigest extends Mailable
{
    /**
     * @param  array<string, mixed>  $summary
     */
    public function __construct(public string $day, public array $summary) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "ملخص Super Powers اليومي — {$this->day}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.platform-digest');
    }
}
