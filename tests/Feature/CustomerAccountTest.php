<?php

use App\Actions\BookSlot;
use App\Actions\CancelBooking;
use App\Actions\SaveSchedule;
use App\Exceptions\BookingException;
use App\Livewire\Dashboard;
use App\Livewire\MyBookings;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use Livewire\Livewire;

function bookingAt(string $businessName, ?User $user = null): Booking
{
    return Booking::factory()
        ->for(Slot::factory()->for(Business::factory()->state(['name' => $businessName])))
        ->for($user ?? User::factory())
        ->create();
}

it('lists own bookings across businesses', function () {
    $user = User::factory()->create();
    bookingAt('Барбершоп', $user);
    bookingAt('Йога', $user);
    bookingAt('Чужая студия');

    $this->actingAs($user)->get('/my/bookings')->assertOk()
        ->assertSee('Барбершоп')->assertSee('Йога')->assertDontSee('Чужая студия');
});

it('cancels a booking and frees the seat for another customer', function () {
    $booking = bookingAt('Йога');

    Livewire::actingAs($booking->user)->test(MyBookings::class)->call('cancel', $booking->id)
        ->assertRedirect(route('my-bookings'));
    $this->get('/my/bookings')->assertSee('Запись отменена.')->assertSee('Отменена');

    app(BookSlot::class)->handle(User::factory()->create(), $booking->slot);

    expect($booking->fresh()->status->value)->toBe('cancelled')
        ->and($booking->slot->confirmedBookings()->count())->toBe(1);
});

it('lets the customer book the same slot again after cancelling', function () {
    $booking = bookingAt('Йога');
    app(CancelBooking::class)->handle($booking);
    app(BookSlot::class)->handle($booking->user, $booking->slot);

    expect($booking->user->bookings()->count())->toBe(2);
});

it('forbids cancelling another customer\'s booking', function (Closure $actor) {
    $booking = bookingAt('Йога');

    Livewire::actingAs($actor($booking))->test(MyBookings::class)->call('cancel', $booking->id)->assertForbidden();

    expect($booking->fresh()->status->value)->toBe('confirmed');
})->with([
    'another customer' => fn (Booking $booking) => User::factory()->create(),
    'the business owner' => fn (Booking $booking) => $booking->slot->business->owner,
]);

it('ignores a repeated cancellation', function () {
    $booking = bookingAt('Йога');
    app(CancelBooking::class)->handle($booking);
    $cancelledAt = $booking->fresh()->cancelled_at;

    $this->travel(1)->minutes();
    app(CancelBooking::class)->handle($booking);

    expect($booking->fresh()->cancelled_at)->toEqual($cancelledAt);
});

it('does not cancel a booking that has started', function () {
    $booking = bookingAt('Йога');
    $this->travelTo($booking->slot->starts_at);

    app(CancelBooking::class)->handle($booking);
})->throws(BookingException::class);

it('offers blocked times after an off-schedule booking is cancelled', function () {
    $this->travelTo('2027-01-11 06:00:00');
    $business = Business::factory()->create();
    $save = fn (int $start) => app(SaveSchedule::class)->handle($business, 'Europe/Moscow', 1, [
        ['weekday' => 2, 'start_minute' => $start, 'end_minute' => $start + 120],
    ]);
    $save(540);
    $slot = $business->slots()->where('starts_at', '2027-01-12 06:00:00')->sole();
    $booking = app(BookSlot::class)->handle(User::factory()->create(), $slot);
    $save(570);
    $blocked = fn () => $business->slots()->where('starts_at', '2027-01-12 06:30:00')->where('is_open', true)->exists();
    expect($blocked())->toBeFalse();

    app(CancelBooking::class)->handle($booking);

    expect($blocked())->toBeTrue()->and($slot->fresh()->is_open)->toBeFalse();
});

it('keeps the slot full until bookings drop below a lowered limit', function (int $limit) {
    $business = Business::factory()->create(['name' => 'Йога']);
    $save = fn (int $capacity) => app(SaveSchedule::class)->handle($business, 'Europe/Moscow', $capacity, array_map(
        fn (int $weekday) => ['weekday' => $weekday, 'start_minute' => 540, 'end_minute' => 600],
        range(1, 7),
    ));
    $save(5);
    $slot = $business->slots()->where('starts_at', '>', now()->addDay())->orderBy('starts_at')->first();
    $bookings = User::factory()->count(3)->create()->map(fn (User $user) => app(BookSlot::class)->handle($user, $slot));

    $save($limit);
    expect($slot->confirmedBookings()->count())->toBe(3);

    foreach ([3, 2, 1, 0] as $booked) {
        $isListed = Slot::available()->whereKey($slot->id)->exists();
        expect($isListed)->toBe($booked < $limit);

        if (! $isListed) {
            expect(fn () => app(BookSlot::class)->handle(User::factory()->create(), $slot))->toThrow(BookingException::class);
        }

        expect($slot->confirmedBookings()->count())->toBe($booked);
        $booked && app(CancelBooking::class)->handle($bookings[$booked - 1]);
    }

    // Empty again: exactly the current limit can book.
    User::factory()->count($limit)->create()->each(fn (User $user) => app(BookSlot::class)->handle($user, $slot));
    expect(fn () => app(BookSlot::class)->handle(User::factory()->create(), $slot))->toThrow(BookingException::class)
        ->and(Slot::available()->whereKey($slot->id)->exists())->toBeFalse();
})->with(['individual' => 1, 'below booked' => 2, 'equal to booked' => 3, 'above booked' => 4]);

it('shows the whole history page by page', function () {
    $user = User::factory()->create();
    foreach (range(1, 21) as $number) {
        Booking::factory()->cancelled()->for($user)
            ->for(Slot::factory()->for(Business::factory()->state(['name' => "Студия №{$number}."]))
                ->state(['starts_at' => now()->addDays($number)]))
            ->create();
    }

    Livewire::actingAs($user)->test(MyBookings::class)
        ->assertSee('Студия №21.')->assertDontSee('Студия №1.')->assertDontSee('Новее')
        ->call('nextPage', 'history')
        ->assertSee('Студия №1.')->assertDontSee('Студия №21.')->assertDontSee('Раньше')
        ->call('previousPage', 'history')->assertSee('Студия №21.');
});

it('shows an owner only their own business bookings', function () {
    $own = bookingAt('Йога', User::factory()->create(['last_name' => 'Своиклиентов']));
    bookingAt('Другая', User::factory()->create(['last_name' => 'Чужоклиентов']));

    Livewire::actingAs($own->slot->business->owner)->test(Dashboard::class)
        ->assertSee('Своиклиентов')->assertSee($own->user->phone)->assertDontSee('Чужоклиентов');
});
