<?php

namespace App\Modules\VirtualCard\Services;

use App\Modules\VirtualCard\Providers\BridgecardProvider;
use RuntimeException;

/**
 * Handles AES-256 PIN encryption for virtual card creation.
 *
 * Bridgecard requires the 4-digit PIN to be encrypted using AES-Everywhere
 * (mervick/aes-everywhere) with the account's secret key before submission.
 */
class CardEncryptionService
{
    public function __construct(
        protected BridgecardProvider $provider
    ) {}

    /**
     * Encrypt a 4-digit card PIN using AES-256 with the Bridgecard secret key.
     *
     * @param  string $pin  Must be exactly 4 numeric digits
     * @return string  AES-256 encrypted PIN string
     * @throws RuntimeException If PIN format is invalid
     */
    public function encryptPin(string $pin): string
    {
        if (!preg_match('/^\d{4}$/', $pin)) {
            throw new RuntimeException('Card PIN must be exactly 4 numeric digits.');
        }

        return $this->provider->encryptPin($pin);
    }
}
