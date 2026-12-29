<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleSuperAdmin));
});

function topbarTitle(string $html): ?string
{
    preg_match('/<h1 class="whiba-topbar-title">(.*?)<\/h1>/s', $html, $matches);

    return isset($matches[1]) ? html_entity_decode(trim($matches[1]), ENT_QUOTES) : null;
}

it('shows the open page title in the top bar', function (Closure $url, Closure $title) {
    $html = $this->get($url())->assertOk()->getContent();

    expect(topbarTitle($html))->toBe($title());
})->with([
    'dashboard' => [fn () => Dashboard::getUrl(), fn () => __('Dashboard')],
    'employees list' => [fn () => EmployeeResource::getUrl(), fn () => EmployeeResource::getPluralModelLabel()],
]);

it('escapes a name shown as the title', function () {
    $employee = Employee::factory()->create(['first_name' => '<b>Ali</b>', 'last_name' => 'Omar']);

    $html = $this->get(EmployeeResource::getUrl('view', ['record' => $employee]))->assertOk()->getContent();

    expect(topbarTitle($html))->toContain('<b>Ali</b>')
        ->and($html)->not->toContain('<h1 class="whiba-topbar-title"><b>');
});
