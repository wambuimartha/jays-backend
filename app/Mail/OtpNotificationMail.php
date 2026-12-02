<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpNotificationMail extends Mailable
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
            'join' => 'Your JAYS Homely invitation verification code',
            'reauth' => 'Your JAYS Homely security verification code',
            default => 'Your JAYS Homely sign-in code',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $safeCode = e($this->code);
        $bodyHtml = "
            <p style=\"margin:0 0 12px; font-size:16px;\">Your single-use verification code is:</p>
            <div style=\"background:#EEF0E8; border:1px solid #D9DFD2; border-radius:12px; padding:20px; text-align:center; margin:20px 0;\">
                <span style=\"font-family:Georgia, 'Times New Roman', serif; font-size:34px; font-weight:bold; letter-spacing:10px; color:#294C40;\">{$safeCode}</span>
            </div>
            <p style=\"margin:0; font-size:14px; color:#6B6F69;\">
                This code expires in <strong>{$this->ttlMinutes} minutes</strong> and can only be used once. If you did not request this code, you can safely ignore this email.
            </p>
        ";

        return new Content(
            view: 'emails.branded',
            with: [
                'title' => 'Your JAYS Homely verification code',
                'subtitle' => 'Sign-in & Security Verification',
                'bodyHtml' => $bodyHtml,
            ]
        );
    }
}
