<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StaffNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $headline,
        public array $details
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $rows = '';
        foreach ($this->details as $label => $val) {
            $rows .= "<tr><td style=\"padding: 6px 12px; font-weight: bold; color: #294C40; border-bottom: 1px solid #E4DCCD;\">{$label}</td><td style=\"padding: 6px 12px; border-bottom: 1px solid #E4DCCD;\">{$val}</td></tr>";
        }

        return new Content(
            htmlString: "
                <div style=\"font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px;\">
                    <div style=\"background: #294C40; color: #FFFFFF; padding: 16px 24px; border-radius: 12px; margin-bottom: 24px;\">
                        <h2 style=\"margin: 0; font-family: Georgia, serif;\">JAYS Operations Alert</h2>
                        <p style=\"margin: 4px 0 0; opacity: 0.85;\">{$this->headline}</p>
                    </div>
                    <table style=\"width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 14px;\">
                        {$rows}
                    </table>
                    <p style=\"font-size: 13px; color: #6B6F69;\">Log into the admin portal at http://localhost:5173/admin to manage requests.</p>
                </div>
            "
        );
    }
}
