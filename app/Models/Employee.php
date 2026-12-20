<?php

namespace App\Models;

use App\Enums\EmployeeStatus;
use App\Enums\LoanStatus;
use App\Enums\PaymentMethod;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

/**
 * An employee of the company. Employees use the mobile app only and log in
 * with Sanctum bearer tokens; they are created by admins (no registration).
 */
#[Fillable([
    'employee_code', 'username', 'first_name', 'last_name', 'email', 'phone', 'password', 'avatar',
    'job_title_id', 'department_id', 'manager_id', 'hire_date', 'shift_id', 'attendance_site_id', 'status', 'basic_salary', 'allowances',
    'payment_method', 'bank_name', 'bank_account_last4', 'national_id', 'national_id_expires_at', 'insured_wage',
    'language', 'notifications_enabled', 'fcm_token', 'last_login_at',
])]
#[Hidden(['password', 'password_encrypted', 'remember_token', 'fcm_token', 'national_id'])]
#[ScopedBy([CompanyScope::class])]
class Employee extends Authenticatable
{
    use HasApiTokens, HasFactory, LogsChanges, SoftDeletes;

    protected static function booted(): void
    {
        // A company admin can only add or move employees into their own company.
        static::saving(function (Employee $employee): void {
            $companyId = User::currentScopedCompanyId();

            if ($companyId !== null) {
                $employee->attendance_site_id = $companyId;
            }
        });
    }

    /**
     * Find an employee by username, email or phone (what the app's login field accepts).
     */
    public static function findByLogin(string $login): ?self
    {
        $login = mb_strtolower(trim($login));

        if ($login === '') {
            return null;
        }

        $phone = preg_replace('/[^\d+]/', '', $login) ?? $login;

        // Numbers are stored with their country code, so "01093203745" also finds "+201093203745".
        $phones = preg_match('/^[\d\s+\-()]+$/', $login) === 1
            ? array_values(array_unique(array_filter([$phone, PhoneNumber::normalize($login)])))
            : array_filter([$phone]);

        return static::query()
            ->where(fn (Builder $query) => $query
                ->where('username', $login)
                ->orWhere('email', $login)
                ->when($phones !== [], fn (Builder $query) => $query->orWhereIn('phone', $phones)))
            ->first();
    }

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'status' => EmployeeStatus::class,
            'basic_salary' => 'decimal:2',
            'allowances' => 'array',
            'payment_method' => PaymentMethod::class,
            'national_id_expires_at' => 'date',
            'insured_wage' => 'decimal:2',
            'notifications_enabled' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JobTitle, $this>
     */
    public function jobTitle(): BelongsTo
    {
        return $this->belongsTo(JobTitle::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function team(): HasMany
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * The company (attendance site) this employee works at: the only one whose QR code they may scan.
     *
     * @return BelongsTo<AttendanceSite, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(AttendanceSite::class, 'attendance_site_id');
    }

    /**
     * The dashboard user linked to this employee (managers).
     *
     * @return HasOne<User, $this>
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * @return HasMany<AttendanceScan, $this>
     */
    public function attendanceScans(): HasMany
    {
        return $this->hasMany(AttendanceScan::class);
    }

    /**
     * @return HasMany<EmployeeRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(EmployeeRequest::class);
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return HasMany<Incentive, $this>
     */
    public function incentives(): HasMany
    {
        return $this->hasMany(Incentive::class);
    }

    /**
     * @return HasMany<Deduction, $this>
     */
    public function deductions(): HasMany
    {
        return $this->hasMany(Deduction::class);
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * @return HasOne<Loan, $this>
     */
    public function activeLoan(): HasOne
    {
        return $this->hasOne(Loan::class)->where('status', LoanStatus::Active)->latestOfMany();
    }

    /**
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * Every custody item handed to this employee, returned ones included.
     *
     * @return HasMany<CustodyItem, $this>
     */
    public function custodyItems(): HasMany
    {
        return $this->hasMany(CustodyItem::class);
    }

    /**
     * @return HasMany<EmployeeNotification, $this>
     */
    public function appNotifications(): HasMany
    {
        return $this->hasMany(EmployeeNotification::class);
    }

    /**
     * @param  Builder<Employee>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', EmployeeStatus::Active);
    }

    /**
     * Usernames are stored in lower case so the login is case-insensitive.
     */
    /**
     * A plain password set by the admin is hashed for login and also kept encrypted, so the admin can
     * show it again on the profile after confirming their own password. An already-hashed value is
     * stored as is, with no readable copy.
     */
    protected function password(): Attribute
    {
        return Attribute::set(fn (?string $value): array => match (true) {
            blank($value) => ['password' => $value],
            Hash::isHashed($value) => ['password' => $value, 'password_encrypted' => null],
            default => ['password' => Hash::make($value), 'password_encrypted' => Crypt::encryptString($value)],
        });
    }

    /**
     * The app password the admin last set, or null when it was set before copies were kept.
     */
    public function readablePassword(): ?string
    {
        return filled($this->password_encrypted) ? Crypt::decryptString($this->password_encrypted) : null;
    }

    protected function username(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => filled($value) ? mb_strtolower(trim($value)) : null);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }

    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $first = mb_substr((string) $this->first_name, 0, 1);
            $last = mb_substr((string) $this->last_name, 0, 1);

            return mb_strtoupper($first.($last !== '' ? ' '.$last : ''));
        });
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('public');

            return $this->avatar ? $disk->url($this->avatar) : null;
        });
    }

    public function isActive(): bool
    {
        return $this->status === EmployeeStatus::Active;
    }

    /**
     * Allowances as a normalized list: code, name_ar, name_en, amount.
     *
     * @return list<array{code: string, name_ar: string, name_en: string, amount: float}>
     */
    public function allowanceItems(): array
    {
        return collect($this->allowances ?? [])
            ->filter(fn ($item): bool => is_array($item) && (float) ($item['amount'] ?? 0) > 0)
            ->map(fn (array $item): array => [
                'code' => (string) ($item['code'] ?? 'allowance'),
                'name_ar' => (string) ($item['name_ar'] ?? $item['name_en'] ?? 'بدل'),
                'name_en' => (string) ($item['name_en'] ?? $item['name_ar'] ?? 'Allowance'),
                'amount' => round((float) $item['amount'], 2),
            ])
            ->values()
            ->all();
    }

    public function allowancesTotal(): float
    {
        return round(array_sum(array_column($this->allowanceItems(), 'amount')), 2);
    }

    /**
     * The sites this employee may use: only their own company, when it is active.
     *
     * @return Builder<AttendanceSite>
     */
    public function allowedSitesQuery(): Builder
    {
        return AttendanceSite::query()
            ->active()
            ->whereKey($this->attendance_site_id ?? 0);
    }

    /**
     * An employee may only scan at the company they are assigned to; one without a company may not scan anywhere.
     */
    public function canUseSite(AttendanceSite $site): bool
    {
        return $this->attendance_site_id !== null && (int) $this->attendance_site_id === $site->id;
    }

    /**
     * Revoke every API token (log out of all devices).
     */
    public function revokeAllTokens(): void
    {
        $this->tokens()->delete();
    }
}
