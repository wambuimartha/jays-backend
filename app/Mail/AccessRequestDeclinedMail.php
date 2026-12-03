<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccessRequestDeclinedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Update on your JAYS Homely access request');
    }

    public function content(): Content
    {
        $safeName = e($this->recipientName);
        $safeReason = nl2br(e(trim($this->reason)));

        $bodyHtml = "
            <p style=\"font-size:17px; line-height:1.5; margin:0 0 12px;\">Dear {$safeName},</p>
            <p style=\"margin:0 0 14px;\">
                Thank you for your interest in joining the <strong>JAYS Homely</strong> community and for taking the time to submit an access request.
            </p>
            <p style=\"margin:0 0 14px;\">
                After careful review by our coordination team, we are unable to approve your request at this time.
            </p>

            <div style=\"background:#FAF6ED; border-left:4px solid #A85A38; padding:14px 18px; margin:20px 0; border-radius:0 8px 8px 0;\">
                <p style=\"margin:0 0 6px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; color:#A85A38;\">
                    Reason provided by our team
                </p>
                <p style=\"margin:0; font-size:14px; color:#2D302D; line-height:1.6;\">{$safeReason}</p>
            </div>

            <p style=\"margin:0; font-size:14px; color:#4A4D49;\">
                If you have questions or would like to share additional information, please reply to this email or write to us at
                <a href=\"mailto:info@jayshomely.com\" style=\"color:#A85A38; text-decoration:none; font-weight:600;\">info@jayshomely.com</a>.
            </p>
        ";

        return new Content(
            view: 'emails.branded',
            with: [
                'title'    => 'Update on your JAYS Homely access request',
                'subtitle' => 'Access Request Update',
                'bodyHtml' => $bodyHtml,
            ]
        );
    }
}
