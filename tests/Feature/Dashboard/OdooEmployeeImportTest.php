<?php

use App\Models\AttendanceSite;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Services\Attendance\QrCodeService;
use App\Services\Employees\EmployeeImporter;

/**
 * Rows as they come out of the Odoo "الموظف (hr.employee)" export: Arabic column names first.
 *
 * @param  list<list<mixed>>  $rows
 */
function importOdooRows(array $rows): EmployeeImporter
{
    $importer = app(EmployeeImporter::class);

    $importer->collection(collect([
        ['اسم الموظف', 'الأنشطة', 'البريد الإلكتروني للعمل', 'الشركة', 'القسم', 'المدير', 'المنصب الوظيفي', 'الموعد النهائي للنشاط التالي', 'تاريخ أول عقد', 'رقم تسجيل الموظف', 'معرّف الشارة'],
        ...$rows,
    ])->map(fn (array $row) => collect($row)));

    return $importer;
}

it('imports the Odoo export with its Arabic columns', function () {
    $importer = importOdooRows([
        ['عبد الرحمن  سامي فؤاد', null, 'SAMI.TEST@EXAMPLE.COM', 'شركة التجربة', 'ادارة الحسابات', null, 'محاسب ', null, 46251, '1001', '041263237606'],
        ['كريم نادر', null, null, 'شركة التجربة', 'ادارة الحسابات', 'عبد الرحمن سامي فؤاد', 'محاسب', null, '2025-12-01', '1002', null],
    ]);

    expect($importer->errors)->toBe([])
        ->and($importer->created)->toBe(2)
        ->and($importer->createdCompanies)->toBe(['شركة التجربة']);

    $first = Employee::query()->where('employee_code', '1001')->sole();
    $second = Employee::query()->where('employee_code', '1002')->sole();
    $company = AttendanceSite::query()->sole();

    expect($first)
        ->first_name->toBe('عبد الرحمن')
        ->last_name->toBe('سامي فؤاد')
        ->email->toBe('sami.test@example.com')
        ->badge_id->toBe('041263237606')
        ->username->toBe('1001')
        ->and($first->hire_date->toDateString())->toBe('2026-08-17')
        ->and($first->attendance_site_id)->toBe($company->id)
        ->and($first->department->name_ar)->toBe('ادارة الحسابات')
        ->and($first->jobTitle->name_ar)->toBe('محاسب')
        ->and($second->manager_id)->toBe($first->id)
        ->and($second->hire_date->toDateString())->toBe('2025-12-01')
        ->and(JobTitle::query()->count())->toBe(1)
        ->and(Department::query()->count())->toBe(1)
        ->and($company->is_active)->toBeFalse()
        ->and($company->latitude)->toBeNull();
});

it('updates an employee imported again and uses the existing company', function () {
    $company = attendanceSite(['name_ar' => 'شركة التجربة']);
    Employee::factory()->create(['employee_code' => '1001', 'first_name' => 'قديم']);

    $importer = importOdooRows([
        ['كريم نادر', null, null, 'شركة التجربة', null, null, null, null, null, '1001', null],
    ]);

    expect($importer->updated)->toBe(1)
        ->and($importer->createdCompanies)->toBe([])
        ->and(Employee::query()->where('employee_code', '1001')->sole())
        ->first_name->toBe('كريم')
        ->attendance_site_id->toBe($company->id);
});

it('reports a duplicate email and an unknown manager without stopping the import', function () {
    Employee::factory()->create(['email' => 'taken@example.com']);

    $importer = importOdooRows([
        ['كريم نادر', null, 'taken@example.com', null, null, null, null, null, null, '1001', null],
        ['سامي فؤاد', null, null, null, null, 'شخص غير موجود', null, null, null, '1002', null],
    ]);

    expect($importer->created)->toBe(1)
        ->and($importer->errors)->toHaveCount(2);
});

it('refuses scans at an imported company that has no location yet', function () {
    importOdooRows([['كريم نادر', null, null, 'شركة التجربة', null, null, null, null, null, '1001', null]]);
    $company = AttendanceSite::query()->sole();
    $company->update(['is_active' => true]);
    actingAsEmployee(Employee::query()->sole());

    $this->postJson('/api/v1/attendance/scan', [
        'code' => app(QrCodeService::class)->content($company),
        'latitude' => 30.0444, 'longitude' => 31.2357, 'accuracy' => 10, 'is_mocked' => false,
    ])->assertUnprocessable()->assertJsonPath('error_code', 'invalid_code');
});

it('imports the HR sheet with its Arabic columns', function () {
    $importer = app(EmployeeImporter::class);

    $importer->collection(collect([
        ['كود الموظف', 'اسم الموظف', ' اسم الشركة', 'القسم', 'المنصب الوظيفي', 'تاريخ الالتحاق', 'الراتب', 'رقم الهوية', 'رقم التليفون'],
        ['7790', 'إبراهيم عبد المنعم عبد الفتاح', 'المتحدة - مصراتة', 'ادارة الحسابات', 'محاسب', '2026-08-17', '100', '119900112233', '915655858'],
        [null, null, null, null, null, null, null, null, null],
    ])->map(fn (array $row) => collect($row)));

    expect($importer->errors)->toBe([])
        ->and($importer->created)->toBe(1);

    $employee = Employee::query()->where('employee_code', '7790')->sole();

    expect($employee)
        ->first_name->toBe('إبراهيم')
        ->last_name->toBe('عبد المنعم عبد الفتاح')
        ->national_id->toBe('119900112233')
        ->phone->toBe('915655858')
        ->and($employee->basic_salary)->toEqual('100.00')
        ->and($employee->hire_date->toDateString())->toBe('2026-08-17')
        ->and($employee->company->name_ar)->toBe('المتحدة - مصراتة')
        ->and($employee->department->name_ar)->toBe('ادارة الحسابات')
        ->and($employee->jobTitle->name_ar)->toBe('محاسب');
});
