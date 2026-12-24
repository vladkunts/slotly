<?php

/*
 * Runs one domain action in its own process, for the concurrency tests.
 * Usage: php worker.php book <userId> <slotId> | cancel <bookingId> | sync <businessId>
 */

use App\Actions\BookSlot;
use App\Actions\CancelBooking;
use App\Actions\SyncSlots;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $id] = $argv;

try {
    match ($action) {
        'book' => app(BookSlot::class)->handle(User::findOrFail($id), Slot::findOrFail($argv[3])),
        'cancel' => app(CancelBooking::class)->handle(Booking::findOrFail($id)),
        'sync' => app(SyncSlots::class)->handle(Business::findOrFail($id)),
    };
    echo 'ok';
} catch (BookingException) {
    echo 'rejected';
}
