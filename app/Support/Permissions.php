<?php

namespace App\Support;

use App\Models\User;

/**
 * Every dashboard permission: one per resource and action ("employees.view"…),
 * plus the request workflow abilities. Roles are editable in the dashboard.
 */
class Permissions
{
    public const Actions = ['view', 'create', 'update', 'delete', 'approve', 'export'];

    /** Resource key => English label (translated in lang/ar.json). */
    public const Resources = [
        'employees' => 'Employees',
        'departments' => 'Departments',
        'job_titles' => 'Job titles',
        'shifts' => 'Shifts',
        'attendance_sites' => 'Companies',
        'attendance' => 'Attendance',
        'attendance_scans' => 'Scan log',
        'requests' => 'Requests',
        'leave_types' => 'Leave types',
        'leave_balances' => 'Leave balances',
        'public_holidays' => 'Public holidays',
        'payroll' => 'Payroll',
        'payslips' => 'Payslips',
        'incentives' => 'Incentives & bonuses',
        'deductions' => 'Deductions & penalties',
        'penalty_rules' => 'Penalty rules',
        'loans' => 'Advances',
        'documents' => 'Documents',
        'custody' => 'Custody',
        'policy' => 'Company policy',
        'notifications' => 'Employee notifications',
        'settings' => 'Settings',
        'users' => 'Admin users',
        'roles' => 'Roles',
        'activity_log' => 'Activity log',
    ];

    /** Request workflow abilities. */
    public const Special = [
        'requests.view_all' => 'See every request (not only my team)',
        'requests.view_confidential' => 'See confidential complaints',
        'requests.approve_hr' => 'Decide the HR step',
        'requests.approve_finance' => 'Decide the finance step',
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $names = [];

        foreach (array_keys(self::Resources) as $resource) {
            foreach (self::Actions as $action) {
                $names[] = "{$resource}.{$action}";
            }
        }

        return [...$names, ...array_keys(self::Special)];
    }

    /**
     * Default permissions of each role (super admin passes every check).
     *
     * @return array<string, list<string>>
     */
    public static function defaultRoles(): array
    {
        $for = fn (array $resources, array $actions = self::Actions): array => collect($resources)
            ->crossJoin($actions)
            ->map(fn (array $pair): string => "{$pair[0]}.{$pair[1]}")
            ->all();

        return [
            User::RoleSuperAdmin => [],
            User::RoleHr => [
                ...$for(['employees', 'departments', 'job_titles', 'shifts', 'attendance_sites', 'attendance', 'attendance_scans',
                    'requests', 'leave_types', 'leave_balances', 'public_holidays', 'documents', 'custody', 'policy', 'notifications',
                    'penalty_rules', 'deductions', 'activity_log']),
                ...$for(['payslips', 'loans', 'incentives'], ['view', 'export']),
                'requests.view_all', 'requests.view_confidential', 'requests.approve_hr',
            ],
            User::RoleFinance => [
                ...$for(['payroll', 'payslips', 'incentives', 'deductions', 'loans']),
                ...$for(['employees', 'attendance', 'leave_balances', 'requests'], ['view', 'export']),
                'requests.view_all', 'requests.approve_finance',
            ],
            User::RoleManager => [
                'requests.view', 'requests.approve',
                'attendance.view', 'employees.view', 'leave_balances.view',
            ],
            // Manages one company's employees; every list it sees is limited to that company (CompanyScope).
            User::RoleCompanyAdmin => [
                ...$for(['employees', 'custody', 'documents']),
                ...$for(['attendance', 'attendance_scans', 'leave_balances'], ['view', 'export']),
                'requests.view', 'requests.export', 'requests.view_all',
            ],
        ];
    }
}
