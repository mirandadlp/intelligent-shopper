<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class AlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public Collection $notifications, public bool $isDigest = false)
    {
    }

    public function envelope(): Envelope
    {
        $subject = $this->isDigest
            ? 'Your Intelligent Wishlist digest ('.$this->notifications->count().' updates)'
            : $this->notifications->first()->title;

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.alert');
    }
}
