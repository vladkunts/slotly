<?php

use App\Livewire\Login;
use App\Livewire\Register;
use App\Models\Business;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => config(['slotly.otp.demo_enabled' => true]));

function registerForm(array $data = [])
{
    return Livewire::test(Register::class)->fill([
        'firstName' => 'Анна', 'lastName' => 'Петрова', 'phone' => '8 (999) 123-45-67', ...$data,
    ]);
}

it('registers an administrator without a business name', function () {
    registerForm()->call('submit')->assertSet('codeSent', true)
        ->set('code', '0000')->call('confirm')->assertRedirect(route('schedule'));

    $user = User::sole();
    expect($user->phone)->toBe('+79991234567')
        ->and($user->business->displayName())->toBe('Анна Петрова');
    $this->assertAuthenticatedAs($user);
});

it('creates nothing before the code is verified', function () {
    registerForm()->call('submit')->set('code', '1111')->call('confirm')->assertHasErrors('code');

    expect(User::count())->toBe(0);
    $this->assertGuest();
});

it('validates registration fields', function () {
    registerForm(['firstName' => '', 'phone' => 'abc'])->call('submit')->assertHasErrors(['firstName', 'phone'])->assertSet('codeSent', false);
    registerForm(['phone' => 'abc'])->call('submit')->assertHasErrors('phone');
});

it('lets a customer become an owner without a duplicate account', function () {
    $customer = User::factory()->create(['phone' => '+79991234567']);

    registerForm(['businessName' => 'Студия'])->call('submit')->set('code', '0000')->call('confirm');

    expect(User::count())->toBe(1)->and($customer->fresh()->business->name)->toBe('Студия');
});

it('keeps the existing business when an owner registers again', function () {
    $owner = User::factory()->create(['phone' => '+79991234567']);
    $business = Business::factory()->for($owner, 'owner')->create(['name' => 'Старое']);

    registerForm(['businessName' => 'Новое'])->call('submit')->set('code', '0000')->call('confirm');

    expect(Business::sole()->id)->toBe($business->id)->and(Business::sole()->name)->toBe('Старое');
});

it('signs in with any spelling of the phone and regenerates the session', function (string $phone) {
    $user = User::factory()->create(['phone' => '+79991234567']);
    $form = Livewire::test(Login::class)->set('phone', $phone)->call('submit');
    $sessionId = session()->getId();

    $form->set('code', '0000')->call('confirm')->assertRedirect(route('my-bookings'));

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($sessionId);
})->with(['8 (999) 123-45-67', '+8 (999) 123-45-67', '+79991234567']);

it('signs in the phone from the challenge, not a phone changed afterwards', function () {
    $requested = User::factory()->create(['phone' => '+79991234567']);
    User::factory()->create(['phone' => '+79990000000']);

    Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit')
        ->set('phone', '+79990000000')->set('code', '0000')->call('confirm');

    $this->assertAuthenticatedAs($requested);
});

it('does not sign in an unknown phone', function () {
    Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit')
        ->set('code', '0000')->call('confirm')->assertHasErrors('phone');

    $this->assertGuest();
});

it('expires the code', function () {
    User::factory()->create(['phone' => '+79991234567']);
    $form = Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit');

    $this->travel(6)->minutes();

    $form->set('code', '0000')->call('confirm')->assertHasErrors('code');
    $this->assertGuest();
});

it('limits code attempts even when the last one is correct', function () {
    User::factory()->create(['phone' => '+79991234567']);
    $form = Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit');

    foreach (range(1, 5) as $_) {
        $form->set('code', '1111')->call('confirm');
    }

    $form->set('code', '0000')->call('confirm')->assertHasErrors('code');
    $this->assertGuest();
});

it('limits code requests', function () {
    foreach (range(1, 5) as $_) {
        Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit')->assertHasNoErrors();
    }

    Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit')->assertHasErrors('phone');
});

it('rejects the demo code when demo mode is off or in production', function (Closure $restrict) {
    User::factory()->create(['phone' => '+79991234567']);
    $form = Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit');

    $restrict();

    $form->set('code', '0000')->call('confirm')->assertHasErrors('code');
    Livewire::test(Login::class)->set('phone', '+79991234567')->call('submit')->assertHasErrors('phone');
    $this->assertGuest();
})->with([
    'flag off' => fn () => config(['slotly.otp.demo_enabled' => false]),
    'production' => fn () => app()->detectEnvironment(fn () => 'production'),
]);

it('sends signed-in users from the login page to their own page', function () {
    $customer = User::factory()->create();
    $owner = Business::factory()->create()->owner;

    $this->actingAs($customer)->get('/login')->assertRedirect(route('my-bookings'));
    $this->get('/')->assertSee(route('my-bookings'))->assertDontSee('Зарегистрировать бизнес');
    $this->actingAs($owner)->get('/login')->assertRedirect(route('dashboard'));
});

it('signs out', function () {
    $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

it('redirects guests to login', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/dashboard', '/schedule', '/my/bookings']);
