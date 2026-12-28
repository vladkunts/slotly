<?php

namespace App\Livewire\Concerns;

use App\Services\PhoneVerification;
use App\Support\Phone;
use Closure;
use Livewire\Attributes\Locked;

/** Two-step phone form shared by registration, login and booking. */
trait VerifiesPhone
{
    public string $phone = '';

    public string $code = '';

    #[Locked]
    public bool $codeSent = false;

    public function changePhone(): void
    {
        $this->reset('code', 'codeSent');
        $this->resetValidation();
    }

    /** @param array<string, array> $rules Other fields of the form, so that all errors appear at once. */
    protected function sendCode(array $rules = []): void
    {
        $this->validate([...$rules, 'phone' => ['required', function (string $attribute, string $value, Closure $fail) {
            if (Phone::normalize($value) === null) {
                $fail('Введите корректный номер телефона, например +7 999 123-45-67.');
            }
        }]]);

        app(PhoneVerification::class)->start(Phone::normalize($this->phone));

        $this->reset('code');
        $this->codeSent = true;
    }

    /** The returned phone comes from the session, never from component state. */
    protected function verifiedPhone(): string
    {
        $this->resetValidation();

        return app(PhoneVerification::class)->verify(trim($this->code));
    }

    /** @return array<string, array<int, string>> */
    protected function nameRules(): array
    {
        return [
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
        ];
    }
}
