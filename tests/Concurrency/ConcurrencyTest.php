<?php

use App\Models\Booking;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Run every command in its own PHP process and return the sorted outputs.
 *
 * The test holds a row lock until PostgreSQL reports all processes waiting for a lock,
 * so they are guaranteed to compete instead of possibly running one after another.
 */
function race(string $table, int $id, array $commands): array
{
    config(['database.connections.observer' => config('database.connections.pgsql')]);

    DB::beginTransaction();
    DB::table($table)->where('id', $id)->lockForUpdate()->sole();

    $processes = array_map(function (array $command) {
        $process = new Process(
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

        return $process;
    }, $commands);

    try {
        $deadline = microtime(true) + 10;

        do {
            usleep(50_000);
            $waiting = DB::connection('observer')->scalar(
                "select count(*) from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock'",
            );
        } while ($waiting < count($commands) && microtime(true) < $deadline);
    } finally {
        DB::commit();
        DB::disconnect('observer');
    }

    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
    }

    expect($waiting)->toBe(count($commands));

    return collect($processes)->map->getOutput()->sort()->values()->all();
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

it('frees exactly one seat when a cancellation races with bookings', function () {
    $slot = Slot::factory()->create(['capacity' => 2]);
    [$cancelled] = Booking::factory()->count(2)->for($slot)->create();
    $users = User::factory()->count(5)->create();

    race('slots', $slot->id, [
        ['cancel', $cancelled->id],
        ...$users->map(fn ($user) => ['book', $user->id, $slot->id])->all(),
    ]);

    // Bookings that ran before the cancellation were rejected, so the seat may still be free.
    expect($cancelled->fresh()->status->value)->toBe('cancelled')
        ->and($slot->confirmedBookings()->count())->toBeBetween(1, 2);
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
