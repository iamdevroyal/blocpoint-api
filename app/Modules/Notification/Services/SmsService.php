<?php

namespace App\Modules\Notification\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SMS delivery service.
 * Primary: Termii API. Fallback: Twilio on 5xx.
 */
class SmsService
{
    private string $termiiUrl;
    private string $termiiApiKey;
    private string $termiiSenderId;
    private string $twilioSid;
    private string $twilioToken;
    private string $twilioFrom;

    public function __construct()
    {
        // config() may return null when env vars are present-but-empty; harden for typed properties.
        $this->termiiUrl      = (string) (config('services.sms.url') ?? '');
        $this->termiiApiKey   = (string) (config('services.sms.api_key') ?? '');
        $this->termiiSenderId = (string) (config('services.sms.sender_id') ?? 'BlocPoint');
        $this->twilioSid      = (string) (config('services.twilio.sid') ?? '');
        $this->twilioToken    = (string) (config('services.twilio.token') ?? '');
        $this->twilioFrom     = (string) (config('services.twilio.from') ?? '');
    }

    /**
     * Send an SMS to a phone number.
     * Tries Termii first; falls back to Twilio on 5xx failure.
     *
     * @param  string $phone    Recipient phone number
     * @param  string $message  SMS body
     * @return array  ['provider' => string, 'success' => bool, 'message_id' => string|null]
     */
    public function send(string $phone, string $message): array
    {
        // Dev mode — log and return
        if (empty($this->termiiUrl) && empty($this->twilioSid)) {
            Log::info('SMS (dev mode)', ['phone' => $phone, 'message' => $message]);
            return ['provider' => 'dev', 'success' => true, 'message_id' => 'DEV-' . uniqid()];
        }

        // Try Termii primary
        if (!empty($this->termiiUrl)) {
            try {
                // Determine sender ID: if user provided a numeric override in .env, use it.
                // Otherwise fallback to the registered 'BlocPoint'.
                $sender = $this->termiiSenderId;

                $response = Http::retry(2, 200)->post("{$this->termiiUrl}/api/sms/send", [
                    'api_key'   => $this->termiiApiKey,
                    'to'        => $phone,
                    'from'      => $sender,
                    'sms'       => $message,
                    'type'      => 'plain',
                    'channel'   => 'dnd', // Use 'dnd' for better delivery (required for OTPs on some networks)
                ]);

                if ($response->successful()) {
                    return [
                        'provider'   => 'termii',
                        'success'    => true,
                        'message_id' => $response->json('message_id'),
                    ];
                }

                // Fall through to Twilio on 5xx
                if ($response->serverError()) {
                    Log::warning('Termii 5xx, falling back to Twilio', ['status' => $response->status()]);
                }
            } catch (\Exception $e) {
                Log::warning('Termii error, falling back to Twilio', ['error' => $e->getMessage()]);
            }
        }

        // Twilio fallback
        if (!empty($this->twilioSid)) {
            return $this->sendViaTwilio($phone, $message);
        }

        Log::error('No SMS provider available', ['phone' => $phone]);
        return ['provider' => 'none', 'success' => false, 'message_id' => null];
    }

    /**
     * Send SMS via Twilio.
     */
    private function sendViaTwilio(string $phone, string $message): array
    {
        try {
            $response = Http::withBasicAuth($this->twilioSid, $this->twilioToken)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->twilioSid}/Messages.json", [
                    'To'   => $phone,
                    'From' => $this->twilioFrom,
                    'Body' => $message,
                ]);

            return [
                'provider'   => 'twilio',
                'success'    => $response->successful(),
                'message_id' => $response->json('sid'),
            ];
        } catch (\Exception $e) {
            Log::error('Twilio error', ['error' => $e->getMessage()]);
            return ['provider' => 'twilio', 'success' => false, 'message_id' => null];
        }
    }
}
