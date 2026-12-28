<?php

use App\Actions\SyncSlots;
use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Business;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('slots:sync', function (SyncSlots $syncSlots) {
    Business::has('workingHours')->eachById(fn (Business $business) => $syncSlots->handle($business));
})->purpose('Extend and refresh bookable slots for every business');

Artisan::command('webhooks:dispatch-due', function () {
    WebhookDelivery::where('status', DeliveryStatus::Pending)
        ->where('next_attempt_at', '<=', now())
        ->oldest('next_attempt_at')
        ->limit(500)
        ->pluck('id')
        ->each(fn (string $id) => DeliverWebhook::dispatch($id));
})->purpose('Queue webhook retries and recover deliveries whose job was lost');

// Idempotent. Hourly rather than daily, so a run missed while the host sleeps is soon made up.
Schedule::command('slots:sync')->hourly();
Schedule::command('webhooks:dispatch-due')->everyMinute();
