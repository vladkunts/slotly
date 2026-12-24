<?php

use App\Models\Booking;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds a usable demo once', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(5)->and(Booking::count())->toBe(9);
    $this->get('/b/demo-yoga')->assertOk()->assertSee('Лотос')->assertSee('мест:');
    $this->get('/b/demo-barber')->assertOk()->assertSee('Бритва');
    $this->actingAs(User::firstWhere('phone', '+79990000003'))->get('/my/bookings')
        ->assertSee('Лотос')->assertSee('Бритва')->assertSee('Отменена')->assertSee('Прошла');
    $this->actingAs(User::firstWhere('phone', '+79990000001'))->get('/dashboard')->assertSee('Соколова');
});
