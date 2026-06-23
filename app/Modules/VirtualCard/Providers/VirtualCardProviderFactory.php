<?php

namespace App\Modules\VirtualCard\Providers;

use App\Modules\VirtualCard\Contracts\VirtualCardProviderInterface;
use RuntimeException;

/**
 * Factory that resolves the active virtual card provider.
 *
 * To switch providers in the future, update VIRTUAL_CARD_PROVIDER in .env.
 * No business logic changes required.
 */
class VirtualCardProviderFactory
{
    /**
     * Make and return the configured virtual card provider.
     *
     * @return VirtualCardProviderInterface
     * @throws RuntimeException If the configured provider is unknown
     */
    public static function make(): VirtualCardProviderInterface
    {
        $provider = config('virtualcard.provider', 'bridgecard');

        return match ($provider) {
            'bridgecard' => app(BridgecardProvider::class),
            default      => throw new RuntimeException(
                "Unknown virtual card provider: [{$provider}]. "
                . "Supported: bridgecard"
            ),
        };
    }
}
