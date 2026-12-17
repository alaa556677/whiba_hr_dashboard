<?php

/*
|--------------------------------------------------------------------------
| Whiba HR defaults
|--------------------------------------------------------------------------
|
| Every value here is the default of a setting that admins can change in
| the dashboard (Settings page). The live value is read through
| App\Support\Settings, which falls back to these defaults.
|
*/

return [

    'defaults' => [
        // Company
        'company_name_ar' => 'وهيبة',
        'company_name_en' => 'Whiba',
        'company_logo' => null,
        'privacy_policy_url' => null,
        'currency' => 'EGP',
        'timezone' => 'Africa/Cairo',
        'pay_day' => 1,

        // Attendance (Carbon day numbers: 0 = Sunday … 6 = Saturday)
        'work_days' => [0, 1, 2, 3, 4],
        'late_allowance_minutes' => 60,
        'qr_max_age_seconds' => 300,
        'max_location_error_meters' => 100,
        'scan_ignore_seconds' => 60,

        // Permissions (short leaves)
        'permissions_per_month' => 2,
        'permission_max_hours' => 2,

        // Leaves
        'annual_leave_days' => 21,
        'annual_leave_notice_days' => 3,
        'casual_leave_days' => 7,
        'sick_leave_days' => 15,

        // Punch corrections: days after the end of the punch's month (0 = last day of the same month)
        'correction_deadline_days' => 0,

        // Advances
        'advance_max_amount' => 10000,
        'advance_installment_choices' => [3, 6, 10, 12],

        // Payroll
        'overtime_hour_rate' => 0,
        'overtime_multiplier' => 1.5,
        'social_insurance_employee_percent' => 11,
        'salary_days_per_month' => 30,

        // Penalties
        'penalty_repeat_window_months' => 6,

        // Company policy
        'policy_version' => '3',
        'policy_updated_at' => '2026-01-01',

        // Integrations
        'sms_driver' => 'log',
        'sms_api_url' => null,
        'sms_api_key' => null,
        'sms_sender' => null,
        'fcm_project_id' => null,
        'fcm_credentials' => null,
    ],

    'otp' => [
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'reset_token_ttl_minutes' => 15,
    ],

    'documents_expiry_alert_days' => 30,

    'holidays_alert_days' => 3,

];
