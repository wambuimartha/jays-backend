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
        return new Envelope(subject: 'We received your request to join JAYS Homestays');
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
                    <p style=\"font-size: 16px; line-height: 1.5;\">Dear {$this->name},</p>
                    <p style=\"font-size: 15px; line-height: 1.6; color: #2D302D;\">
                        Thank you for your interest in becoming a JAYS host partner. We have received your request and referral details.
                    </p>
                    <div style=\"background: #EEF0E8; border: 1px solid #E4DCCD; border-radius: 8px; padding: 16px; margin: 20px 0;\">
                        <h4 style=\"margin: 0 0 8px; color: #294C40;\">What happens next:</h4>
                        <ol style=\"margin: 0; padding-left: 20px; font-size: 14px; color: #2D302D; line-height: 1.6;\">
                            <li>We reach out to your named referee for a brief alignment conversation.</li>
                            <li>Our coordination team reviews your request.</li>
                            <li>If suitable, we email you a personal invitation link to complete your application.</li>
                        </ol>
                    </div>
                    <p style=\"font-size: 14px; color: #6B6F69;\">Warm regards,<br>The JAYS Homestays Team</p>
                </div>
            "
        );
    }
}
