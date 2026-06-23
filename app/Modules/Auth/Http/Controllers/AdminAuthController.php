<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\AdminLoginRequest;
use App\Modules\Auth\Http\Requests\AdminTwoFactorRequest;
use App\Modules\Auth\Services\AdminAuthService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AdminAuthService $adminAuthService
    ) {
    }

    /**
     * Authenticate an admin user via email and password.
     *
     * Returns a Bearer token immediately if 2FA is disabled.
     * Returns a short-lived pre-auth token (5 min, ability:2fa_pending)
     * when 2FA is required — the client must call POST /2fa/verify with this token.
     */
    public function login(AdminLoginRequest $request): JsonResponse
    {
        try {
            $result = $this->adminAuthService->login(
                $request->input('email'),
                $request->input('password'),
                $request->ip()
            );
        } catch (ValidationException $e) {
            return $this->error($e->errors()['email'][0] ?? 'Authentication failed.', 401);
        }

        $admin = $result['admin'];

        return $this->success([
            'two_factor_required' => $result['two_factor_required'],
            'token'               => $result['token'],
            'expires_at'          => $result['expires_at'],
            'admin'               => [
                'id'    => $admin->id,
                'name'  => $admin->name,
                'email' => $admin->email,
                'role'  => $admin->role,
            ],
        ]);
    }

    /**
     * Verify the TOTP code for admin two-factor authentication.
     *
     * Requires the pre-auth Bearer token issued by login() in the
     * Authorization header. Revokes the pre-auth token and issues
     * a full-access admin token on success.
     *
     * Protected by auth:sanctum + ability:2fa_pending middleware.
     */
    public function verifyTwoFactor(AdminTwoFactorRequest $request): JsonResponse
    {
        /** @var \App\Modules\Admin\Models\AdminUser $admin */
        $admin = $request->user();

        try {
            $result = $this->adminAuthService->verifyTwoFactor($admin, $request->input('code'));
        } catch (ValidationException $e) {
            return $this->error($e->errors()['code'][0] ?? 'Invalid two-factor code.', 422);
        }

        $admin = $result['admin'];

        return $this->success([
            'token'      => $result['token'],
            'expires_at' => $result['expires_at'],
            'admin'      => [
                'id'    => $admin->id,
                'name'  => $admin->name,
                'email' => $admin->email,
                'role'  => $admin->role,
            ],
        ]);
    }

    /**
     * Return the currently authenticated admin's profile.
     *
     * Protected by auth:sanctum + admin.token middleware.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var \App\Modules\Admin\Models\AdminUser $admin */
        $admin = $request->user()->load('roles');

        return $this->success([
            'id'          => $admin->id,
            'name'        => $admin->name,
            'email'       => $admin->email,
            'role'        => $admin->role,
            'roles'       => $admin->roles->pluck('name'),
            'permissions' => $admin->roles->flatMap(fn ($r) => $r->permissions->pluck('name'))->unique()->values(),
        ]);
    }

    /**
     * Enable two-factor authentication for the authenticated admin.
     *
     * Returns the TOTP setup secret and a QR URI for authenticator apps.
     * Protected by auth:sanctum + admin.token middleware.
     */
    public function enableTwoFactor(Request $request): JsonResponse
    {
        /** @var \App\Modules\Admin\Models\AdminUser $admin */
        $admin = $request->user();

        $setup = $this->adminAuthService->enableTwoFactor($admin);

        return $this->success([
            'secret'  => $setup['secret'],
            'qr_uri'  => $setup['qr_uri'],
            'message' => 'Scan the QR code with your authenticator app, then verify a code to confirm setup.',
        ]);
    }

    /**
     * Revoke the current admin access token and log out.
     *
     * Only the calling session's token is revoked; other active
     * sessions for the same admin remain unaffected.
     * Protected by auth:sanctum + admin.token middleware.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var \App\Modules\Admin\Models\AdminUser $admin */
        $admin = $request->user();
        $this->adminAuthService->logout($admin);

        return $this->noContent();
    }
}
