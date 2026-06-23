<?php

namespace App\Modules\Admin\Listeners;

use App\Modules\Admin\Events\AdminUserCreated;
use App\Modules\Admin\Events\ConfigUpdated;
use App\Modules\Admin\Events\RoleAssigned;
use App\Modules\Admin\Events\WalletAdjusted;
use App\Modules\Lending\Events\LoanWrittenOff;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Services\AuditService;

class WriteAuditLogListener
{
    public function __construct(protected AuditService $auditService)
    {
    }

    /**
     * Handle AdminUserCreated — log the provisioning action.
     *
     * @param  AdminUserCreated  $event
     * @return void
     */
    public function handleAdminUserCreated(AdminUserCreated $event): void
    {
        $this->auditService->log(
            action: 'AdminUserCreated',
            actor: null, // system or creating super_admin — context not yet available here
            subject: $event->adminUser,
            newValues: ['email' => $event->adminUser->email, 'role' => $event->adminUser->role],
        );
    }

    /**
     * Handle RoleAssigned — log the role grant.
     *
     * @param  RoleAssigned  $event
     * @return void
     */
    public function handleRoleAssigned(RoleAssigned $event): void
    {
        $this->auditService->log(
            action: 'RoleAssigned',
            actor: null,
            subject: $event->adminUser,
            newValues: ['role' => $event->role->name],
        );
    }

    /**
     * Handle ConfigUpdated — log the config change with old/new values.
     *
     * Encrypted config values are redacted in the audit log.
     *
     * @param  ConfigUpdated  $event
     * @return void
     */
    public function handleConfigUpdated(ConfigUpdated $event): void
    {
        $this->auditService->log(
            action: 'ConfigUpdated',
            actor: $event->actor,
            subject: $event->config,
            newValues: [
                'key'   => $event->config->key,
                'value' => $event->config->is_encrypted ? '[REDACTED]' : $event->config->value,
            ],
        );
    }

    /**
     * Handle WalletAdjusted — log manual wallet adjustments.
     *
     * @param  WalletAdjusted  $event
     * @return void
     */
    public function handleWalletAdjusted(WalletAdjusted $event): void
    {
        $wallet = $event->wallet;

        $this->auditService->log(
            action: 'WalletAdjusted',
            actor: $event->admin,
            subject: $wallet,
            oldValues: [],
            newValues: [
                'amount'    => $event->amount,
                'direction' => $event->direction,
                'reason'    => $event->reason,
            ],
        );
    }

    /**
     * Handle LoanWrittenOff — log loan write-offs.
     */
    public function handleLoanWrittenOff(LoanWrittenOff $event): void
    {
        $loan = $event->loan;

        $this->auditService->log(
            action: 'LoanWrittenOff',
            actor: $event->admin,
            subject: $loan,
            oldValues: ['status' => $loan->getOriginal('status')],
            newValues: [
                'status' => $loan->status,
                'reason' => $event->reason,
            ],
        );
    }
}
