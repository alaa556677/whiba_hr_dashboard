<?php

use App\Enums\CustodyCondition;
use App\Enums\EmployeeStatus;
use App\Filament\Resources\CustodyItemResource\Pages\ManageCustodyItems;
use App\Filament\Resources\EmployeeResource;
use App\Models\CustodyItem;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
});

describe('GET /custody', function () {
    it('lists only the items the employee still holds', function () {
        $employee = actingAsEmployee();
        CustodyItem::factory()->for($employee)->create(['received_at' => '2024-03-10', 'serial_number' => 'DL-5420-88731']);
        CustodyItem::factory()->for($employee)->returned()->create();
        CustodyItem::factory()->create();

        $this->getJson('/api/v1/custody', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.name', 'لابتوب Dell Latitude 5420')
            ->assertJsonPath('data.items.0.category', 'laptop')
            ->assertJsonPath('data.items.0.serial_number', 'DL-5420-88731')
            ->assertJsonPath('data.items.0.received_at', '2024-03-10')
            ->assertJsonPath('data.items.0.condition', 'good');
    });

    it('returns the item name in English', function () {
        $employee = actingAsEmployee();
        CustodyItem::factory()->for($employee)->create();

        $this->getJson('/api/v1/custody', ['Accept-Language' => 'en'])
            ->assertJsonPath('data.items.0.name', 'Dell Latitude 5420 laptop')
            ->assertJsonPath('data.items.0.condition_label', 'Good');
    });

    it('needs a token', function () {
        $this->getJson('/api/v1/custody')->assertUnauthorized()->assertJsonPath('error_code', 'unauthenticated');
    });
});

describe('dashboard', function () {
    it('records the return of an item', function () {
        $user = dashboardUser(User::RoleHr);
        $this->actingAs($user);
        $item = CustodyItem::factory()->create();

        Livewire::test(ManageCustodyItems::class)
            ->callTableAction('return', $item, ['returned_at' => '2026-12-01', 'condition' => CustodyCondition::NeedsMaintenance->value])
            ->assertHasNoTableActionErrors();

        expect($item->fresh())
            ->returned_at->toDateString()->toBe('2026-12-01')
            ->condition->toBe(CustodyCondition::NeedsMaintenance)
            ->returned_to->toBe($user->id);
    });

    it('hands over an item and records who handed it', function () {
        $user = dashboardUser(User::RoleHr);
        $this->actingAs($user);
        $employee = Employee::factory()->create();

        Livewire::test(ManageCustodyItems::class)
            ->callAction('create', [
                'employee_id' => $employee->id,
                'name_ar' => 'هاتف',
                'name_en' => 'Phone',
                'category' => 'phone',
                'received_at' => '2026-12-01',
                'condition' => 'good',
            ])
            ->assertHasNoActionErrors();

        expect(CustodyItem::query()->sole())
            ->employee_id->toBe($employee->id)
            ->handed_by->toBe($user->id);
    });

    it('warns when an employee who leaves still holds custody', function () {
        $employee = Employee::factory()->create(['status' => EmployeeStatus::Terminated]);
        CustodyItem::factory()->for($employee)->count(2)->create();
        CustodyItem::factory()->for($employee)->returned()->create();

        expect(EmployeeResource::custodyWarning($employee))->toContain('2')
            ->and(EmployeeResource::custodyWarning(Employee::factory()->create()))->toBeNull();
    });
});
