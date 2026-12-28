<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Slot;
use Illuminate\Support\Facades\DB;

/** Authorization is the caller's responsibility (BookingPolicy::cancel). */
class CancelBooking
{
    public function __construct(private SyncSlots $syncSlots) {}

    public function handle(Booking $booking): void
    {
        $slot = DB::transaction(function () use ($booking) {
            // Same lock order as BookSlot: the slot first, then the booking.
            $slot = Slot::with('business')->lockForUpdate()->findOrFail($booking->slot_id);
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);

            if ($booking->status === BookingStatus::Cancelled) {
                return $slot;
            }

            if (! $slot->starts_at->isFuture()) {
                throw new BookingException('Нельзя отменить запись, которая уже началась.');
            }

            $booking->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()]);

            // After the limit was lowered, capacity can still equal the old number of bookings.
            // Shrink it with each cancellation, so a seat above the current limit is not sold again.
            if ($slot->capacity > $slot->business->capacity) {
                $slot->update(['capacity' => max($slot->business->capacity, $slot->confirmedBookings()->count())]);
            }

            return $slot;
        });

        // An off-schedule slot may have been blocking new times that overlap it.
        // Runs separately, because synchronization locks the business before its slots.
        if (! $slot->is_open) {
            $this->syncSlots->handle($slot->business);
        }
    }
}
