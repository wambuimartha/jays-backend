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
        return new Envelope(subject: 'You have been invited to join JAYS Homestays as a Host');
    }

    public function content(): Content
    {
        $note = $this->personalNote
            ? "<div style=\"background:#FAF6ED;border-left:4px solid #F7C948;padding:12px 16px;margin:20px 0;border-radius:0 8px 8px 0;\">
                    <p style=\"margin:0;font-size:14px;color:#294C40;font-style:italic;\">\"" . e($this->personalNote) . "\"</p>
                    <p style=\"margin:6px 0 0;font-size:12px;color:#6B6F69;\">— " . e($this->inviterName) . "</p>
               </div>"
            : '';

        $safeUrl = htmlspecialchars($this->inviteUrl, ENT_QUOTES, 'UTF-8');
        $safeName = e($this->recipientName);

        return new Content(
            htmlString: "
                <div style=\"font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 580px; margin: 0 auto; padding: 24px; color: #2D302D;\">

                    <!-- Header -->
                    <div style=\"background: #294C40; color: #FFFFFF; padding: 20px 28px; border-radius: 14px; margin-bottom: 28px;\">
                        <h2 style=\"margin: 0; font-family: Georgia, serif; font-size: 22px;\">JAYS Homestays</h2>
                        <p style=\"margin: 4px 0 0; opacity: 0.85; font-size: 13px;\">More Than a Stay. A Shared Life.</p>
                    </div>

                    <!-- Greeting -->
                    <p style=\"font-size: 17px; line-height: 1.5; margin-bottom: 8px;\">Dear {$safeName},</p>
                    <p style=\"font-size: 15px; line-height: 1.65; color: #2D302D; margin-bottom: 8px;\">
                        We are delighted to invite you to become a host partner with the JAYS Homestays network — a curated community
                        of Christian family homes committed to dignity, care and professional hospitality standards.
                    </p>

                    {$note}

                    <!-- CTA button -->
                    <div style=\"text-align: center; margin: 28px 0;\">
                        <a href=\"{$safeUrl}\"
                           style=\"display: inline-block; background: #A85A38; color: #FFFFFF; text-decoration: none;
                                  padding: 14px 32px; border-radius: 50px; font-size: 16px; font-weight: 600;\">
                            Accept your invitation &rarr;
                        </a>
                    </div>

                    <!-- Steps -->
                    <div style=\"background: #EEF0E8; border: 1px solid #E4DCCD; border-radius: 10px; padding: 20px 24px; margin: 20px 0;\">
                        <h4 style=\"margin: 0 0 12px; color: #294C40; font-family: Georgia, serif; font-size: 16px;\">
                            How to get started — it only takes a few minutes:
                        </h4>
                        <ol style=\"margin: 0; padding-left: 22px; font-size: 14px; color: #2D302D; line-height: 1.8;\">
                            <li>Click the <strong>Accept your invitation</strong> button above.</li>
                            <li>Your email address will be shown — click <strong>Send me a code</strong> to receive a 6-digit sign-in code.</li>
                            <li>Enter the code to verify your email and create your account automatically.</li>
                            <li>You will land directly in the <strong>Host Application</strong> form — fill in your details at your own pace. Your progress is saved automatically.</li>
                            <li>Once submitted, our team will be in touch within a few working days to arrange a home walkthrough.</li>
                        </ol>
                    </div>

                    <!-- Expiry note -->
                    <p style=\"font-size: 13px; color: #6B6F69; text-align: center; margin: 20px 0 0;\">
                        This invitation link is valid for <strong>30 days</strong>. If it expires, contact us and we will resend it.
                    </p>

                    <!-- Footer -->
                    <hr style=\"border: none; border-top: 1px solid #E4DCCD; margin: 28px 0;\">
                    <p style=\"font-size: 13px; color: #6B6F69; line-height: 1.6;\">
                        Warm regards,<br>
                        <strong style=\"color: #294C40;\">The JAYS Homestays Team</strong><br>
                        <a href=\"mailto:hello@jayshomestays.co.ke\" style=\"color: #A85A38; text-decoration: none;\">hello@jayshomestays.co.ke</a>
                    </p>
                    <p style=\"font-size: 12px; color: #9CA3A0;\">
                        If the button does not work, copy and paste this link into your browser:<br>
                        <span style=\"color: #294C40;\">{$safeUrl}</span>
                    </p>
                </div>
            "
        );
    }
}
