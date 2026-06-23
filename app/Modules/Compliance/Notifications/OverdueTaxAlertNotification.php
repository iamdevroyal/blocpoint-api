<?php

namespace App\Modules\Compliance\Notifications;

use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * OverdueTaxAlertNotification — Alerts the agent of an overdue tax payment.
 *
 * Dispatched by the MarkOverdueTaxSummariesCommand when summaries are
 * marked overdue. Highlights urgency with penalty warning.
 */
class OverdueTaxAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  TaxSummary  $summary  The overdue tax summary
     */
    public function __construct(
        public readonly TaxSummary $summary
    ) {}

    /**
     * Notification delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Build the mail message.
     *
     * @param  mixed  $notifiable
     * @return MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $period    = sprintf('%04d-%02d', $this->summary->period_year, $this->summary->period_month);
        $taxAmount = number_format((float) $this->summary->total_tax, 2);

        return (new MailMessage)
            ->subject("🚨 OVERDUE: Tax Payment of ₦{$taxAmount} is Past Due — {$period}")
            ->greeting("Hello {$notifiable->name}!")
            ->line("**Your tax payment for {$period} is OVERDUE.**")
            ->line("**Tax Amount Due:** ₦{$taxAmount}")
            ->line('Delayed tax remittance may attract FIRS penalties and interest charges.')
            ->action('Remit Now', url('/tax/remit'))
            ->line('Please take immediate action to avoid further penalties. Contact support if you need assistance.');
    }

    /**
     * Notification array representation.
     *
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            'type'       => 'overdue_tax_alert',
            'period'     => sprintf('%04d-%02d', $this->summary->period_year, $this->summary->period_month),
            'total_tax'  => $this->summary->total_tax,
            'summary_id' => $this->summary->id,
        ];
    }
}
