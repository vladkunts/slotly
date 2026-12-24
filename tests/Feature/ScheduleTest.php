<?php

use App\Actions\SaveSchedule;
use App\Actions\SyncSlots;
use App\Livewire\Schedule;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use Livewire\Livewire;

// Monday, 09:00 in Moscow.
beforeEach(fn () => $this->travelTo('2027-01-11 06:00:00'));

function saveMonday(Business $business, string $start, string $end, int $capacity = 1): void
{
    $minutes = fn (string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3);

    app(SaveSchedule::class)->handle($business, $business->timezone, $capacity, [
        ['weekday' => 1, 'start_minute' => $minutes($start), 'end_minute' => $minutes($end)],
    ]);
}

function localTimes(Business $business, string $date = '2027-01-18', bool $open = true): array
{
    return $business->slots()->with('business')->where('is_open', $open)->orderBy('starts_at')->get()
        ->map->localStart()->filter(fn ($start) => $start->toDateString() === $date)
        ->map->format('H:i')->values()->all();
}

function bookSlotAt(Business $business, string $utc, int $count = 1): Slot
{
    $slot = $business->slots()->where('starts_at', $utc)->sole();
    Booking::factory()->count($count)->for($slot)->create();

    return $slot;
}

it('creates hourly slots from an arbitrary start time in the business timezone', function () {
    $business = Business::factory()->create();
    saveMonday($business, '09:30', '12:45');

    expect(localTimes($business))->toBe(['09:30', '10:30', '11:30'])
        ->and($business->slots()->where('starts_at', '2027-01-18 06:30:00')->exists())->toBeTrue();
});

it('creates only future slots within the horizon', function () {
    $business = Business::factory()->create();
    saveMonday($business, '08:00', '11:00');

    expect(localTimes($business, '2027-01-11'))->toBe(['10:00'])
        ->and($business->slots()->count())->toBe(1 + 3 * 3);
});

it('is idempotent', function () {
    $business = Business::factory()->create();
    saveMonday($business, '09:00', '12:00');
    $ids = $business->slots()->orderBy('id')->pluck('id');

    saveMonday($business, '09:00', '12:00');
    app(SyncSlots::class)->handle($business);

    expect($business->slots()->orderBy('id')->pluck('id'))->toEqual($ids);
});

it('closes removed times and keeps their bookings', function () {
    $business = Business::factory()->create();
    saveMonday($business, '09:00', '12:00');
    $slot = bookSlotAt($business, '2027-01-18 06:00:00');

    saveMonday($business, '10:00', '12:00');

    expect(localTimes($business))->toBe(['10:00', '11:00'])
        ->and($slot->fresh()->is_open)->toBeFalse()
        ->and($slot->confirmedBookings()->count())->toBe(1);
});

it('does not offer new times that overlap a booked slot', function () {
    $business = Business::factory()->create();
    saveMonday($business, '09:00', '12:00');
    bookSlotAt($business, '2027-01-18 07:00:00'); // 10:00 local

    saveMonday($business, '09:30', '13:30');

    expect(localTimes($business))->toBe(['11:30', '12:30'])
        ->and(localTimes($business, '2027-01-25'))->toBe(['09:30', '10:30', '11:30', '12:30']);
});

it('does not offer a new time that overlaps a booked slot in progress', function () {
    $business = Business::factory()->create();
    $slot = Slot::factory()->for($business)->create(['starts_at' => '2027-01-11 05:45:00']);
    Booking::factory()->for($slot)->create();

    saveMonday($business, '09:30', '11:30');

    expect(localTimes($business, '2027-01-11'))->toContain('10:30')->not->toContain('09:30');
});

it('keeps booked seats when capacity is reduced', function () {
    $business = Business::factory()->create();
    saveMonday($business, '09:00', '11:00', capacity: 5);
    $full = bookSlotAt($business, '2027-01-18 06:00:00', 3);

    saveMonday($business, '09:00', '11:00', capacity: 2);

    expect($full->fresh()->capacity)->toBe(3)
        ->and($business->slots()->where('starts_at', '2027-01-18 07:00:00')->sole()->capacity)->toBe(2);
});

it('saves the schedule form and shows the calendar link', function () {
    $business = Business::factory()->create();

    Livewire::actingAs($business->owner)->test(Schedule::class)
        ->assertDontSee($business->calendarUrl())
        ->set('format', 'group')->set('capacity', 8)->set('timezone', 'Asia/Omsk')
        ->set('days.1.start', '09:30')->set('days.1.end', '00:00')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('schedule'));

    $this->get('/schedule')->assertSee($business->calendarUrl());

    $business->refresh();
    expect($business->capacity)->toBe(8)
        ->and($business->timezone)->toBe('Asia/Omsk')
        ->and($business->workingHours()->count())->toBe(5)
        ->and($business->workingHours()->firstWhere('weekday', 1)->only('start_minute', 'end_minute'))
        ->toBe(['start_minute' => 570, 'end_minute' => 1440]);
});

it('rejects invalid schedule input', function (array $input, string $error) {
    $business = Business::factory()->create();

    Livewire::actingAs($business->owner)->test(Schedule::class)->fill($input)->call('save')->assertHasErrors($error);

    expect($business->slots()->count())->toBe(0);
})->with([
    'too short' => [['days.1.start' => '10:00', 'days.1.end' => '10:30'], 'days.1'],
    'reversed' => [['days.1.start' => '18:00', 'days.1.end' => '09:00'], 'days.1'],
    'bad time' => [['days.1.start' => '25:00'], 'days.1'],
    'group of one' => [['format' => 'group', 'capacity' => 1], 'capacity'],
    'too large' => [['format' => 'group', 'capacity' => 101], 'capacity'],
    'timezone' => [['timezone' => 'Mars/Base'], 'timezone'],
    'no days' => [['days' => []], 'days'],
]);

it('sends users without a business to registration', function () {
    $this->actingAs(User::factory()->create())->get('/schedule')->assertRedirect('/register');
});
