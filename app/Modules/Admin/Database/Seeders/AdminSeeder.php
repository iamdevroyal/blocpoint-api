<?php

namespace App\Modules\Admin\Database\Seeders;

use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use Illuminate\Database\Seeder;
/**
 * AdminSeeder seeds core roles and permissions for the Admin module.
 * SuperAdminSeeder is responsible for creating the initial super admin user.
 */

class AdminSeeder extends Seeder
{
    /**
     * Seed the default roles and permission matrix for the Admin module.
     *
     * This seeder is idempotent — safe to run multiple times. It uses
     * firstOrCreate to avoid duplicates.
     *
     * Roles:
     *   - super_admin     : Full access to everything (bypass all gates)
     *   - kyc_reviewer    : Review and approve/reject KYC cases
     *   - risk_analyst    : View risk alerts and AML flags
     *   - finance         : View transactions, trigger reversals
     *   - support         : View agents and transactions (read-only)
     */
    public function run(): void
    {
        // ─── Permissions ──────────────────────────────────────────────────
        $permissions = [
            // Agents
            ['name' => 'agents.view',          'module' => 'agents',       'action' => 'view',     'display_name' => 'View Agents'],
            ['name' => 'agents.suspend',        'module' => 'agents',       'action' => 'suspend',  'display_name' => 'Suspend Agents'],
            ['name' => 'agents.activate',       'module' => 'agents',       'action' => 'activate', 'display_name' => 'Activate Agents'],
            // KYC
            ['name' => 'kyc.view',             'module' => 'kyc',           'action' => 'view',     'display_name' => 'View KYC Queue'],
            ['name' => 'kyc.approve',          'module' => 'kyc',           'action' => 'approve',  'display_name' => 'Approve KYC'],
            ['name' => 'kyc.reject',           'module' => 'kyc',           'action' => 'reject',   'display_name' => 'Reject KYC'],
            // Wallets
            ['name' => 'wallets.view',         'module' => 'wallets',       'action' => 'view',     'display_name' => 'View Wallets'],
            // Transactions
            ['name' => 'transactions.view',    'module' => 'transactions',  'action' => 'view',     'display_name' => 'View Transactions'],
            ['name' => 'transactions.reverse', 'module' => 'transactions',  'action' => 'reverse',  'display_name' => 'Reverse Transactions'],
            // Transfers
            ['name' => 'transfers.view',       'module' => 'transfers',     'action' => 'view',     'display_name' => 'View Transfers'],
            // Risk
            ['name' => 'risk.view',            'module' => 'risk',          'action' => 'view',     'display_name' => 'View Risk Alerts'],
            ['name' => 'risk.resolve',         'module' => 'risk',          'action' => 'resolve',  'display_name' => 'Resolve Risk Alerts'],
            // Audit
            ['name' => 'audit.view',           'module' => 'audit',         'action' => 'view',     'display_name' => 'View Audit Logs'],
            // Config
            ['name' => 'config.view',          'module' => 'config',        'action' => 'view',     'display_name' => 'View System Config'],
            ['name' => 'config.update',        'module' => 'config',        'action' => 'update',   'display_name' => 'Update System Config'],
        ];

        $created = [];
        foreach ($permissions as $perm) {
            $created[$perm['name']] = Permission::firstOrCreate(
                ['name' => $perm['name']],
                $perm
            );
        }

        // ─── Roles with permission assignments ────────────────────────────
        $roleDefinitions = [
            [
                'role' => ['name' => 'super_admin', 'display_name' => 'Super Admin', 'description' => 'Full system access — bypasses all permission gates'],
                // super_admin bypasses via hasSuperAdminRole() — no explicit permission rows needed
                'permissions' => [],
            ],
            [
                'role' => ['name' => 'kyc_reviewer', 'display_name' => 'KYC Reviewer', 'description' => 'Review, approve, and reject KYC cases'],
                'permissions' => ['agents.view', 'kyc.view', 'kyc.approve', 'kyc.reject', 'audit.view'],
            ],
            [
                'role' => ['name' => 'risk_analyst', 'display_name' => 'Risk Analyst', 'description' => 'Monitor AML alerts and risk flags'],
                'permissions' => ['agents.view', 'transactions.view', 'transfers.view', 'risk.view', 'risk.resolve', 'audit.view'],
            ],
            [
                'role' => ['name' => 'finance', 'display_name' => 'Finance', 'description' => 'Financial oversight including transaction reversals'],
                'permissions' => ['agents.view', 'wallets.view', 'transactions.view', 'transactions.reverse', 'transfers.view', 'audit.view'],
            ],
            [
                'role' => ['name' => 'support', 'display_name' => 'Support', 'description' => 'Read-only access to assist users and agents'],
                'permissions' => ['agents.view', 'kyc.view', 'wallets.view', 'transactions.view', 'transfers.view'],
            ],
        ];

        foreach ($roleDefinitions as $def) {
            $role = Role::firstOrCreate(
                ['name' => $def['role']['name']],
                $def['role']
            );

            if (!empty($def['permissions'])) {
                $permissionIds = collect($def['permissions'])
                    ->map(fn ($slug) => $created[$slug]?->id)
                    ->filter()
                    ->toArray();

                $role->permissions()->syncWithoutDetaching($permissionIds);
            }
        }

        $this->command->info('Admin roles and permissions seeded successfully.');
    }
}
