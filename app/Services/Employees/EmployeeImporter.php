<?php

namespace App\Services\Employees;

use App\Models\AttendanceSite;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Bulk import of employees from Excel. The first row holds the column names, in English
 * (employee_code, username, first_name, last_name, full_name, email, phone, company, department,
 * job_title, manager, hire_date, badge_id, basic_salary, insured_wage, national_id, payment_method,
 * bank_name, bank_account_last4, shift) or as exported by Odoo in Arabic ("اسم الموظف", "الشركة",
 * "رقم تسجيل الموظف", …; see HEADERS). Other columns are ignored.
 *
 * Existing codes are updated. A new employee without a username gets the employee code in lower case.
 * Companies, departments and job titles are matched by name and created when missing; a new company
 * is inactive until its location is set. Managers are matched by full name once every row is in.
 */
class EmployeeImporter implements ToCollection
{
    /**
     * Column names (lower case, single spaces) => field.
     *
     * @var array<string, string>
     */
    public const HEADERS = [
        'اسم الموظف' => 'full_name',
        'الاسم' => 'full_name',
        'name' => 'full_name',
        'employee name' => 'full_name',
        'البريد الإلكتروني للعمل' => 'email',
        'البريد الإلكتروني' => 'email',
        'work email' => 'email',
        'الهاتف المحمول للعمل' => 'phone',
        'هاتف العمل' => 'phone',
        'الموبايل' => 'phone',
        'رقم التليفون' => 'phone',
        'رقم الهاتف' => 'phone',
        'work mobile' => 'phone',
        'الشركة' => 'company',
        'اسم الشركة' => 'company',
        'القسم' => 'department',
        'المدير' => 'manager',
        'المنصب الوظيفي' => 'job_title',
        'المسمى الوظيفي' => 'job_title',
        'job position' => 'job_title',
        'تاريخ أول عقد' => 'hire_date',
        'تاريخ التعيين' => 'hire_date',
        'تاريخ الالتحاق' => 'hire_date',
        'first contract date' => 'hire_date',
        'رقم تسجيل الموظف' => 'employee_code',
        'كود الموظف' => 'employee_code',
        'registration number of the employee' => 'employee_code',
        'معرّف الشارة' => 'badge_id',
        'معرف الشارة' => 'badge_id',
        'badge id' => 'badge_id',
        'الرقم القومي' => 'national_id',
        'رقم الهوية' => 'national_id',
        'الراتب' => 'basic_salary',
        'الراتب الأساسي' => 'basic_salary',
        'identification no' => 'national_id',
    ];

    /** First words that belong to the next one in Arabic names ("عبد الله" is one name). */
    private const NAME_PREFIXES = ['عبد', 'عبدال', 'ابو', 'أبو', 'ام', 'أم'];

    public int $created = 0;

    public int $updated = 0;

    /** @var list<string> */
    public array $errors = [];

    /** @var array<string, string> employee_code => temporary password */
    public array $passwords = [];

    /** @var list<string> Names of the companies this import created (their location must be set). */
    public array $createdCompanies = [];

    public function __construct(private EmployeeAccountService $accounts) {}

    /**
     * @param  Collection<int, Collection<int|string, mixed>>  $rows  Raw rows with the column names first, or rows already keyed by field.
     */
    public function collection(Collection $rows): void
    {
        $rows = $this->keyByField($rows);

        /** @var array<string, string> $managers employee_code => manager name */
        $managers = [];

        foreach ($rows as $index => $data) {
            $line = $index + 2;

            if (collect($data)->filter(fn ($value) => filled($value))->isEmpty()) {
                continue;
            }

            $data = $this->prepare($data);

            $validator = Validator::make($data, [
                'employee_code' => ['required', 'max:30'],
                'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['nullable', 'string', 'max:100'],
                'email' => ['nullable', 'email'],
                'phone' => ['nullable', 'string', 'max:30'],
                'hire_date' => ['nullable', 'date'],
                'basic_salary' => ['nullable', 'numeric', 'min:0'],
            ]);

            if ($validator->fails()) {
                $this->fail($line, $validator->errors()->first());

                continue;
            }

            $username = mb_strtolower((string) ($data['username'] ?? $data['employee_code']));
            $usernameTaken = Employee::withTrashed()
                ->where('username', $username)
                ->where('employee_code', '!=', $data['employee_code'])
                ->exists();

            if ($usernameTaken) {
                $this->fail($line, __('The username :username is already taken.', ['username' => $username]));

                continue;
            }

            try {
                DB::transaction(fn () => $this->save($data));
            } catch (QueryException $exception) {
                $this->fail($line, $this->describe($exception));

                continue;
            }

            if (filled($data['manager'] ?? null)) {
                $managers[$data['employee_code']] = $data['manager'];
            }
        }

        $this->linkManagers($managers);
    }

    /**
     * @param  Collection<int, Collection<int|string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function keyByField(Collection $rows): array
    {
        $first = $rows->first();

        if ($first === null) {
            return [];
        }

        if (! is_int(array_key_first($first->all()))) {
            return $rows->map(fn (Collection $row): array => $row->all())->values()->all();
        }

        $fields = $first->map(function ($header): ?string {
            $name = $this->normalize((string) $header);

            return self::HEADERS[$name] ?? (preg_match('/^[a-z0-9_]+$/', $name) ? $name : null);
        });

        return $rows->skip(1)->map(fn (Collection $row): array => $fields
            ->filter()
            ->mapWithKeys(fn (string $field, int $column): array => [$field => $row[$column] ?? null])
            ->all()
        )->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepare(array $data): array
    {
        $data = array_map(function ($value) {
            if (! is_string($value)) {
                return $value;
            }

            $value = trim(preg_replace('/\s+/u', ' ', $value));

            return $value === '' ? null : $value;
        }, $data);

        if (isset($data['full_name']) && blank($data['first_name'] ?? null)) {
            [$data['first_name'], $data['last_name']] = $this->splitName((string) $data['full_name']);
        }

        foreach (['employee_code', 'badge_id', 'national_id', 'phone', 'username'] as $field) {
            if (isset($data[$field]) && is_float($data[$field]) && floor($data[$field]) === $data[$field]) {
                $data[$field] = (string) (int) $data[$field];
            } elseif (isset($data[$field])) {
                $data[$field] = (string) $data[$field];
            }
        }

        $data['hire_date'] = $this->date($data['hire_date'] ?? null) ?? ($data['hire_date'] ?? null);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data): void
    {
        $employee = Employee::withTrashed()->firstOrNew(['employee_code' => $data['employee_code']]);
        $isNew = ! $employee->exists;

        $departmentId = $this->findOrCreate(Department::class, $data['department'] ?? null);

        $employee->fill(array_filter([
            'username' => $data['username'] ?? null,
            'badge_id' => $data['badge_id'] ?? null,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? ($isNew ? '' : null),
            'email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null,
            'phone' => isset($data['phone']) ? preg_replace('/[^\d+]/', '', $data['phone']) : null,
            'attendance_site_id' => $this->company($data['company'] ?? null),
            'department_id' => $departmentId,
            'job_title_id' => $this->findOrCreate(JobTitle::class, $data['job_title'] ?? null, ['department_id' => $departmentId]),
            'shift_id' => isset($data['shift']) ? Shift::query()->where('name', $data['shift'])->value('id') : null,
            'hire_date' => $data['hire_date'] ?? null,
            'basic_salary' => $data['basic_salary'] ?? null,
            'insured_wage' => $data['insured_wage'] ?? null,
            'national_id' => $data['national_id'] ?? null,
            'payment_method' => $data['payment_method'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'bank_account_last4' => isset($data['bank_account_last4']) ? substr((string) $data['bank_account_last4'], -4) : null,
        ], fn ($value) => $value !== null));

        $employee->username ??= mb_strtolower($data['employee_code']);

        if ($isNew) {
            $password = $this->accounts->temporaryPassword();
            $employee->password = $password;
        }

        $employee->save();

        if ($isNew) {
            $this->passwords[$employee->employee_code] = $password;
            $this->created++;
        } else {
            $this->updated++;
        }
    }

    /**
     * Splits "عبد التواب احمد علي" into ["عبد التواب", "احمد علي"].
     *
     * @return array{0: string, 1: string}
     */
    private function splitName(string $fullName): array
    {
        $words = explode(' ', $fullName);
        $first = array_shift($words);

        if (in_array($first, self::NAME_PREFIXES, true) && $words !== []) {
            $first .= ' '.array_shift($words);
        }

        return [$first, implode(' ', $words)];
    }

    private function date(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return is_numeric($value)
                ? CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString()
                : CarbonImmutable::parse((string) $value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The company with this name; a new one is created inactive and without a location.
     */
    private function company(?string $name): ?int
    {
        if (blank($name)) {
            return null;
        }

        $company = AttendanceSite::query()->where('name_ar', $name)->orWhere('name_en', $name)->first();

        if ($company === null) {
            $company = AttendanceSite::query()->create(['name_ar' => $name, 'name_en' => $name, 'is_active' => false]);
            $this->createdCompanies[] = $name;
        }

        return $company->id;
    }

    /**
     * @param  class-string<Department|JobTitle>  $model
     * @param  array<string, mixed>  $attributes
     */
    private function findOrCreate(string $model, mixed $name, array $attributes = []): ?int
    {
        if (blank($name)) {
            return null;
        }

        return $model::query()->where('name_ar', $name)->orWhere('name_en', $name)->value('id')
            ?? $model::query()->create(['name_ar' => $name, 'name_en' => $name, ...$attributes])->id;
    }

    /**
     * @param  array<string, string>  $managers  employee_code => manager name
     */
    private function linkManagers(array $managers): void
    {
        if ($managers === []) {
            return;
        }

        $byName = Employee::query()->get(['id', 'first_name', 'last_name'])
            ->keyBy(fn (Employee $employee): string => $this->normalize($employee->full_name));

        foreach ($managers as $code => $managerName) {
            $manager = $byName->get($this->normalize($managerName));

            if ($manager === null) {
                $this->errors[] = __('Employee :code: the manager :name was not found.', ['code' => $code, 'name' => $managerName]);

                continue;
            }

            Employee::query()->where('employee_code', $code)->whereKeyNot($manager->id)->update(['manager_id' => $manager->id]);
        }
    }

    private function normalize(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    private function fail(int $line, string $error): void
    {
        $this->errors[] = __('Line :line: :error', ['line' => $line, 'error' => $error]);
    }

    private function describe(QueryException $exception): string
    {
        foreach (['email' => 'Email', 'phone' => 'Phone', 'badge_id' => 'Badge ID', 'username' => 'Username'] as $column => $label) {
            if (str_contains($exception->getMessage(), $column)) {
                return __('The :field is already used by another employee.', ['field' => __($label)]);
            }
        }

        return __('The row could not be saved.');
    }
}
