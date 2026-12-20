<?php

use App\Support\PhoneNumber;

it('splits a stored number into its country and national part', function (?string $phone, string $country, string $national) {
    expect(PhoneNumber::split($phone))->toBe([$country, $national]);
})->with([
    'Egypt' => ['+201093203745', 'EG', '1093203745'],
    'Saudi Arabia' => ['+966501234567', 'SA', '501234567'],
    'Morocco is not a "+2" country' => ['+212612345678', 'MA', '612345678'],
    'written with 00' => ['00971501234567', 'AE', '501234567'],
    'local number without a code' => ['01093203745', 'EG', '1093203745'],
    'empty' => [null, 'EG', ''],
]);

it('joins a country and national number for storing', function (?string $country, ?string $national, ?string $phone) {
    expect(PhoneNumber::join($country, $national))->toBe($phone);
})->with([
    'drops the leading zero' => ['EG', '01093203745', '+201093203745'],
    'other country' => ['SA', '0501234567', '+966501234567'],
    'spaces and dashes' => ['EG', '109-320 3745', '+201093203745'],
    'a pasted international number keeps its code' => ['EG', '+966501234567', '+966501234567'],
    'unknown country falls back to Egypt' => ['XX', '1093203745', '+201093203745'],
    'no digits' => ['EG', '', null],
]);

it('shows the flag and calling code', function () {
    expect(PhoneNumber::prefix('EG'))->toBe('🇪🇬 +20')
        ->and(PhoneNumber::display('+201093203745'))->toBe('🇪🇬 +20 1093203745')
        ->and(PhoneNumber::display(null))->toBeNull();
});
