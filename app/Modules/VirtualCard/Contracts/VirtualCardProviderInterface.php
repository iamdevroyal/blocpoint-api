<?php

namespace App\Modules\VirtualCard\Contracts;

/**
 * Contract for virtual card providers.
 *
 * Implementing this interface allows any card issuer (Bridgecard, Sudo, etc.)
 * to be swapped without changing any business logic in the service layer.
 */
interface VirtualCardProviderInterface
{
    /**
     * Register a cardholder with KYC verification.
     *
     * @param  array $data  Cardholder details (name, address, phone, identity)
     * @return array  Provider response with 'cardholder_id'
     */
    public function registerCardholder(array $data): array;

    /**
     * Update an existing cardholder's details.
     *
     * @param  string $cardholderId  Provider cardholder ID
     * @param  array  $data          Fields to update
     * @return array
     */
    public function updateCardholder(string $cardholderId, array $data): array;

    /**
     * Get full cardholder profile from provider.
     *
     * @param  string $cardholderId
     * @return array
     */
    public function getCardholder(string $cardholderId): array;

    /**
     * Create a virtual card for a verified cardholder.
     *
     * @param  array $data  ['cardholder_id', 'card_type', 'card_brand', 'card_currency', 'card_limit', 'funding_amount', 'pin', 'transaction_reference']
     * @return array  Provider response with 'card_id', 'currency'
     */
    public function createCard(array $data): array;

    /**
     * Get masked card details (last4, balance, status). No PAN/CVV.
     *
     * @param  string $cardId
     * @return array
     */
    public function getCardDetails(string $cardId): array;

    /**
     * Get card balance (balance, available_balance, book_balance).
     *
     * @param  string $cardId
     * @return array
     */
    public function getCardBalance(string $cardId): array;

    /**
     * Fund a card asynchronously from the issuing wallet.
     *
     * @param  array $data  ['card_id', 'amount' (cents), 'transaction_reference', 'currency']
     * @return array  202 Accepted response
     */
    public function fundCard(array $data): array;

    /**
     * Unload (withdraw) funds from a card back to issuing wallet.
     *
     * @param  array $data  ['card_id', 'amount' (cents), 'transaction_reference', 'currency']
     * @return array  202 Accepted response
     */
    public function unloadCard(array $data): array;

    /**
     * Freeze a card, preventing all transactions.
     *
     * @param  string $cardId
     * @return array
     */
    public function freezeCard(string $cardId): array;

    /**
     * Unfreeze a previously frozen card.
     *
     * @param  string $cardId
     * @return array
     */
    public function unfreezeCard(string $cardId): array;

    /**
     * Delete a card permanently. Card must have zero balance first.
     *
     * @param  string $cardId
     * @return array
     */
    public function deleteCard(string $cardId): array;

    /**
     * Get paginated transaction history for a card.
     *
     * @param  string $cardId
     * @param  int    $page
     * @return array
     */
    public function getCardTransactions(string $cardId, int $page = 1): array;

    /**
     * Get a specific card transaction by reference.
     *
     * @param  string $cardId
     * @param  string $clientTransactionReference
     * @return array
     */
    public function getCardTransactionById(string $cardId, string $clientTransactionReference): array;

    /**
     * Generate a one-time token valid for 5 minutes to reveal card PAN/CVV.
     * Frontend uses this token directly with the Evervault relay endpoint.
     *
     * @param  string $cardId
     * @return array  ['token' => '...']
     */
    public function generateCardToken(string $cardId): array;

    /**
     * Get all cards belonging to a cardholder.
     *
     * @param  string $cardholderId
     * @return array
     */
    public function getCardholderCards(string $cardholderId): array;

    /**
     * Get the current NGN/USD FX rate.
     *
     * @return array  ['NGN-USD' => 74100]
     */
    public function getFxRate(): array;

    /**
     * Verify an incoming webhook signature.
     *
     * @param  string $signature  x-webhook-signature header value
     * @return bool
     */
    public function verifyWebhookSignature(string $signature): bool;
}
