<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccessRequestReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $name) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'We received your request to join JAYS Homely');
    }

    public function content(): Content
    {
        $safeName = e($this->name);
        $bodyHtml = "
            <p style=\"font-size:16px; margin:0 0 10px;\">Dear {$safeName},</p>
            <p style=\"margin:0 0 12px;\">
                Thank you for your interest in becoming a JAYS Homely host partner. We have received your request and referral details.
            </p>
            <div style=\"background:#EEF0E8; border:1px solid #E4DCCD; border-radius:10px; padding:16px 20px; margin:20px 0;\">
                <h4 style=\"margin:0 0 8px; color:#294C40; font-family:Georgia, serif;\">What happens next:</h4>
                <ol style=\"margin:0; padding-left:20px; font-size:14px; color:#2D302D; line-height:1.7;\">
                    <li>We reach out to your named referee for a brief alignment conversation.</li>
                    <li>Our coordination team reviews your request.</li>
                    <li>If suitable, we email you a personal invitation link to complete your application.</li>
                </ol>
            </div>
        ";

        return new Content(
            view: 'emails.branded',
            with: [
                'title' => 'Access Request Received',
                'subtitle' => 'More Than a Stay. A Shared Life.',
                'bodyHtml' => $bodyHtml,
            ]
        );
    }
}
