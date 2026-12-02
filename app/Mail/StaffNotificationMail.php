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
            $safeLabel = e((string) $label);
            $safeVal = e((string) $val);
            $rows .= "<tr><td style=\"padding:8px 12px; font-weight:bold; color:#294C40; border-bottom:1px solid #E4DCCD; width:36%;\">{$safeLabel}</td><td style=\"padding:8px 12px; border-bottom:1px solid #E4DCCD;\">{$safeVal}</td></tr>";
        }

        $adminUrl = rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/') . '/admin';
        $safeHeadline = e($this->headline);

        $bodyHtml = "
            <p style=\"font-size:16px; font-weight:600; color:#294C40; margin:0 0 14px;\">{$safeHeadline}</p>
            <table style=\"width:100%; border-collapse:collapse; margin-bottom:20px; font-size:14px;\">
                {$rows}
            </table>
            <p style=\"font-size:13px; color:#6B6F69; margin:0;\">
                Log into the admin portal at <a href=\"{$adminUrl}\" style=\"color:#A85A38;\">{$adminUrl}</a> to review.
            </p>
        ";

        return new Content(
            view: 'emails.branded',
            with: [
                'title' => 'JAYS Homely Operations Alert',
                'subtitle' => 'Operations Alert',
                'bodyHtml' => $bodyHtml,
            ]
        );
    }
}
