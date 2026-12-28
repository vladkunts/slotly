<?php

use App\Actions\BookSlot;
use App\Actions\SaveSchedule;
use App\Enums\DeliveryStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Run every command in its own PHP process while this process holds locks, and return the outputs in order.
 *
 * Processes start one by one, and the next step waits until PostgreSQL reports them blocked by a lock.
 * They are therefore guaranteed to compete, and they queue for the lock in the given order.
 */
function whileHolding(Closure $hold, array $commands): array
{
    config(['database.connections.observer' => config('database.connections.pgsql')]);
    $processes = [];

    DB::beginTransaction();

    try {
        $hold();

        foreach ($commands as $command) {
            $processes[] = $process = new Process(
                [PHP_BINARY, base_path('tests/Support/worker.php'), ...array_map(strval(...), $command)],
                env: [
                    'APP_ENV' => 'testing',
                    'DB_DATABASE' => DB::connection()->getDatabaseName(),
                    'QUEUE_CONNECTION' => 'database',
                    'WEBHOOK_URL' => 'http://receiver.test/hook',
                ],
                timeout: 30,
            );
            $process->start();
            awaitBlocked(count($processes));
        }
    } finally {
        DB::commit();
        DB::disconnect('observer');
    }

    return array_map(function (Process $process) {
        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());

        return $process->getOutput();
    }, $processes);
}

function awaitBlocked(int $count): void
{
    $deadline = microtime(true) + 10;

    while (DB::connection('observer')->scalar(
        "select count(*) from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock'",
    ) < $count) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException("Expected {$count} processes to wait for a lock.");
        }

        usleep(10_000);
    }
}

function race(string $table, int|string $id, array $commands): array
{
    return whileHolding(fn () => DB::table($table)->where('id', $id)->lockForUpdate()->sole(), $commands);
}

/** Two one-hour slots every day. */
function saveWeek(Business $business, int $startMinute, int $capacity = 1): void
{
    app(SaveSchedule::class)->handle($business, 'Europe/Moscow', $capacity, array_map(
        fn (int $weekday) => ['weekday' => $weekday, 'start_minute' => $startMinute, 'end_minute' => $startMinute + 120],
        range(1, 7),
    ));
}

/** A slot at least a day away, so the time of the test run does not matter. */
function firstSlot(Business $business): Slot
{
    return $business->slots()->where('starts_at', '>', now()->addDay())->orderBy('starts_at')->first();
}

it('never exceeds capacity when parallel processes book the same slot', function (int $capacity) {
    $slot = Slot::factory()->create(['capacity' => $capacity]);
    $users = User::factory()->count(8)->create();

    $results = race('slots', $slot->id, $users->map(fn ($user) => ['book', $user->id, $slot->id])->all());

    expect(array_count_values($results))->toEqual(['ok' => $capacity, 'rejected' => 8 - $capacity])
        ->and($slot->confirmedBookings()->count())->toBe($capacity)
        ->and(WebhookDelivery::count())->toBe($capacity)
        ->and(DB::table('jobs')->count())->toBe($capacity);
})->with(['individual' => 1, 'group' => 3]);

it('creates one booking when the same user submits in parallel', function () {
    $slot = Slot::factory()->create(['capacity' => 10]);
    $user = User::factory()->create();

    $results = race('slots', $slot->id, array_fill(0, 5, ['book', $user->id, $slot->id]));

    expect(array_count_values($results))->toEqual(['ok' => 1, 'rejected' => 4])
        ->and(Booking::count())->toBe(1);
});

it('frees at most one seat when a cancellation races with bookings', function () {
    $slot = Slot::factory()->for(Business::factory()->state(['capacity' => 2]))->create(['capacity' => 2]);
    [$cancelled] = Booking::factory()->count(2)->for($slot)->create();
    [$early, $late] = User::factory()->count(2)->create();

    $results = race('slots', $slot->id, [
        ['book', $early->id, $slot->id],
        ['cancel', $cancelled->id],
        ['book', $late->id, $slot->id],
    ]);

    // The lock queue usually keeps the order, but only these totals are guaranteed.
    expect($cancelled->fresh()->status->value)->toBe('cancelled')
        ->and($results[1])->toBe('ok')
        ->and($slot->confirmedBookings()->count())->toBe(array_count_values($results)['ok'])
        ->toBeLessThanOrEqual(2);
});

it('does not resell a seat above a lowered limit when a cancellation races with bookings', function () {
    $slot = Slot::factory()->for(Business::factory()->state(['capacity' => 1]))->create(['capacity' => 3]);
    [$cancelled] = Booking::factory()->count(3)->for($slot)->create();
    $users = User::factory()->count(3)->create();

    $results = race('slots', $slot->id, [
        ['cancel', $cancelled->id],
        ...$users->map(fn ($user) => ['book', $user->id, $slot->id])->all(),
    ]);

    expect($results)->toBe(['ok', 'rejected', 'rejected', 'rejected'])
        ->and($slot->confirmedBookings()->count())->toBe(2);
});

it('creates no duplicate slots when synchronization runs in parallel', function () {
    $business = Business::factory()->create();
    $business->workingHours()->createMany(array_map(
        fn (int $weekday) => ['weekday' => $weekday, 'start_minute' => 570, 'end_minute' => 1050],
        range(1, 7),
    ));

    race('businesses', $business->id, array_fill(0, 5, ['sync', $business->id]));

    // 28 days of 8 slots; today's earlier slots are skipped.
    expect($business->slots()->count())->toBeBetween(27 * 8, 28 * 8)
        ->and($business->slots()->distinct()->count('starts_at'))->toBe($business->slots()->count());
});

it('applies parallel schedule saves as a whole', function () {
    $business = Business::factory()->create();
    saveWeek($business, 540);

    // The second save repeats the original settings, so against a stale copy they look unchanged.
    race('businesses', $business->id, [
        ['save', $business->id, 'Asia/Omsk', 5, 600],
        ['save', $business->id, 'Europe/Moscow', 1, 540],
    ]);

    $business->refresh();
    $saved = [$business->timezone, $business->capacity, $business->workingHours()->distinct()->pluck('start_minute')->all()];

    expect($saved)->toBeIn([['Asia/Omsk', 5, [600]], ['Europe/Moscow', 1, [540]]])
        ->and($business->slots()->where('is_open', true)->distinct()->pluck('capacity')->all())->toBe([$business->capacity]);
});

it('replaces every setting of a save that was still running', function () {
    $business = Business::factory()->create();
    saveWeek($business, 540);

    // The process loads the business before this save commits, and asks for the original settings.
    whileHolding(
        fn () => saveWeek($business, 600, capacity: 5),
        [['save', $business->id, 'Europe/Moscow', 1, 540]],
    );

    expect($business->fresh()->capacity)->toBe(1)
        ->and($business->workingHours()->distinct()->pluck('start_minute')->all())->toBe([540])
        ->and($business->slots()->where('is_open', true)->distinct()->pluck('capacity')->all())->toBe([1]);
});

it('counts an unfinished booking when the schedule changes', function (int $startMinute, int $capacity, int $bookings) {
    $business = Business::factory()->create();
    saveWeek($business, 540, capacity: 3);
    $slot = firstSlot($business);
    $users = User::factory()->count($bookings)->create();

    whileHolding(
        fn () => $users->each(fn (User $user) => app(BookSlot::class)->handle($user, $slot)),
        [['save', $business->id, 'Europe/Moscow', $capacity, $startMinute]],
    );

    $overlapping = $business->slots()->where('is_open', true)->whereKeyNot($slot->id)
        ->where('starts_at', '>', $slot->starts_at->subHour())->where('starts_at', '<', $slot->starts_at->addHour());

    expect($slot->confirmedBookings()->count())->toBe($bookings)
        ->and($slot->fresh()->capacity)->toBeGreaterThanOrEqual($bookings)
        ->and($overlapping->count())->toBe(0);
})->with(['lower limit' => [540, 1, 2], 'shifted hours' => [570, 3, 1]]);

it('does not restore the old schedule when synchronization races with a save', function () {
    $business = Business::factory()->create();
    saveWeek($business, 540);
    $openSlots = fn () => $business->slots()->where('is_open', true)->orderBy('starts_at')->pluck('starts_at')->map->timestamp->all();

    whileHolding(function () use ($business, $openSlots, &$expected) {
        saveWeek($business, 570);
        $expected = $openSlots();
    }, [['sync', $business->id]]);

    expect($openSlots())->toBe($expected);
});

it('sends a delivery once when duplicate jobs run in parallel', function () {
    config(['slotly.webhook.url' => 'http://receiver.test/hook', 'queue.default' => 'database']);
    app(BookSlot::class)->handle(User::factory()->create(), Slot::factory()->create());
    $delivery = WebhookDelivery::sole();

    $results = race('webhook_deliveries', $delivery->id, array_fill(0, 4, ['deliver', $delivery->id]));

    expect(array_count_values($results))->toEqual(['sent:1' => 1, 'sent:0' => 3])
        ->and($delivery->fresh())->attempts->toBe(1)->status->toBe(DeliveryStatus::Delivered);
});

it('creates one business when the same person registers in parallel', function () {
    $user = User::factory()->create(['first_name' => 'Анна', 'last_name' => 'Петрова']);

    race('users', $user->id, array_fill(0, 3, ['register', $user->phone]));

    expect(Business::sole()->owner_id)->toBe($user->id);
});
