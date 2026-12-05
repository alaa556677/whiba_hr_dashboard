<?php

namespace App\Services\Employees;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\Shift;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Bulk import of employees from Excel. Heading row:
 * employee_code, username, first_name, last_name, email, phone, department, job_title, hire_date,
 * basic_salary, insured_wage, national_id, payment_method, bank_name, bank_account_last4, shift
 * (department / job_title / shift by name). Existing codes are updated. A new employee without
 * a username gets the employee code in lower case.
 */
class EmployeeImporter implements ToCollection, WithHeadingRow
{
    public int $created = 0;

    public int $updated = 0;

    /** @var list<string> */
    public array $errors = [];

    /** @var array<string, string> employee_code => temporary password */
    public array $passwords = [];

    public function __construct(private EmployeeAccountService $accounts) {}

    /**
     * @param  Collection<int, Collection<string, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $data = $row->map(fn ($value) => is_string($value) ? trim($value) : $value)->all();
            $line = $index + 2;

            $validator = Validator::make($data, [
                'employee_code' => ['required'],
                'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'email' => ['nullable', 'email'],
                'phone' => ['nullable', 'string', 'max:30', 'required_without:email'],
                'basic_salary' => ['nullable', 'numeric', 'min:0'],
            ]);

            if ($validator->fails()) {
                $this->errors[] = __('Line :line: :error', ['line' => $line, 'error' => $validator->errors()->first()]);

                continue;
            }

            $username = mb_strtolower((string) ($data['username'] ?? $data['employee_code']));
            $usernameTaken = Employee::withTrashed()
                ->where('username', $username)
                ->where('employee_code', '!=', (string) $data['employee_code'])
                ->exists();

            if ($usernameTaken) {
                $this->errors[] = __('Line :line: :error', ['line' => $line, 'error' => __('The username :username is already taken.', ['username' => $username])]);

                continue;
            }

            DB::transaction(function () use ($data): void {
                $employee = Employee::withTrashed()->firstOrNew(['employee_code' => (string) $data['employee_code']]);
                $isNew = ! $employee->exists;

                $employee->fill(array_filter([
                    'username' => isset($data['username']) ? (string) $data['username'] : null,
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null,
                    'phone' => isset($data['phone']) ? preg_replace('/[^\d+]/', '', (string) $data['phone']) : null,
                    'department_id' => $this->lookup(Department::class, $data['department'] ?? null),
                    'job_title_id' => $this->lookup(JobTitle::class, $data['job_title'] ?? null),
                    'shift_id' => isset($data['shift']) ? Shift::query()->where('name', $data['shift'])->value('id') : null,
                    'hire_date' => $data['hire_date'] ?? null,
                    'basic_salary' => $data['basic_salary'] ?? null,
                    'insured_wage' => $data['insured_wage'] ?? null,
                    'national_id' => isset($data['national_id']) ? (string) $data['national_id'] : null,
                    'payment_method' => $data['payment_method'] ?? null,
                    'bank_name' => $data['bank_name'] ?? null,
                    'bank_account_last4' => isset($data['bank_account_last4']) ? substr((string) $data['bank_account_last4'], -4) : null,
                ], fn ($value) => $value !== null && $value !== ''));

                $employee->username ??= (string) $data['employee_code'];

                if ($isNew) {
                    $password = $this->accounts->temporaryPassword();
                    $employee->password = $password;
                    $employee->must_change_password = true;
                    $this->passwords[$employee->employee_code] = $password;
                }

                $employee->save();
                $isNew ? $this->created++ : $this->updated++;
            });
        }
    }

    /**
     * @param  class-string<Department|JobTitle>  $model
     */
    private function lookup(string $model, mixed $name): ?int
    {
        if (blank($name)) {
            return null;
        }

        return $model::query()->where('name_ar', $name)->orWhere('name_en', $name)->value('id');
    }
}
