<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Agent\Models\Agent;
use App\Modules\Notification\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Queued job for sending notifications asynchronously.
 * Retries 3 times with exponential backoff: 10s, 60s, 300s.
 */
class NotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int   $tries   = 3;
    public array $backoff = [10, 60, 300];

    /**
     * @param  Agent  $agent
     * @param  string $type
     * @param  string $channel
     * @param  string $recipient
     * @param  string $body
     * @param  string $subject
     */
    public function __construct(
        public readonly Agent  $agent,
        public readonly string $type,
        public readonly string $channel,
        public readonly string $recipient,
        public readonly string $body,
        public readonly string $subject = ''
    ) {}

    /**
     * Execute the job.
     */
    public function handle(NotificationService $notificationService): void
    {
        $notificationService->send(
            $this->agent,
            $this->type,
            $this->channel,
            $this->recipient,
            $this->body,
            $this->subject
        );
    }
}
