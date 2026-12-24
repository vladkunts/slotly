<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bring future slots in line with the weekly schedule. Idempotent and safe to run concurrently.
 *
 * Bookings are never cancelled or moved. See "Schedule and slots" in docs/architecture.md.
 */
class SyncSlots
{
    public function handle(Business $business): void
    {
        DB::transaction(function () use ($business) {
            // Serializes concurrent runs for the same business.
            $business = Business::with('workingHours')->lockForUpdate()->findOrFail($business->id);

            // Includes slots in progress, because their bookings can overlap new times.
            $existing = $business->slots()
                ->where('starts_at', '>', now()->subMinutes(Slot::DURATION_MINUTES))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Slot $slot) => $slot->starts_at->getTimestamp());

            // Counted after the locks are held, so no booking can be missed.
            $booked = Booking::whereIn('slot_id', $existing->pluck('id'))
                ->where('status', BookingStatus::Confirmed)
                ->groupBy('slot_id')
                ->selectRaw('slot_id, count(*) as total')
                ->pluck('total', 'slot_id');

            $scheduled = $this->scheduledStarts($business);
            $offSchedule = $existing->filter(
                fn (Slot $slot, int $start) => $booked->has($slot->id) && ! $scheduled->has($start),
            );
            $offered = $scheduled->reject(fn (CarbonImmutable $_, int $start) => $offSchedule->keys()->contains(
                fn (int $other) => abs($start - $other) < Slot::DURATION_MINUTES * 60,
            ));

            foreach ($existing->filter(fn (Slot $slot) => $slot->starts_at->isFuture()) as $start => $slot) {
                $offered->has($start)
                    ? $slot->update([
                        'is_open' => true,
                        'capacity' => max($business->capacity, $booked->get($slot->id, 0)),
                    ])
                    : $slot->update(['is_open' => false]);
            }

            Slot::insertOrIgnore($offered->diffKeys($existing)->map(fn (CarbonImmutable $start) => [
                'business_id' => $business->id,
                'starts_at' => $start->utc(),
                'capacity' => $business->capacity,
                'is_open' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all());
        });
    }

    /** @return Collection<int, CarbonImmutable> Future start times keyed by Unix timestamp. */
    private function scheduledStarts(Business $business): Collection
    {
        $hours = $business->workingHours->keyBy('weekday');
        $today = CarbonImmutable::now($business->timezone)->startOfDay();
        $starts = collect();

        for ($day = 0; $day < config('slotly.horizon_days'); $day++) {
            $date = $today->addDays($day);

            if (! $interval = $hours->get($date->dayOfWeekIso)) {
                continue;
            }

            for (
                $minute = $interval->start_minute;
                $minute + Slot::DURATION_MINUTES <= $interval->end_minute;
                $minute += Slot::DURATION_MINUTES
            ) {
                $start = $date->setTime(intdiv($minute, 60), $minute % 60);

                if ($start->isFuture()) {
                    $starts->put($start->getTimestamp(), $start);
                }
            }
        }

        return $starts;
    }
}
