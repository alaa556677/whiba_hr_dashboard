<?php

use App\Enums\QrMode;
use App\Filament\Resources\AttendanceSiteResource\Pages\CreateAttendanceSite;
use App\Models\AttendanceSite;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleSuperAdmin));
});

it('creates a company without a map or QR settings and gives it a rotating code', function () {
    Livewire::test(CreateAttendanceSite::class)
        ->assertFormFieldDoesNotExist('map')
        ->assertFormFieldDoesNotExist('qr_mode')
        ->assertFormFieldDoesNotExist('qr_rotation_seconds')
        ->fillForm([
            'name_ar' => 'شركة النيل',
            'name_en' => 'Nile Co',
            'address' => 'الدفنيه',
            'timezone' => 'Africa/Cairo',
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'radius_meters' => 20,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(AttendanceSite::query()->where('name_en', 'Nile Co')->sole())
        ->qr_mode->toBe(QrMode::Rotating)
        ->qr_rotation_seconds->toBe(30)
        ->radius_meters->toBe(20)
        ->address->toBe('الدفنيه');
});

it('fills the coordinates from a written place name', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
        ['lat' => '31.0841000', 'lon' => '30.9472000', 'display_name' => 'الدفنية، كفر الشيخ، مصر'],
    ])]);

    Livewire::test(CreateAttendanceSite::class)
        ->fillForm(['address' => 'الدفنيه'])
        ->callFormComponentAction('address', 'find_location')
        ->assertFormSet(['latitude' => 31.0841, 'longitude' => 30.9472])
        ->assertNotified();

    Http::assertSent(fn ($request): bool => $request['q'] === 'الدفنيه' && $request['countrycodes'] === 'eg');
});

it('reads the coordinates from a pasted Google Maps link without calling the geocoder', function () {
    Http::fake();

    Livewire::test(CreateAttendanceSite::class)
        ->fillForm(['address' => 'https://www.google.com/maps/place/x/@31.0841234,30.9472111,15z'])
        ->callFormComponentAction('address', 'find_location')
        ->assertFormSet(['latitude' => 31.0841234, 'longitude' => 30.9472111]);

    Http::assertNothingSent();
});

it('keeps the coordinates and warns when the place is not found', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);

    Livewire::test(CreateAttendanceSite::class)
        ->fillForm(['address' => 'مكان غير موجود', 'latitude' => 30.5, 'longitude' => 31.5])
        ->callFormComponentAction('address', 'find_location')
        ->assertFormSet(['latitude' => 30.5, 'longitude' => 31.5])
        ->assertNotified(__('The place was not found. Enter the latitude and longitude yourself.'));
});
