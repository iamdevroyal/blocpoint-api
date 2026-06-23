<?php

namespace App\Modules\Compliance\Notifications;

use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * TaxPaymentReminderNotification — 7-day-before-due reminder for pending tax payments.
 *
 * Sent by the SendTaxRemindersCommand when a monthly summary is still
 * 'pending' 7 days before the filing deadline (end of the following month).
 */
class TaxPaymentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  TaxSummary  $summary     The pending tax summary
     * @param  string      $dueDate     Due date formatted as 'Y-m-d'
     */
    public function __construct(
        public readonly TaxSummary $summary,
        public readonly string     $dueDate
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
            ->subject("⚠️ Tax Payment Reminder — ₦{$taxAmount} due by {$this->dueDate}")
            ->greeting("Hello {$notifiable->name}!")
            ->line("Your tax payment for **{$period}** is due in **7 days** (by {$this->dueDate}).")
            ->line("**Tax Amount Due:** ₦{$taxAmount}")
            ->action('Remit Now', url('/tax/remit'))
            ->line('Failure to remit on time may result in penalties. Please action this promptly.');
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
            'type'       => 'tax_payment_reminder',
            'period'     => sprintf('%04d-%02d', $this->summary->period_year, $this->summary->period_month),
            'total_tax'  => $this->summary->total_tax,
            'due_date'   => $this->dueDate,
            'summary_id' => $this->summary->id,
        ];
    }
}
