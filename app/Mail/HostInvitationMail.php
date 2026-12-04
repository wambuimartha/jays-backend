<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class HostInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $inviteUrl,
        public ?string $personalNote = null,
        public string $inviterName = 'The JAYS Team'
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You have been invited to join JAYS Homely as a Host');
    }

    public function content(): Content
    {
        $note = $this->personalNote
            ? "<div style=\"background:#FAF6ED; border-left:4px solid #F7C948; padding:12px 16px; margin:20px 0; border-radius:0 8px 8px 0;\">
                    <p style=\"margin:0; font-size:14px; color:#294C40; font-style:italic;\">\"" . e($this->personalNote) . "\"</p>
                    <p style=\"margin:6px 0 0; font-size:12px; color:#6B6F69;\">— " . e($this->inviterName) . "</p>
               </div>"
            : '';

        $safeUrl = htmlspecialchars($this->inviteUrl, ENT_QUOTES, 'UTF-8');
        $safeName = e($this->recipientName);

        $bodyHtml = "
            <p style=\"font-size:17px; line-height:1.5; margin:0 0 10px;\">Dear {$safeName},</p>
            <p style=\"margin:0 0 10px;\">
                We are delighted to invite you to become a host partner with the <strong>JAYS Homely</strong> network — a curated community
                of Christian family homes committed to dignity, care and professional hospitality standards.
            </p>

            {$note}

            <div style=\"text-align:center; margin:26px 0;\">
                <a href=\"{$safeUrl}\"
                   target=\"_blank\"
                   rel=\"noopener\"
                   style=\"display:inline-block; background:#A85A38; color:#FFFFFF; text-decoration:none;
                          padding:14px 32px; border-radius:50px; font-size:16px; font-weight:600;\">
                    Accept your invitation &rarr;
                </a>
            </div>

            <div style=\"background:#EEF0E8; border:1px solid #E4DCCD; border-radius:10px; padding:18px 22px; margin:20px 0;\">
                <h4 style=\"margin:0 0 10px; color:#294C40; font-family:Georgia, serif; font-size:15px;\">
                    How to get started — it only takes a few minutes:
                </h4>
                <ol style=\"margin:0; padding-left:20px; font-size:14px; color:#2D302D; line-height:1.8;\">
                    <li>Click the <strong>Accept your invitation</strong> button above.</li>
                    <li>Your email address will be shown — click <strong>Send me a code</strong> to receive a 6-digit sign-in code.</li>
                    <li>Enter the code to verify your email and create your account automatically.</li>
                    <li>You will land directly in the <strong>Host Application</strong> form — fill in your details at your own pace. Your progress is saved automatically.</li>
                    <li>Once submitted, our team will be in touch within a few working days to arrange a home walkthrough.</li>
                </ol>
            </div>

            <p style=\"font-size:13px; color:#6B6F69; text-align:center; margin:16px 0 0;\">
                This invitation link is valid for <strong>30 days</strong>. If it expires, contact us and we will resend it.
            </p>
            <div style=\"background:#FAF6ED; border:1px solid #E4DCCD; border-radius:10px; padding:12px 16px; margin:18px 0 0; text-align:center;\">
                <p style=\"margin:0; font-size:12.5px; color:#6B6F69;\">
                    Having trouble with the button?
                    <a href=\"{$safeUrl}\" target=\"_blank\" rel=\"noopener\" style=\"color:#A85A38; font-weight:600; text-decoration:underline;\">
                        Open your personal invitation link
                    </a>
                </p>
            </div>
        ";

        return new Content(
            view: 'emails.branded',
            with: [
                'title' => 'Invitation to Host with JAYS Homely',
                'subtitle' => 'Host Partner Invitation',
                'bodyHtml' => $bodyHtml,
            ]
        );
    }
}
