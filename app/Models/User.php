<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Traits\HasRoles;

/**
 * A dashboard user (super admin, HR, finance, direct manager).
 * A manager is linked to their employee record through employee_id.
 */
#[Fillable(['name', 'email', 'password', 'employee_id', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsChanges, Notifiable;

    public const RoleSuperAdmin = 'super_admin';

    public const RoleHr = 'hr';

    public const RoleFinance = 'finance';

    public const RoleManager = 'manager';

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
