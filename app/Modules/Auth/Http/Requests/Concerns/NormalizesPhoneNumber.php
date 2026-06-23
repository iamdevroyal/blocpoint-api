<?php

namespace App\Modules\Auth\Http\Requests\Concerns;

/**
 * Normalizes a Nigerian phone number to the international E.164 format (+234XXXXXXXXXX).
 *
 * Handles all common input variants before validation rules run:
 *
 *   07035148792       → +2347035148792   (leading zero)
 *   7035148792        → +2347035148792   (no prefix)
 *   2347035148792     → +2347035148792   (country code, no +)
 *   +2347035148792    → +2347035148792   (already correct)
 *
 * Mix this trait into any FormRequest that accepts a 'phone' field.
 */
trait NormalizesPhoneNumber
{
    /**
     * Normalize the phone field to +234XXXXXXXXXX before validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => self::normalizeNigerianPhone((string) $this->input('phone')),
            ]);
        }
    }

    /**
     * Convert any Nigerian phone variant to E.164 (+234XXXXXXXXXX).
     *
     * @param  string $raw  Raw phone number from user input
     * @return string       Normalized phone or original value if pattern doesn't match
     */
    public static function normalizeNigerianPhone(string $raw): string
    {
        // Strip all whitespace and common formatting characters
        $digits = preg_replace('/[\s\-().]+/', '', $raw);

        // Already correct: +2347XXXXXXXXX (13 chars)
        if (preg_match('/^\+234[789][01]\d{8}$/', $digits)) {
            return $digits;
        }

        // Country code without +: 2347XXXXXXXXX (13 digits)
        if (preg_match('/^234([789][01]\d{8})$/', $digits, $m)) {
            return '+234' . $m[1];
        }

        // Leading zero: 07XXXXXXXXX (11 digits)
        if (preg_match('/^0([789][01]\d{8})$/', $digits, $m)) {
            return '+234' . $m[1];
        }

        // No prefix: 7XXXXXXXXX (10 digits)
        if (preg_match('/^([789][01]\d{8})$/', $digits, $m)) {
            return '+234' . $m[1];
        }

        // Return as-is and let the validation regex produce the error
        return $raw;
    }
}
