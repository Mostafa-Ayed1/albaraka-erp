<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesSeeder extends Seeder
{
    public const ALL_PERMISSIONS = [
        'appointments.view',
        'appointments.create',
        'appointments.update',
        'appointments.confirm',
        'appointments.visit',
        'appointments.allow_unpaid_visit',
        'appointments.cancel_unpaid',
        'appointments.cancel_paid',
        'patients.view',
        'payments.create',
        'payments.refund',
        'doctors.manage',
        'specialties.manage',
        'services.manage',
        'news.manage',
        'settings.manage',
        'users.manage',
        'workstations.manage',
        'activity_log.view',
        'employees.manage',
        'payroll.view',
        'payroll.manage',
        'payroll.settle',
        'dental_labs.view',
        'dental_labs.manage',
        'dental_labs.pay',
        'supply_companies.view',
        'supply_companies.manage',
        'supply_companies.pay',
        'appointments.manage_prosthetics',
        'expenses.manage',
        'reports.view',
    ];

    public const RECEPTION_PERMISSIONS = [
        'appointments.view',
        'appointments.create',
        'appointments.update',
        'appointments.confirm',
        'appointments.visit',
        'appointments.cancel_unpaid',
        'appointments.cancel_paid',
        'patients.view',
        'payments.create',
        'payments.refund',
        'dental_labs.pay',
        'supply_companies.pay',
        'expenses.manage',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::ALL_PERMISSIONS as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $owner = Role::query()->firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        $owner->syncPermissions(self::ALL_PERMISSIONS);

        $reception = Role::query()->firstOrCreate(['name' => 'reception', 'guard_name' => 'web']);
        $reception->syncPermissions(self::RECEPTION_PERMISSIONS);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
