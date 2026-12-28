<?php

use App\Actions\BookSlot;
use App\Exceptions\BookingException;
use App\Livewire\PublicCalendar;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    config(['slotly.otp.demo_enabled' => true]);
    $this->travelTo('2027-01-11 06:00:00');
    $this->business = Business::factory()->create(['name' => 'Студия', 'capacity' => 2]);
    $this->slot = Slot::factory()->for($this->business)->create(['starts_at' => '2027-01-12 06:30:00', 'capacity' => 2]);
});

function guestForm(Slot $slot)
{
    return Livewire::test(PublicCalendar::class, ['slug' => $slot->business->slug])
        ->call('selectSlot', $slot->id)
        ->fill(['firstName' => 'Иван', 'lastName' => 'Иванов', 'phone' => '89991234567'])
        ->call('submit')->assertSet('codeSent', true);
}

it('shows only available times in the business timezone', function () {
    Slot::factory()->for($this->business)->create(['starts_at' => '2027-01-12 08:00:00', 'is_open' => false]);
    Slot::factory()->for($this->business)->create(['starts_at' => '2027-01-11 05:00:00']);
    $full = Slot::factory()->for($this->business)->create(['starts_at' => '2027-01-12 09:00:00', 'capacity' => 1]);
    Booking::factory()->for($full)->create();

    $this->get($this->business->calendarUrl())->assertOk()
        ->assertSee('Студия')->assertSee('09:30')->assertSee('мест: 2')
        ->assertDontSee('11:00')->assertDontSee('08:00')->assertDontSee('12:00');
});

it('returns 404 for an unknown calendar', function () {
    $this->get('/b/unknown')->assertNotFound();
});

it('books as a guest after phone verification', function () {
    guestForm($this->slot)->set('code', '0000')->call('confirm')->assertRedirect(route('my-bookings'));

    $user = User::firstWhere('phone', '+79991234567');
    expect($user->fullName())->toBe('Иван Иванов')
        ->and($this->slot->confirmedBookings()->pluck('user_id')->all())->toBe([$user->id]);
    $this->assertAuthenticatedAs($user);
});

it('does not book with a wrong code', function () {
    guestForm($this->slot)->set('code', '1234')->call('confirm')->assertHasErrors('code');
    expect(Booking::count())->toBe(0);
});

it('books a signed-in customer without another code', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(PublicCalendar::class, ['slug' => $this->business->slug])
        ->call('selectSlot', $this->slot->id)->call('submit')->assertRedirect(route('my-bookings'));

    expect($user->bookings()->count())->toBe(1);
});

it('lets a business owner book with another business', function () {
    $owner = Business::factory()->create()->owner;

    app(BookSlot::class)->handle($owner, $this->slot);

    expect($owner->bookings()->count())->toBe(1);
});

it('rejects the booking when the slot fills during verification', function () {
    $form = guestForm($this->slot);
    Booking::factory()->count(2)->for($this->slot)->create();

    $form->set('code', '0000')->call('confirm')->assertRedirectContains('/b/'.$this->business->slug);

    expect($this->slot->confirmedBookings()->count())->toBe(2)
        ->and(session('error'))->toContain('Свободных мест');
});

it('enforces booking rules in the action', function (Closure $arrange) {
    $user = User::factory()->create();
    $arrange($this->slot, $user);
    $before = Booking::count();

    expect(fn () => app(BookSlot::class)->handle($user, $this->slot))->toThrow(BookingException::class)
        ->and(Booking::count())->toBe($before);
})->with([
    'closed' => fn (Slot $slot) => $slot->update(['is_open' => false]),
    'past' => fn (Slot $slot) => $slot->update(['starts_at' => now()->subMinute()]),
    'full' => fn (Slot $slot) => Booking::factory()->count(2)->for($slot)->create(),
    'duplicate' => fn (Slot $slot, User $user) => Booking::factory()->for($slot)->for($user)->create(),
]);

it('does not select a slot of another business', function () {
    $foreign = Slot::factory()->create();

    Livewire::test(PublicCalendar::class, ['slug' => $this->business->slug])
        ->call('selectSlot', $foreign->id)->assertHasErrors('slotId')->assertSet('slotId', null);
});

it('does not accept changed IDs from the browser', function (string $property) {
    Livewire::test(PublicCalendar::class, ['slug' => $this->business->slug])->set($property, Slot::factory()->create()->id);
})->with(['businessId', 'slotId'])->throws(CannotUpdateLockedPropertyException::class);
