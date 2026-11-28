<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Define all permissions
        $permissions = [
            'access_admin_dashboard',
            'manage_users',
            'manage_roles',
            'review_agents',
            'approve_agents',
            'reject_agents',
            'review_kyc',
            'view_audit_logs',
            'manage_properties',
            'manage_geography',
            'assign_agent_territories',
            'manage_partners',
            'access_agent_portal',
            'access_investor_portal',
        ];

        foreach ($permissions as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        // 2. Define Roles and Assign Permissions
        // Super Admin gets all permissions
        $superAdmin = Role::findOrCreate('super_admin', 'web');
        $superAdmin->givePermissionTo(Permission::all());

        // Admin
        $admin = Role::findOrCreate('admin', 'web');
        $admin->syncPermissions([
            'access_admin_dashboard',
            'manage_users',
            'review_agents',
            'approve_agents',
            'reject_agents',
            'view_audit_logs',
            'manage_properties',
            'manage_geography',
            'assign_agent_territories',
            'manage_partners',
        ]);

        // Compliance Officer
        $compliance = Role::findOrCreate('compliance_officer', 'web');
        $compliance->syncPermissions([
            'access_admin_dashboard',
            'review_kyc',
            'view_audit_logs',
        ]);

        // Agent
        $agent = Role::findOrCreate('agent', 'web');
        $agent->syncPermissions([
            'access_agent_portal',
        ]);

        // Investor
        $investor = Role::findOrCreate('investor', 'web');
        $investor->syncPermissions([
            'access_investor_portal',
        ]);
    }
}
