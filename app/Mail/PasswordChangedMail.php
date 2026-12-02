<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordChangedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $action = 'changed') {}

    public function envelope(): Envelope
    {
        $subject = $this->action === 'removed'
            ? 'Your JAYS Homely password was removed'
            : 'Your JAYS Homely password was ' . ($this->action === 'set' ? 'set' : 'changed');

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $actionText = match ($this->action) {
            'removed' => 'Your JAYS Homely account password has been removed. You can continue signing in with emailed verification codes.',
            'set' => 'A password has been set for your JAYS Homely account. You can now sign in with either your password or emailed verification codes.',
            default => 'Your JAYS Homely account password was recently changed. If you did not make this change, please contact JAYS Homely support immediately.',
        };

        $bodyHtml = "
            <p style=\"font-size:16px; margin:0 0 12px;\">{$actionText}</p>
            <p style=\"font-size:14px; color:#6B6F69; margin:16px 0 0;\">All other active sessions on other devices have been signed out for your security.</p>
        ";

        return new Content(
            view: 'emails.branded',
            with: [
                'title' => 'Security Notice',
                'subtitle' => 'Account Security Notice',
                'bodyHtml' => $bodyHtml,
            ]
        );
    }
}
