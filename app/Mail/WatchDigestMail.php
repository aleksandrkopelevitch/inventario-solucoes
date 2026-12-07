<?php

namespace App\Mail;

use App\Support\Watch\Digest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The proactive watch's mail, daily or weekly. An HTML view and not a Markdown one:
 * its lines are text off the cadernos, which Markdown would read as markup.
 */
class WatchDigestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Digest $digest) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->digest->subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.watch-digest', text: 'emails.watch-digest-text', with: ['boardUrl' => route('watch.index')]);
    }
}
