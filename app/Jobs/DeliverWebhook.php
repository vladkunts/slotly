<?php

namespace App\Jobs;

use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Makes one delivery attempt. Retries are driven by next_attempt_at and the
 * webhooks:dispatch-due command, not by the queue, so lost jobs are recovered too.
 *
 * Delivery is at-least-once: receivers deduplicate by the event ID.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    /** Minutes until the next attempt, after each attempt. */
    private const BACKOFF_MINUTES = [1, 5, 15, 60, 60];

    private const TIMEOUT_SECONDS = 5;

    public int $tries = 1;

    public function __construct(public string $deliveryId) {}

    public function handle(): void
    {
        if (! $delivery = $this->claim()) {
            return;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $code = null;
        $error = null;

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withHeaders([
                    'X-Slotly-Event-Id' => $delivery->id,
                    'X-Slotly-Signature' => hash_hmac('sha256', $body, config('slotly.webhook.secret')),
                ])
                ->withBody($body, 'application/json')
                ->post(config('slotly.webhook.url'));

            $code = $response->status();
            $error = $response->successful() ? null : "HTTP {$code}";
        } catch (Throwable $exception) {
            $error = mb_substr($exception->getMessage(), 0, 1000);
        }

        $delivery->update([
            'status' => match (true) {
                $error === null => DeliveryStatus::Delivered,
                $delivery->attempts >= count(self::BACKOFF_MINUTES) => DeliveryStatus::Failed,
                default => DeliveryStatus::Pending,
            },
            'response_code' => $code,
            'last_error' => $error,
            'delivered_at' => $error === null ? now() : null,
        ]);
    }

    /** Record the attempt before sending, so a crash cannot cause endless or duplicate parallel attempts. */
    private function claim(): ?WebhookDelivery
    {
        return DB::transaction(function () {
            $delivery = WebhookDelivery::lockForUpdate()->find($this->deliveryId);

            if ($delivery?->status !== DeliveryStatus::Pending) {
                return null;
            }

            // A duplicate job: another one has already claimed this attempt.
            if ($delivery->attempts > 0 && $delivery->next_attempt_at->isFuture()) {
                return null;
            }

            // The worker died during the last attempt.
            if ($delivery->attempts >= count(self::BACKOFF_MINUTES)) {
                $delivery->update(['status' => DeliveryStatus::Failed, 'last_error' => 'Interrupted']);

                return null;
            }

            $delivery->update([
                'attempts' => $delivery->attempts + 1,
                'next_attempt_at' => now()->addMinutes(self::BACKOFF_MINUTES[$delivery->attempts]),
            ]);

            return $delivery;
        });
    }
}
