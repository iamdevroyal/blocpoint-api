<?php

namespace App\Modules\Transfer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an internal (P2P) transfer request.
 *
 * Supports two recipient modes:
 *  - wallet_tag:          wallet-to-wallet send (e.g. BLP-FX9K2-NGN)
 *  - recipient_wallet_id: legacy phone/email resolved UUID (existing flow)
 *
 * source_currency is required so the service knows which wallet to debit
 * when the agent holds multiple currency wallets.
 */
class InternalTransferRequest extends FormRequest
{
    /**
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Accept wallet_tag (new) OR recipient_wallet_id (legacy) — one is required
            'wallet_tag'          => 'required_without:recipient_wallet_id|nullable|string|max:20',
            'recipient_wallet_id' => 'required_without:wallet_tag|nullable|uuid',

            // Which wallet to debit (defaults to NGN for backward compatibility)
            'source_currency'     => 'sometimes|string|max:10',

            'amount'              => 'required|numeric|min:1',
            'narration'           => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'wallet_tag.required_without'          => 'Provide a wallet tag or recipient wallet ID.',
            'recipient_wallet_id.required_without' => 'Provide a recipient wallet ID or a wallet tag.',
        ];
    }
}
