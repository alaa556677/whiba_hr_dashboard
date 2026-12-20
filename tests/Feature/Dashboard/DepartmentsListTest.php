<?php

use App\Filament\Resources\DepartmentResource\Pages\ManageDepartments;
use App\Filament\Resources\JobTitleResource\Pages\ManageJobTitles;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleHr));
});

it('lists departments with the most employees first and only flips between most and fewest', function () {
    $small = Department::factory()->create();
    $large = Department::factory()->create();
    $medium = Department::factory()->create();

    Employee::factory()->count(1)->create(['department_id' => $small->id]);
    Employee::factory()->count(3)->create(['department_id' => $large->id]);
    Employee::factory()->count(2)->create(['department_id' => $medium->id]);

    Livewire::test(ManageDepartments::class)
        ->assertCanSeeTableRecords([$large, $medium, $small], inOrder: true)
        ->call('sortTable', 'employees_count')
        ->assertSet('tableSortDirection', 'asc')
        ->assertCanSeeTableRecords([$small, $medium, $large], inOrder: true)
        ->call('sortTable', 'employees_count')
        ->assertSet('tableSortColumn', 'employees_count')
        ->assertSet('tableSortDirection', 'desc')
        ->assertCanSeeTableRecords([$large, $medium, $small], inOrder: true);
});

it('lists job titles with the most employees first and only flips between most and fewest', function () {
    $small = JobTitle::factory()->create();
    $large = JobTitle::factory()->create();

    Employee::factory()->count(1)->create(['job_title_id' => $small->id]);
    Employee::factory()->count(2)->create(['job_title_id' => $large->id]);

    Livewire::test(ManageJobTitles::class)
        ->assertCanSeeTableRecords([$large, $small], inOrder: true)
        ->call('sortTable', 'employees_count')
        ->assertCanSeeTableRecords([$small, $large], inOrder: true)
        ->call('sortTable', 'employees_count')
        ->assertSet('tableSortColumn', 'employees_count')
        ->assertCanSeeTableRecords([$large, $small], inOrder: true);
});
