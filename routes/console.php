<?php

use App\Actions\SyncSlots;
use App\Models\Business;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('slots:sync', function (SyncSlots $syncSlots) {
    Business::has('workingHours')->eachById(fn (Business $business) => $syncSlots->handle($business));
})->purpose('Extend and refresh bookable slots for every business');

Schedule::command('slots:sync')->daily();
