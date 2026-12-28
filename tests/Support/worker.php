<?php

/*
 * Runs one domain action in its own process, for the concurrency tests.
 * Usage: php worker.php book <userId> <slotId> | cancel <bookingId> | sync <businessId>
 *        | save <businessId> <timezone> <capacity> <startMinute> | deliver <deliveryId> | register <phone>
 */

use App\Actions\BookSlot;
use App\Actions\CancelBooking;
use App\Actions\RegisterBusiness;
use App\Actions\SaveSchedule;
use App\Actions\SyncSlots;
use App\Exceptions\BookingException;
use App\Jobs\DeliverWebhook;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $id] = $argv;

/** Two one-hour slots a day, every day of the week. */
function weekOf(int $startMinute): array
{
    return array_map(
        fn (int $weekday) => ['weekday' => $weekday, 'start_minute' => $startMinute, 'end_minute' => $startMinute + 120],
        range(1, 7),
    );
}

try {
    match ($action) {
        'book' => app(BookSlot::class)->handle(User::findOrFail($id), Slot::findOrFail($argv[3])),
        'cancel' => app(CancelBooking::class)->handle(Booking::findOrFail($id)),
        'sync' => app(SyncSlots::class)->handle(Business::findOrFail($id)),
        'save' => app(SaveSchedule::class)->handle(Business::findOrFail($id), $argv[3], (int) $argv[4], weekOf((int) $argv[5])),
        'deliver' => (function () use ($id) {
            Http::fake(['*' => Http::response()]);
            (new DeliverWebhook($id))->handle();
        })(),
        'register' => app(RegisterBusiness::class)->handle($id, 'Анна', 'Петрова', 'Студия'),
    };
    echo $action === 'deliver' ? 'sent:'.count(Http::recorded()) : 'ok';
} catch (BookingException) {
    echo 'rejected';
} catch (Throwable $exception) {
    // Laravel's own handler would exit with code 0, and the test would miss the crash.
    fwrite(STDERR, (string) $exception);
    exit(1);
}
