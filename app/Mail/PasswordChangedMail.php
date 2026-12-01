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
            ? 'Your JAYS password was removed'
            : 'Your JAYS password was ' . ($this->action === 'set' ? 'set' : 'changed');

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $actionText = match ($this->action) {
            'removed' => 'Your JAYS account password has been removed. You can continue signing in with emailed verification codes.',
            'set' => 'A password has been set for your JAYS account. You can now sign in with either your password or emailed verification codes.',
            default => 'Your JAYS account password was recently changed. If you did not make this change, please contact JAYS support immediately.',
        };

        return new Content(
            htmlString: "
                <div style=\"font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 560px; margin: 0 auto; padding: 24px; color: #2D302D;\">
                    <div style=\"background: #294C40; color: #FFFFFF; padding: 16px 24px; border-radius: 12px; margin-bottom: 24px;\">
                        <h2 style=\"margin: 0; font-family: Georgia, serif;\">JAYS Homestays</h2>
                        <p style=\"margin: 4px 0 0; opacity: 0.85; font-size: 13px;\">Security Notice</p>
                    </div>
                    <p style=\"font-size: 16px; line-height: 1.5;\">{$actionText}</p>
                    <p style=\"font-size: 14px; color: #6B6F69; margin-top: 24px;\">All other active sessions on other devices have been signed out for your security.</p>
                </div>
            "
        );
    }
}
