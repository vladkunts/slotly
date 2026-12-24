<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\DeliveryStatus;
use App\Exceptions\BookingException;
use App\Jobs\DeliverWebhook;
use App\Models\Booking;
use App\Models\Slot;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only way to create a booking. Never insert bookings elsewhere. */
class BookSlot
{
    public function handle(User $user, Slot $slot): Booking
    {
        [$booking, $delivery] = DB::transaction(function () use ($user, $slot) {
            $slot = Slot::with('business.owner')->lockForUpdate()->findOrFail($slot->id);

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

            $booking = $slot->bookings()->create(['user_id' => $user->id, 'status' => BookingStatus::Confirmed]);

            return [$booking, $this->recordWebhook($booking, $user, $slot)];
        });

        // A failure here must not fail the booking; webhooks:dispatch-due picks the row up later.
        if ($delivery) {
            rescue(function () use ($delivery) {
                // Not an arrow function: returning the pending dispatch would run it outside rescue().
                DeliverWebhook::dispatch($delivery->id)->afterCommit();
            });
        }

        return $booking;
    }

    /** Saved in the booking transaction, so an event exists if and only if the booking does. */
    private function recordWebhook(Booking $booking, User $user, Slot $slot): ?WebhookDelivery
    {
        if (! config('slotly.webhook.url')) {
            return null;
        }

        $id = (string) Str::uuid7();

        return WebhookDelivery::create([
            'id' => $id,
            'booking_id' => $booking->id,
            'event' => 'booking.created',
            'status' => DeliveryStatus::Pending,
            // Gives the job dispatched right after commit time to run first.
            'next_attempt_at' => now()->addMinute(),
            'payload' => [
                'event_id' => $id,
                'event' => 'booking.created',
                'created_at' => $booking->created_at->toIso8601ZuluString(),
                'booking' => [
                    'id' => $booking->id,
                    'starts_at' => $slot->starts_at->toIso8601ZuluString(),
                    'duration_minutes' => Slot::DURATION_MINUTES,
                    'timezone' => $slot->business->timezone,
                ],
                'business' => ['id' => $slot->business_id, 'name' => $slot->business->displayName()],
                'customer' => [
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'phone' => $user->phone,
                ],
            ],
        ]);
    }
}
