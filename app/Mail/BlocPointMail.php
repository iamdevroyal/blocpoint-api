<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Generic transactional email for all domain notifications.
 *
 * Used by NotificationService's email channel.
 * Renders a minimal, branded HTML email directly from subject + body strings
 * without requiring per-event Blade templates.
 *
 * For richer layouts in the future, this class can be extended or replaced
 * with a per-type Mailable. For MVP, one class covers all notification types.
 */
class BlocPointMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $notifSubject  Email subject line
     * @param  string  $notifBody     Plain-text notification body (rendered inside HTML wrapper)
     * @param  string  $notifType     Notification type for analytics / tagging
     */
    public function __construct(
        public readonly string $notifSubject,
        public readonly string $notifBody,
        public readonly string $notifType = 'general'
    ) {
        // Queue on the same Redis connection as other notification jobs
        $this->onConnection(config('mail.queue_connection', env('MAIL_QUEUE_CONNECTION', 'redis')));
        $this->onQueue('notifications');
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->notifSubject ?: 'BlocPoint Notification',
        );
    }

    /**
     * Get the message content definition.
     * Uses inline HTML so no blade view is required.
     */
    public function content(): Content
    {
        $body    = nl2br(htmlspecialchars($this->notifBody));
        $subject = htmlspecialchars($this->notifSubject);
        $year    = date('Y');

        $html = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
          <meta charset="UTF-8" />
          <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
          <title>{$subject}</title>
        </head>
        <body style="margin:0;padding:0;background:#f4f5f7;font-family:'Inter',Arial,sans-serif;">
          <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:40px 0;">
            <tr>
              <td align="center">
                <table width="560" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.06);">

                  <!-- Header -->
                  <tr>
                    <td style="background:linear-gradient(135deg,#4F46E5,#7C3AED);padding:32px 40px;text-align:center;">
                      <h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:800;letter-spacing:-0.5px;">BlocPoint</h1>
                      <p style="margin:4px 0 0;color:rgba(255,255,255,0.75);font-size:11px;text-transform:uppercase;letter-spacing:2px;">Your Fintech Partner</p>
                    </td>
                  </tr>

                  <!-- Body -->
                  <tr>
                    <td style="padding:40px 40px 32px;">
                      <h2 style="margin:0 0 16px;color:#1a1a2e;font-size:18px;font-weight:700;">{$subject}</h2>
                      <p style="margin:0;color:#4a5568;font-size:14px;line-height:1.7;">{$body}</p>
                    </td>
                  </tr>

                  <!-- CTA -->
                  <tr>
                    <td style="padding:0 40px 32px;">
                      <a href="https://blocpoint.app" style="display:inline-block;background:#4F46E5;color:#ffffff;font-size:13px;font-weight:700;text-decoration:none;padding:14px 28px;border-radius:10px;letter-spacing:0.5px;">
                        Open BlocPoint App →
                      </a>
                    </td>
                  </tr>

                  <!-- Footer -->
                  <tr>
                    <td style="background:#f8f9fc;padding:24px 40px;border-top:1px solid #e9ecef;">
                      <p style="margin:0;color:#9ca3af;font-size:11px;line-height:1.6;">
                        This is an automated notification from BlocPoint.<br />
                        If this wasn't you, please contact <a href="mailto:support@blocpoint.app" style="color:#4F46E5;text-decoration:none;">support@blocpoint.app</a> immediately.<br />
                        &copy; {$year} BlocPoint. All rights reserved.
                      </p>
                    </td>
                  </tr>

                </table>
              </td>
            </tr>
          </table>
        </body>
        </html>
        HTML;

        // Use htmlString to render inline HTML without a Blade view
        return new Content(htmlString: $html);
    }
}
