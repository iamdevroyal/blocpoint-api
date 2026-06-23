<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Events\AdminLoggedIn;
use App\Modules\Auth\Events\AdminLoggedOut;
use App\Modules\Auth\Events\AdminTwoFactorEnabled;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class AdminAuthService
{
    /**
     * Authenticate an admin user with email and password, and verify IP allowlist.
     *
     * If 2FA is disabled: issues a full-access admin token immediately.
     * If 2FA is enabled: issues a short-lived pre-auth token with a narrow
     * 'ability:2fa_pending' scope. The real token is only issued after verifyTwoFactor().
     *
     * @param  string  $email
     * @param  string  $password
     * @param  string  $ip        The client IP address
     * @return array{admin: AdminUser, token: string, two_factor_required: bool, expires_at: \Carbon\Carbon}
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function login(string $email, string $password, string $ip): array
    {
        /** @var AdminUser|null $admin */
        $admin = AdminUser::where('email', $email)
            ->where('status', 'active')
            ->first();

        if (!$admin || !Hash::check($password, $admin->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials.'],
            ]);
        }

        if (!$admin->isIpAllowed($ip)) {
            throw ValidationException::withMessages([
                'email' => ['Access denied from this IP address.'],
            ]);
        }

        $admin->update([
            'last_login_at' => now(),
            'last_login_ip' => $ip,
        ]);

        if ($admin->two_factor_enabled) {
            // Issue a narrow pre-auth token valid for 5 minutes.
            // This token can ONLY call POST /admin/auth/2fa/verify — nothing else.
            $tokenResult = $admin->createToken(
                name:      "admin-preauth:{$admin->id}",
                abilities: ['ability:2fa_pending'],
                expiresAt: now()->addMinutes(5)
            );

            AdminLoggedIn::dispatch($admin, $ip);

            return [
                'admin'               => $admin,
                'token'               => $tokenResult->plainTextToken,
                'two_factor_required' => true,
                'expires_at'          => $tokenResult->accessToken->expires_at,
            ];
        }

        // No 2FA — issue a full-access admin token valid for 8 hours
        $tokenResult = $this->issueFullAdminToken($admin);

        AdminLoggedIn::dispatch($admin, $ip);

        return [
            'admin'               => $admin,
            'token'               => $tokenResult->plainTextToken,
            'two_factor_required' => false,
            'expires_at'          => $tokenResult->accessToken->expires_at,
        ];
    }

    /**
     * Verify a TOTP code for admin two-factor authentication.
     *
     * Revokes the pre-auth token and issues the full-access admin token.
     *
     * @param  AdminUser  $admin     The admin authenticated via pre-auth token
     * @param  string     $code      6-digit TOTP code
     * @return array{admin: AdminUser, token: string, expires_at: \Carbon\Carbon}
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function verifyTwoFactor(AdminUser $admin, string $code): array
    {
        if (!$admin->two_factor_enabled || !$admin->two_factor_secret) {
            throw ValidationException::withMessages([
                'code' => ['Two-factor authentication is not enabled for this account.'],
            ]);
        }

        if (!$this->verifyTotp($admin->two_factor_secret, $code)) {
            throw ValidationException::withMessages([
                'code' => ['Invalid or expired two-factor authentication code.'],
            ]);
        }

        // Revoke the pre-auth token — it has served its purpose
        $admin->currentAccessToken()->delete();

        // Issue the full-access admin token
        $tokenResult = $this->issueFullAdminToken($admin);

        return [
            'admin'      => $admin,
            'token'      => $tokenResult->plainTextToken,
            'expires_at' => $tokenResult->accessToken->expires_at,
        ];
    }

    /**
     * Enable two-factor authentication for an admin user.
     * Returns the TOTP setup secret and a QR URI for authenticator apps.
     *
     * @param  AdminUser  $admin
     * @return array{secret: string, qr_uri: string}
     */
    public function enableTwoFactor(AdminUser $admin): array
    {
        $secret = $this->generateTotpSecret();

        $admin->update([
            'two_factor_secret'  => encrypt($secret),
            'two_factor_enabled' => true,
        ]);

        AdminTwoFactorEnabled::dispatch($admin);

        $qrUri = "otpauth://totp/BlocPoint:{$admin->email}?secret={$secret}&issuer=BlocPoint";

        return [
            'secret' => $secret,
            'qr_uri' => $qrUri,
        ];
    }

    /**
     * Revoke the admin's current access token and dispatch the logout event.
     *
     * @param  AdminUser  $admin
     * @return void
     */
    public function logout(AdminUser $admin): void
    {
        AdminLoggedOut::dispatch($admin);

        // Revoke only the current token — other sessions remain valid
        $admin->currentAccessToken()->delete();
    }

    // ── Private Helpers ───────────────────────────────────────────────────────

    /**
     * Issue a full-access admin Bearer token with an 8-hour expiry.
     *
     * @param  AdminUser  $admin
     * @return NewAccessToken
     */
    private function issueFullAdminToken(AdminUser $admin): NewAccessToken
    {
        // Revoke any expired pre-auth tokens first (clean-up)
        $admin->tokens()
            ->where('name', 'like', "admin-preauth:{$admin->id}%")
            ->where('expires_at', '<', now())
            ->delete();

        return $admin->createToken(
            name:      "admin-session:{$admin->id}",
            abilities: ['role:admin', 'ability:all'],
            expiresAt: now()->addHours(8)
        );
    }

    /**
     * Verify a TOTP code using a time-based one-time password algorithm.
     * Allows ±1 time window (30s each) for clock drift tolerance.
     *
     * @param  string  $encryptedSecret
     * @param  string  $code
     * @return bool
     */
    protected function verifyTotp(string $encryptedSecret, string $code): bool
    {
        $secret = decrypt($encryptedSecret);
        $timestamp = floor(time() / 30);

        foreach ([-1, 0, 1] as $offset) {
            if ($this->generateTotp($secret, $timestamp + $offset) === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate a TOTP code for a given secret and time counter.
     *
     * @param  string  $secret
     * @param  int     $counter
     * @return string  6-digit code
     */
    protected function generateTotp(string $secret, int $counter): string
    {
        $binaryCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $this->base32Decode($secret), true);

        $offset = ord($hash[19]) & 0xf;
        $code = (
            ((ord($hash[$offset]) & 0x7f) << 24) |
            ((ord($hash[$offset + 1]) & 0xff) << 16) |
            ((ord($hash[$offset + 2]) & 0xff) << 8) |
            (ord($hash[$offset + 3]) & 0xff)
        ) % 1000000;

        return str_pad((string) $code, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Generate a cryptographically random base32 secret.
     *
     * @return string
     */
    protected function generateTotpSecret(): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < 16; $i++) {
            $secret .= $chars[random_int(0, 31)];
        }
        return $secret;
    }

    /**
     * Decode a base32-encoded string to binary.
     *
     * @param  string  $input
     * @return string
     */
    protected function base32Decode(string $input): string
    {
        $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
        $binary = '';
        $buffer = 0;
        $bitsLeft = 0;

        foreach (str_split(strtoupper($input)) as $char) {
            if (!isset($map[$char])) continue;
            $buffer = ($buffer << 5) | $map[$char];
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $binary .= chr(($buffer >> ($bitsLeft - 8)) & 0xFF);
                $bitsLeft -= 8;
            }
        }

        return $binary;
    }
}
