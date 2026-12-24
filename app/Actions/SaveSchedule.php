<?php

namespace App\Actions;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

class SaveSchedule
{
    public function __construct(private SyncSlots $syncSlots) {}

    /** @param array<int, array{weekday: int, start_minute: int, end_minute: int}> $hours */
    public function handle(Business $business, string $timezone, int $capacity, array $hours): void
    {
        DB::transaction(function () use ($business, $timezone, $capacity, $hours) {
            Business::lockForUpdate()->findOrFail($business->id);

            $business->update(['timezone' => $timezone, 'capacity' => $capacity]);
            $business->workingHours()->delete();
            $business->workingHours()->createMany($hours);

            $this->syncSlots->handle($business);
        });
    }
}
