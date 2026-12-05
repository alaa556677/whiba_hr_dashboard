<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;

/**
 * The GET routes of the admin panel, with a record id filled in from the seeded data.
 *
 * @return array<string, string>
 */
function adminPageUrls(): array
{
    $urls = [];

    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        foreach ($resource::getPages() as $name => $page) {
            $parameters = [];

            if (str_contains($page->getPage()::getRoutePath(), '{record}') || in_array($name, ['view', 'edit'], true)) {
                $record = $resource::getModel()::query()->first();

                if (! $record) {
                    continue;
                }

                $parameters = ['record' => $record];
            }

            $urls[class_basename($resource).'.'.$name] = $resource::getUrl($name, $parameters);
        }
    }

    foreach (Filament::getPanel('admin')->getPages() as $page) {
        $urls[class_basename($page)] = $page::getUrl();
    }

    return $urls;
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
});

it('renders every dashboard page with the demo data for a super admin', function () {
    $this->seed(DatabaseSeeder::class);
    $this->actingAs(User::query()->where('email', 'admin@whiba.test')->sole());

    $urls = adminPageUrls();
    expect(count($urls))->toBeGreaterThan(30);

    foreach (['ar', 'en'] as $locale) {
        foreach ($urls as $name => $url) {
            $status = $this->withSession(['locale' => $locale])->get($url)->getStatusCode();

            expect($status)->toBe(200, "{$name} ({$locale}) returned {$status}");
        }
    }
});

it('redirects guests to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('refuses an inactive dashboard user', function () {
    $this->actingAs(User::factory()->inactive()->create())->get('/admin')->assertForbidden();
});

it('hides finance pages from the HR role and HR pages from the finance role', function () {
    $hr = dashboardUser(User::RoleHr);
    $finance = dashboardUser(User::RoleFinance);

    $this->actingAs($hr)->get('/admin/employees')->assertOk();
    $this->actingAs($hr)->get('/admin/roles')->assertForbidden();

    $this->actingAs($finance)->get('/admin/payroll-periods')->assertOk();
    $this->actingAs($finance)->get('/admin/settings')->assertForbidden();
});
