<?php

namespace App\Modules\Agent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Http\Requests\Settings\UpdateNotificationsRequest;
use App\Modules\Agent\Http\Requests\Settings\UpdateSecurityRequest;
use App\Modules\Agent\Http\Requests\Settings\UpdateTaxRequest;
use App\Modules\Agent\Http\Requests\Settings\ResetPosPinRequest;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Modules\Agent\Services\AgentService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * SettingsController — Agent-facing settings management.
 *
 * Provides a unified settings read endpoint and per-section update endpoints.
 * All preferences are stored in the `agent_settings` table, separate from
 * PII / KYC identity data in `agent_profiles`.
 */
class SettingsController extends Controller
{
    use ApiResponse;

    /**
     * @param  AgentRepositoryInterface  $agentRepository
     * @param  AgentService              $agentService
     */
    public function __construct(
        protected AgentRepositoryInterface $agentRepository,
        protected AgentService             $agentService
    ) {}

    /**
     * Return all settings sections in a single response.
     *
     * Called on mount of any settings view to hydrate the page in one request.
     * GET /api/v1/agents/settings
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function show(Request $request): JsonResponse
    {
        // Route through AgentService::getSettings() which wraps the 10-min cache.
        $settings = $this->agentService->getSettings($request->user()->id);

        return $this->success($this->formatSettings($settings));
    }

    /**
     * Update notification preference toggles.
     *
     * PUT /api/v1/agents/settings/notifications
     *
     * @param  UpdateNotificationsRequest  $request
     * @return JsonResponse
     */
    public function updateNotifications(UpdateNotificationsRequest $request): JsonResponse
    {
        $agentId  = $request->user()->id;
        $settings = $this->agentRepository->upsertSettings($agentId, $request->validated());
        $this->agentService->bustSettingsCache($agentId);

        return $this->success(['notifications' => $this->notificationSection($settings)]);
    }

    /**
     * Update security preference toggles.
     *
     * PUT /api/v1/agents/settings/security
     *
     * @param  UpdateSecurityRequest  $request
     * @return JsonResponse
     */
    public function updateSecurity(UpdateSecurityRequest $request): JsonResponse
    {
        $agentId  = $request->user()->id;
        $settings = $this->agentRepository->upsertSettings($agentId, $request->validated());
        $this->agentService->bustSettingsCache($agentId);

        return $this->success(['security' => $this->securitySection($settings)]);
    }

    /**
     * Update tax compliance settings (TIN + auto-remittance).
     *
     * PUT /api/v1/agents/settings/tax
     *
     * @param  UpdateTaxRequest  $request
     * @return JsonResponse
     */
    public function updateTax(UpdateTaxRequest $request): JsonResponse
    {
        $agentId  = $request->user()->id;
        $settings = $this->agentRepository->upsertSettings($agentId, $request->validated());
        $this->agentService->bustSettingsCache($agentId);

        return $this->success(['tax' => $this->taxSection($settings)]);
    }

    /**
     * Set or reset the SoftPOS PIN.
     *
     * Requires the agent's current login PIN to authorise the change,
     * preventing unauthenticated takeover of the POS PIN.
     *
     * POST /api/v1/agents/settings/pos-pin/reset
     *
     * @param  ResetPosPinRequest  $request
     * @return JsonResponse
     */
    public function resetPosPin(ResetPosPinRequest $request): JsonResponse
    {
        $agent = $request->user();

        if (!Hash::check($request->current_login_pin, $agent->pin_hash)) {
            return $this->error('Current login PIN is incorrect.', 422);
        }

        $this->agentRepository->updatePosPin($agent->id, Hash::make($request->new_pos_pin));
        $this->agentService->bustSettingsCache($agent->id);

        return $this->success(['message' => 'POS PIN updated successfully.']);
    }

    // ─── Private formatters ───────────────────────────────────────────────────

    /**
     * Format a full settings response for GET /settings.
     *
     * @param  \App\Modules\Agent\Models\AgentSettings  $settings
     * @return array
     */
    private function formatSettings($settings): array
    {
        return [
            'notifications'   => $this->notificationSection($settings),
            'security'        => $this->securitySection($settings),
            'tax'             => $this->taxSection($settings),
            'pos_pin_configured' => $settings->has_pos_pin,
        ];
    }

    /** @return array */
    private function notificationSection($s): array
    {
        return [
            'push'      => $s->notif_push,
            'email'     => $s->notif_email,
            'sms'       => $s->notif_sms,
            'marketing' => $s->notif_marketing,
        ];
    }

    /** @return array */
    private function securitySection($s): array
    {
        return [
            'biometric_login' => $s->security_biometric_login,
            'biometric_txn'   => $s->security_biometric_txn,
        ];
    }

    /** @return array */
    private function taxSection($s): array
    {
        return [
            'tin'              => $s->tax_tin,
            'auto_remittance'  => $s->tax_auto_remittance,
        ];
    }
}
