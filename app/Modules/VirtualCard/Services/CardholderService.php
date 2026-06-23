<?php

namespace App\Modules\VirtualCard\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\VirtualCard\Contracts\VirtualCardProviderInterface;
use App\Modules\VirtualCard\Events\CardholderKycFailed;
use App\Modules\VirtualCard\Events\CardholderRegistered;
use App\Modules\VirtualCard\Events\CardholderVerified;
use App\Modules\VirtualCard\Models\VirtualCardholder;
use App\Modules\VirtualCard\Repositories\VirtualCardRepositoryInterface;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Manages virtual card cardholder KYC and registration.
 *
 * KYC Strategy for Nigeria:
 *   Primary: NIGERIAN_BVN_VERIFICATION (BVN + selfie image URL)
 *   Fallback: NIGERIAN_NIN (NIN + id_image + selfie_image + BVN)
 *
 * Registration is synchronous and may take up to 45 seconds (Bridgecard SLA).
 * The HTTP client timeout is set to 60s to accommodate this.
 */
class CardholderService
{
    public function __construct(
        protected VirtualCardProviderInterface      $provider,
        protected VirtualCardRepositoryInterface    $repository,
    ) {}

    /**
     * Register an agent as a cardholder with KYC verification.
     * Creates the cardholder record and calls the provider synchronously.
     *
     * @param  Agent  $agent
     * @param  array  $kycData  Validated KYC fields including identity object
     * @return VirtualCardholder
     * @throws RuntimeException If KYC fails or provider returns error
     */
    public function registerCardholder(Agent $agent, array $kycData): VirtualCardholder
    {
        // Check if agent already has a cardholder for this provider
        $existing = $this->repository->findCardholderByAgent($agent->id);
        if ($existing && $existing->isVerified()) {
            Log::info('CardholderService: agent already has verified cardholder', [
                'agent_id'       => $agent->id,
                'cardholder_id'  => $existing->id,
            ]);
            return $existing;
        }

        // Ensure agent has a complete profile for Bridgecard registration
        $profile = $agent->profile;
        if (!$profile || !$profile->first_name || !$profile->last_name || !$profile->email) {
            throw new RuntimeException('Incomplete agent profile. Please ensure your first name, last name, and email are set before applying for a card.');
        }

        // Build provider payload
        $payload = [
            'first_name'    => $profile->first_name,
            'last_name'     => $profile->last_name,
            'email_address' => $profile->email,
            'phone'         => $agent->phone, // must be E.164 format
            'address'       => [
                'address'      => $kycData['address'],
                'city'         => $kycData['city'],
                'state'        => $kycData['state'],
                'country'      => 'Nigeria',
                'postal_code'  => $kycData['postal_code'],
                'house_no'     => $kycData['house_no'],
            ],
            'identity'      => $this->buildIdentityPayload($kycData),
            'meta_data'     => ['agent_id' => $agent->id],
        ];

        // Call provider — may take up to 45 seconds
        Log::info('CardholderService: registering cardholder with provider', [
            'agent_id' => $agent->id,
        ]);

        $response = $this->provider->registerCardholder($payload);

        // Persist or update cardholder record
        if ($existing) {
            $cardholder = $this->repository->updateCardholder($existing->id, [
                'provider_cardholder_id' => $response['cardholder_id'],
                'kyc_status'             => VirtualCardholder::KYC_VERIFIED,
                'id_type'                => $kycData['id_type'],
                'is_active'              => true,
                'kyc_error_description'  => null,
            ]);
        } else {
            $cardholder = $this->repository->createCardholder([
                'agent_id'               => $agent->id,
                'provider'               => config('virtualcard.provider', 'bridgecard'),
                'provider_cardholder_id' => $response['cardholder_id'],
                'kyc_status'             => VirtualCardholder::KYC_VERIFIED,
                'id_type'                => $kycData['id_type'],
                'is_active'              => true,
            ]);
        }

        event(new CardholderRegistered($cardholder));
        event(new CardholderVerified($cardholder));

        Log::info('CardholderService: cardholder registered and verified', [
            'agent_id'       => $agent->id,
            'cardholder_id'  => $cardholder->id,
        ]);

        return $cardholder;
    }

    /**
     * Handle a cardholder_verification.successful webhook from the provider.
     *
     * @param  array $data  Webhook payload data
     * @return void
     */
    public function handleVerificationSuccess(array $data): void
    {
        $cardholder = $this->repository->findCardholderByProviderId($data['cardholder_id']);
        if (!$cardholder) {
            Log::warning('CardholderService: cardholder not found for webhook', $data);
            return;
        }

        $this->repository->updateCardholder($cardholder->id, [
            'kyc_status' => VirtualCardholder::KYC_VERIFIED,
            'is_active'  => true,
        ]);

        event(new CardholderVerified($cardholder->fresh()));
    }

    /**
     * Handle a cardholder_verification.failed webhook from the provider.
     *
     * @param  array $data  Webhook payload data
     * @return void
     */
    public function handleVerificationFailed(array $data): void
    {
        $cardholder = $this->repository->findCardholderByProviderId($data['cardholder_id']);
        if (!$cardholder) {
            Log::warning('CardholderService: cardholder not found for failed webhook', $data);
            return;
        }

        $reason = $data['error_description'] ?? 'KYC verification failed';
        $this->repository->updateCardholder($cardholder->id, [
            'kyc_status'            => VirtualCardholder::KYC_FAILED,
            'is_active'             => false,
            'kyc_error_description' => $reason,
        ]);

        event(new CardholderKycFailed($cardholder->fresh(), $reason));
    }

    /**
     * Handle a cardholder_verification.manual_review webhook.
     *
     * @param  array $data
     * @return void
     */
    public function handleManualReview(array $data): void
    {
        $cardholder = $this->repository->findCardholderByProviderId($data['cardholder_id'] ?? '');
        if (!$cardholder) {
            return;
        }

        $this->repository->updateCardholder($cardholder->id, [
            'kyc_status' => VirtualCardholder::KYC_MANUAL_REVIEW,
        ]);

        Log::info('CardholderService: cardholder flagged for manual review', [
            'cardholder_id' => $cardholder->id,
        ]);
    }

    /**
     * Get the cardholder profile for an agent.
     *
     * @param  string $agentId
     * @return VirtualCardholder|null
     */
    public function getCardholderForAgent(string $agentId): ?VirtualCardholder
    {
        return $this->repository->findCardholderByAgent($agentId);
    }

    /**
     * Build the identity object for Bridgecard based on id_type.
     *
     * @param  array $kycData
     * @return array
     * @throws RuntimeException If id_type is unsupported
     */
    private function buildIdentityPayload(array $kycData): array
    {
        $idType = $kycData['id_type'];

        return match ($idType) {
            'NIGERIAN_BVN_VERIFICATION' => [
                'id_type'      => 'NIGERIAN_BVN_VERIFICATION',
                'bvn'          => $kycData['bvn'],
                'selfie_image' => $kycData['selfie_image'],
            ],
            'NIGERIAN_NIN' => [
                'id_type'        => 'NIGERIAN_NIN',
                'id_no'          => $kycData['id_no'],
                'id_image'       => $kycData['id_image'],
                'back_id_image'  => $kycData['back_id_image'] ?? null,
                'bvn'            => $kycData['bvn'],
                'selfie_image'   => $kycData['selfie_image'],
            ],
            'NIGERIAN_DRIVERS_LICENSE' => [
                'id_type'        => 'NIGERIAN_DRIVERS_LICENSE',
                'id_no'          => $kycData['id_no'],
                'id_image'       => $kycData['id_image'],
                'back_id_image'  => $kycData['back_id_image'] ?? null,
                'bvn'            => $kycData['bvn'],
                'selfie_image'   => $kycData['selfie_image'],
            ],
            'NIGERIAN_INTERNATIONAL_PASSPORT' => [
                'id_type'      => 'NIGERIAN_INTERNATIONAL_PASSPORT',
                'id_no'        => $kycData['id_no'],
                'id_image'     => $kycData['id_image'],
                'bvn'          => $kycData['bvn'],
                'selfie_image' => $kycData['selfie_image'],
            ],
            default => throw new RuntimeException("Unsupported id_type: {$idType}"),
        };
    }
}
