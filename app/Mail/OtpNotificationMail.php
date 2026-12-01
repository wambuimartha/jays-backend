<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public string $purpose = 'login',
        public int $ttlMinutes = 10
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->purpose) {
            'join' => 'Your JAYS Homestays invitation verification code',
            'reauth' => 'Your JAYS Homestays security verification code',
            default => 'Your JAYS Homestays sign-in code',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            htmlString: "
                <div style=\"font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 560px; margin: 0 auto; padding: 24px; color: #2D302D;\">
                    <div style=\"background: #294C40; color: #FFFFFF; padding: 16px 24px; border-radius: 12px; margin-bottom: 24px;\">
                        <h2 style=\"margin: 0; font-family: Georgia, serif;\">JAYS Homestays</h2>
                        <p style=\"margin: 4px 0 0; opacity: 0.85; font-size: 13px;\">More Than a Stay. A Shared Life.</p>
                    </div>
                    <p style=\"font-size: 16px; line-height: 1.5;\">Your single-use verification code is:</p>
                    <div style=\"background: #EEF0E8; border: 1px solid #E4DCCD; border-radius: 8px; padding: 16px; text-align: center; margin: 24px 0;\">
                        <span style=\"font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #294C40;\">{$this->code}</span>
                    </div>
                    <p style=\"font-size: 14px; color: #6B6F69;\">This code expires in {$this->ttlMinutes} minutes. If you did not request this code, you can safely ignore this email.</p>
                </div>
            "
        );
    }
}
