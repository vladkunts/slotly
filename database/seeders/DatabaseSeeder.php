<?php

namespace Database\Seeders;

use App\Actions\BookSlot;
use App\Actions\CancelBooking;
use App\Actions\SaveSchedule;
use App\Enums\BookingStatus;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Demo data. Does nothing when the database already has users, so restarts are safe. */
class DatabaseSeeder extends Seeder
{
    public function run(BookSlot $bookSlot, CancelBooking $cancelBooking): void
    {
        if (User::exists()) {
            return;
        }

        $anna = $this->user('Анна', 'Смирнова', '+79990000001');
        $ivan = $this->user('Иван', 'Петров', '+79990000002');
        $maria = $this->user('Мария', 'Соколова', '+79990000003');
        $oleg = $this->user('Олег', 'Кузнецов', '+79990000004');
        $elena = $this->user('Елена', 'Морозова', '+79990000005');

        // Group: weekdays 09:30–18:30. Individual: Monday to Saturday 10:00–19:00.
        $yoga = $this->business($anna, 'Студия йоги «Лотос»', 'demo-yoga', 'Europe/Moscow', 6, range(1, 5), 570, 1110);
        $barber = $this->business($ivan, 'Барбершоп «Бритва»', 'demo-barber', 'Asia/Yekaterinburg', 1, range(1, 6), 600, 1140);

        // Skip today and the next slots, so the demo data stays upcoming for a while.
        $yogaSlots = $yoga->slots()->where('starts_at', '>', now()->addDay())->orderBy('starts_at')->limit(4)->get();
        $barberSlots = $barber->slots()->where('starts_at', '>', now()->addDay())->orderBy('starts_at')->limit(4)->get();

        foreach ([$maria, $oleg, $elena, $ivan] as $customer) {
            $bookSlot->handle($customer, $yogaSlots[0]);
        }
        $bookSlot->handle($oleg, $yogaSlots[2]);
        $bookSlot->handle($maria, $barberSlots[1]);
        $bookSlot->handle($anna, $barberSlots[2]); // An owner as a customer of another business.
        $cancelBooking->handle($bookSlot->handle($maria, $yogaSlots[3]));

        // History cannot be booked through BookSlot, which rejects past times.
        $past = $yogaSlots[0]->replicate()->fill(['starts_at' => $yogaSlots[0]->starts_at->subWeeks(2)]);
        $past->save();
        $past->bookings()->create(['user_id' => $maria->id, 'status' => BookingStatus::Confirmed]);
    }

    private function user(string $firstName, string $lastName, string $phone): User
    {
        return User::create(['first_name' => $firstName, 'last_name' => $lastName, 'phone' => $phone]);
    }

    private function business(User $owner, string $name, string $slug, string $timezone, int $capacity, array $weekdays, int $start, int $end): Business
    {
        $business = new Business(['name' => $name]);
        $business->slug = $slug;
        $business->owner()->associate($owner)->save();

        app(SaveSchedule::class)->handle($business, $timezone, $capacity, array_map(
            fn (int $weekday) => ['weekday' => $weekday, 'start_minute' => $start, 'end_minute' => $end],
            $weekdays,
        ));

        return $business;
    }
}
