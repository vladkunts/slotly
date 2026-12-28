<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Demo phone verification with a fixed public code. It does not prove phone ownership.
 *
 * A real provider would replace the code check here. It would also need separate limits per phone
 * and per IP: the current ones apply to each phone and IP pair, which is enough only for a public code.
 */
class PhoneVerification
{
    private const SESSION_KEY = 'phone_verification';

    private const MAX_SENDS = 5;

    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 600;

    public function isAvailable(): bool
    {
        return config('slotly.otp.demo_enabled') && ! app()->isProduction();
    }

    /** Start a challenge for an E.164 phone. */
    public function start(string $phone): void
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['phone' => 'Подтверждение телефона сейчас недоступно.']);
        }

        $this->throttle('send', $phone, self::MAX_SENDS, 'phone');

        session()->put(self::SESSION_KEY, [
            'phone' => $phone,
            'expires_at' => now()->addMinutes(config('slotly.otp.ttl_minutes'))->getTimestamp(),
        ]);
    }

    /** Check the code and return the verified phone. The challenge can be used once. */
    public function verify(string $code): string
    {
        $challenge = session()->get(self::SESSION_KEY);

        if (! $this->isAvailable() || ! $challenge || $challenge['expires_at'] <= now()->getTimestamp()) {
            session()->forget(self::SESSION_KEY);

            throw ValidationException::withMessages(['code' => 'Срок действия кода истёк. Запросите новый код.']);
        }

        $this->throttle('verify', $challenge['phone'], self::MAX_ATTEMPTS, 'code');

        if (! hash_equals(config('slotly.otp.demo_code'), $code)) {
            throw ValidationException::withMessages(['code' => 'Неверный код.']);
        }

        session()->forget(self::SESSION_KEY);
        RateLimiter::clear($this->limiterKey('verify', $challenge['phone']));

        return $challenge['phone'];
    }

    private function throttle(string $action, string $phone, int $max, string $field): void
    {
        $key = $this->limiterKey($action, $phone);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([$field => "Слишком много попыток. Повторите через {$minutes} мин."]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);
    }

    private function limiterKey(string $action, string $phone): string
    {
        return "otp-{$action}:{$phone}|".request()->ip();
    }
}
