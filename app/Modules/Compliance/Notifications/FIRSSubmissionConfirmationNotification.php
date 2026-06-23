<?php

namespace App\Modules\Compliance\Notifications;

use App\Modules\Compliance\Models\FIRSSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * FIRSSubmissionConfirmationNotification — Confirms FIRS remittance to the agent.
 *
 * Dispatched by SendFIRSConfirmationListener when TaxSubmittedToFIRS fires.
 * Provides the FIRS reference number as proof of submission.
 */
class FIRSSubmissionConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  FIRSSubmission  $submission  The successful FIRS submission
     */
    public function __construct(
        public readonly FIRSSubmission $submission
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
        $period    = sprintf('%04d-%02d', $this->submission->period_year, $this->submission->period_month);
        $taxAmount = number_format((float) $this->submission->tax_amount, 2);
        $reference = $this->submission->firs_reference ?? 'N/A';

        return (new MailMessage)
            ->subject("✅ FIRS Tax Submission Confirmed — Ref: {$reference}")
            ->greeting("Hello {$notifiable->name}!")
            ->line("Your tax remittance for **{$period}** has been successfully submitted to FIRS.")
            ->line("**FIRS Reference Number:** `{$reference}`")
            ->line("**Tax Amount Submitted:** ₦{$taxAmount}")
            ->line("**Submitted At:** {$this->submission->submitted_at?->toDateTimeString()}")
            ->action('View Submission History', url('/tax/submissions'))
            ->line('Keep this reference number for your records. You can download your tax receipt from the BlocPoint app.');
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
            'type'           => 'firs_submission_confirmed',
            'period'         => sprintf('%04d-%02d', $this->submission->period_year, $this->submission->period_month),
            'firs_reference' => $this->submission->firs_reference,
            'tax_amount'     => $this->submission->tax_amount,
            'submission_id'  => $this->submission->id,
        ];
    }
}
