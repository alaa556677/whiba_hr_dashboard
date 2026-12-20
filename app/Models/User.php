<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Traits\HasRoles;

/**
 * A dashboard user (super admin, HR, finance, direct manager, company admin).
 * A manager is linked to their employee record through employee_id; a company admin to their company through
 * attendance_site_id, and then only sees that company's employees and their records (see CompanyScope).
 */
#[Fillable(['name', 'username', 'email', 'password', 'employee_id', 'attendance_site_id', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsChanges, Notifiable;

    public const RoleSuperAdmin = 'super_admin';

    public const RoleHr = 'hr';

    public const RoleFinance = 'finance';

    public const RoleManager = 'manager';

    public const RoleCompanyAdmin = 'company_admin';

    /**
     * The signed-in dashboard user, typed so editors and static analysis know its methods.
     */
    public static function current(): ?self
    {
        $user = Auth::user();

        return $user instanceof self ? $user : null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * The company a company admin manages.
     *
     * @return BelongsTo<AttendanceSite, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(AttendanceSite::class, 'attendance_site_id');
    }

    /**
     * Usernames are kept lower-case and trimmed, so signing in does not depend on letter case.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function username(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => blank($value) ? null : mb_strtolower(trim($value)));
    }

    /**
     * The company whose data this user is limited to, or null when they see every company.
     */
    public function scopedCompanyId(): ?int
    {
        if ($this->attendance_site_id === null || $this->isSuperAdmin()) {
            return null;
        }

        return (int) $this->attendance_site_id;
    }

    /**
     * The company the signed-in dashboard user is limited to, or null (no one signed in, or they see every company).
     * Only a user the request has already resolved is checked, so API and console code is never limited.
     */
    public static function currentScopedCompanyId(): ?int
    {
        $guard = Auth::guard('web');

        if (! $guard->hasUser()) {
            return null;
        }

        $user = $guard->user();

        return $user instanceof self ? $user->scopedCompanyId() : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::RoleSuperAdmin);
    }

    /**
     * Whether this user only sees their own team (direct manager without HR-wide access).
     */
    public function isTeamScoped(): bool
    {
        return ! $this->isSuperAdmin() && ! $this->can('requests.view_all');
    }
}
