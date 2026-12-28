<?php

use App\Actions\BookSlot;
use App\Enums\DeliveryStatus;
use App\Exceptions\BookingException;
use App\Jobs\DeliverWebhook;
use App\Livewire\Dashboard;
use App\Models\Slot;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

beforeEach(fn () => config([
    'slotly.webhook.url' => 'http://receiver.test/hook',
    'slotly.webhook.secret' => 'secret',
    'slotly.webhook.mock_enabled' => true,
]));

function bookForWebhook(): WebhookDelivery
{
    app(BookSlot::class)->handle(User::factory()->create(['phone' => '+79991234567']), Slot::factory()->create());

    return WebhookDelivery::sole();
}

/** Move past the next attempt time and run the recovery command. */
function retryDue(): void
{
    test()->travelTo(WebhookDelivery::sole()->next_attempt_at->addSecond());
    test()->artisan('webhooks:dispatch-due')->assertSuccessful();
}

it('sends a signed event with the documented payload', function () {
    Http::fake(['receiver.test/*' => Http::response()]);

    $delivery = bookForWebhook();

    expect($delivery->status)->toBe(DeliveryStatus::Delivered)->and($delivery->response_code)->toBe(200);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Slotly-Event-Id', $delivery->id)
        && $request->hasHeader('X-Slotly-Signature', hash_hmac('sha256', $request->body(), 'secret'))
        && $request['event'] === 'booking.created'
        && $request['event_id'] === $delivery->id
        && $request['booking']['id'] === $delivery->booking_id
        && $request['booking']['starts_at'] === $delivery->booking->slot->starts_at->utc()->format('Y-m-d\TH:i:s\Z')
        && $request['customer']['phone'] === '+79991234567');
});

it('retries with the same event ID until the receiver recovers', function () {
    Http::fakeSequence()->push(status: 500)->push(status: 503)->push(status: 200);

    $delivery = bookForWebhook();
    expect($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->booking->status->value)->toBe('confirmed');

    retryDue();
    retryDue();

    expect($delivery->fresh())->status->toBe(DeliveryStatus::Delivered)->attempts->toBe(3)->last_error->toBeNull()
        ->and(Http::recorded()->map(fn ($pair) => $pair[0]->header('X-Slotly-Event-Id')[0])->unique()->all())->toBe([$delivery->id])
        ->and(Http::recorded()->map(fn ($pair) => $pair[0]->body())->unique())->toHaveCount(1);
});

it('marks the delivery as failed after five attempts', function () {
    Http::fake(fn () => Http::failedConnection());

    $delivery = bookForWebhook();
    foreach (range(1, 4) as $_) {
        retryDue();
    }
    expect($delivery->fresh())->status->toBe(DeliveryStatus::Failed)->attempts->toBe(5);

    retryDue();
    Http::assertSentCount(5);
});

it('recovers a delivery whose job was never dispatched', function () {
    Http::fake(['*' => Http::response()]);
    $dispatcher = app(Dispatcher::class);
    $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('Queue is down'));

    $delivery = bookForWebhook();
    expect($delivery->status)->toBe(DeliveryStatus::Pending)->and($delivery->booking)->not->toBeNull();

    app()->instance(Dispatcher::class, $dispatcher);
    retryDue();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Delivered);
});

it('does not send again for duplicate jobs', function () {
    Http::fake(['*' => Http::response(status: 500)]);
    $delivery = bookForWebhook();

    (new DeliverWebhook($delivery->id))->handle();

    Http::assertSentCount(1);
});

it('records nothing for a rejected booking', function () {
    Http::fake();
    $slot = Slot::factory()->create(['is_open' => false]);

    expect(fn () => app(BookSlot::class)->handle(User::factory()->create(), $slot))->toThrow(BookingException::class)
        ->and(WebhookDelivery::count())->toBe(0);
    Http::assertNothingSent();
});

it('dispatches only after the surrounding transaction commits', function () {
    Http::fake(['*' => Http::response()]);

    DB::transaction(function () {
        bookForWebhook();
        Http::assertNothingSent();
    });

    Http::assertSentCount(1);
});

it('accepts events with a valid signature in the mock receiver', function () {
    Log::shouldReceive('channel')->once()->with('mock_webhook')->andReturnSelf();
    Log::shouldReceive('info')->once();
    $body = json_encode(['event' => 'booking.created']);
    $send = fn (string $signature) => $this->call('POST', '/mock/webhook', server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SLOTLY_SIGNATURE' => $signature,
    ], content: $body);

    $send('wrong')->assertUnauthorized();
    $send(hash_hmac('sha256', $body, 'secret'))->assertOk();

    config(['slotly.webhook.mock_enabled' => false]);
    $send(hash_hmac('sha256', $body, 'secret'))->assertNotFound();
});

it('hides the receiver address from business owners', function () {
    Http::fake(fn () => Http::failedConnection('Could not connect to http://receiver.test/hook'));
    $delivery = bookForWebhook();

    expect($delivery->last_error)->toContain('receiver.test');
    Livewire::actingAs($delivery->booking->slot->business->owner)->test(Dashboard::class)
        ->assertSee('webhook: в очереди')->assertDontSee('receiver.test');
});
