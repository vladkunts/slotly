<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Imitates the external system: checks the signature and logs the event. */
class MockWebhookController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(config('slotly.webhook.mock_enabled'), 404);

        $expected = hash_hmac('sha256', $request->getContent(), config('slotly.webhook.secret'));

        if (! hash_equals($expected, (string) $request->header('X-Slotly-Signature'))) {
            return response()->json(['error' => 'invalid signature'], 401);
        }

        Log::channel('mock_webhook')->info('Event '.$request->header('X-Slotly-Event-Id'), $request->json()->all());

        return response()->json(['received' => true]);
    }
}
