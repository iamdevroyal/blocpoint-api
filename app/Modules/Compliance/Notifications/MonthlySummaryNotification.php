<?php

namespace App\Modules\Compliance\Notifications;

use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * MonthlySummaryNotification — Notifies the agent of their monthly tax summary.
 *
 * Sent on the 1st of each month by the SendMonthlySummaryJob scheduled command.
 * Delivered via email and optionally SMS (via Notification module when available).
 */
class MonthlySummaryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  TaxSummary  $summary  The previous month's tax summary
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
        $period      = sprintf('%04d-%02d', $this->summary->period_year, $this->summary->period_month);
        $taxAmount   = number_format((float) $this->summary->total_tax, 2);
        $incomeAmount = number_format((float) $this->summary->total_income, 2);

        return (new MailMessage)
            ->subject("Your Monthly Tax Summary — {$period}")
            ->greeting("Hello {$notifiable->name}!")
            ->line("Your tax summary for **{$period}** is ready.")
            ->line("**Total Income:** ₦{$incomeAmount}")
            ->line("**Tax Liability:** ₦{$taxAmount}")
            ->line("**Status:** " . ucfirst($this->summary->payment_status))
            ->action('View Tax Dashboard', url('/tax/dashboard'))
            ->line('If your status is Pending, please remit via your BlocPoint dashboard before the filing deadline.');
    }

    /**
     * Notification array representation (for database channel).
     *
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            'type'          => 'monthly_tax_summary',
            'period'        => sprintf('%04d-%02d', $this->summary->period_year, $this->summary->period_month),
            'total_income'  => $this->summary->total_income,
            'total_tax'     => $this->summary->total_tax,
            'status'        => $this->summary->payment_status,
            'summary_id'    => $this->summary->id,
        ];
    }
}
