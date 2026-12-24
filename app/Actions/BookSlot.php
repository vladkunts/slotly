<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The only way to create a booking. Never insert bookings elsewhere. */
class BookSlot
{
    public function handle(User $user, Slot $slot): Booking
    {
        return DB::transaction(function () use ($user, $slot) {
            $slot = Slot::lockForUpdate()->findOrFail($slot->id);

            // is_open and capacity change only under this lock, so they reflect the current schedule.
            if (! $slot->is_open || ! $slot->starts_at->isFuture()) {
                throw new BookingException('Это время больше недоступно. Выберите другое.');
            }

            // Must be a separate query: it has to see bookings committed while waiting for the lock.
            $bookedBy = $slot->confirmedBookings()->pluck('user_id');

            if ($bookedBy->contains($user->id)) {
                throw new BookingException('Вы уже записаны на это время.');
            }

            if ($bookedBy->count() >= $slot->capacity) {
                throw new BookingException('Свободных мест на это время не осталось. Выберите другое.');
            }

            return $slot->bookings()->create(['user_id' => $user->id, 'status' => BookingStatus::Confirmed]);
        });
    }
}
