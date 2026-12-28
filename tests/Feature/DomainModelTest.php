<?php

use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

it('normalizes phone numbers', function (string $input, ?string $expected) {
    expect(Phone::normalize($input))->toBe($expected);
})->with([
    ['8 (999) 123-45-67', '+79991234567'],
    ['+7 999 123 45 67', '+79991234567'],
    ['79991234567', '+79991234567'],
    ['9991234567', '+79991234567'],
    ['+8 (999) 123-45-67', '+79991234567'],
    ['8 (495) 123-45-67', '+74951234567'],
    ['+375 29 123-45-67', '+375291234567'],
    'Vietnam' => ['+84 95 123 45 67', '+84951234567'],
    'Hong Kong' => ['+852 9123 4567', '+85291234567'],
    'Japan' => ['+81 3 1234 5678', '+81312345678'],
    ['12345', null],
    ['+7999', null],
    ['+7999123456789', null],
    ['375291234567', null],
    ['phone', null],
    ['', null],
]);

it('formats Russian phone numbers for display', function () {
    expect(Phone::format('+79991234567'))->toBe('+7 999 123-45-67')
        ->and(Phone::format('89991234567'))->toBe('+7 999 123-45-67')
        ->and(Phone::format('+375291234567'))->toBe('+375291234567');
});

it('rejects duplicate phones', function () {
    User::factory()->create(['phone' => '+79991234567']);
    User::factory()->create(['phone' => '+79991234567']);
})->throws(UniqueConstraintViolationException::class);

it('allows one business per owner', function () {
    $business = Business::factory()->create();
    Business::factory()->create(['owner_id' => $business->owner_id]);
})->throws(UniqueConstraintViolationException::class);

it('rejects duplicate slots', function () {
    $slot = Slot::factory()->create();
    Slot::factory()->create(['business_id' => $slot->business_id, 'starts_at' => $slot->starts_at]);
})->throws(UniqueConstraintViolationException::class);

it('rejects a second active booking for the same user and slot', function () {
    $booking = Booking::factory()->create();
    Booking::factory()->create(['slot_id' => $booking->slot_id, 'user_id' => $booking->user_id]);
})->throws(UniqueConstraintViolationException::class);

it('allows booking again after a cancellation', function () {
    $booking = Booking::factory()->cancelled()->create();
    Booking::factory()->create(['slot_id' => $booking->slot_id, 'user_id' => $booking->user_id]);

    expect(Booking::count())->toBe(2);
});

it('rejects working hours shorter than one slot', function () {
    Business::factory()->create()->workingHours()->create(['weekday' => 1, 'start_minute' => 600, 'end_minute' => 630]);
})->throws(QueryException::class);
