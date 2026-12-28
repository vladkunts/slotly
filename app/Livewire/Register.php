<?php

namespace App\Livewire;

use App\Actions\RegisterBusiness;
use App\Livewire\Concerns\VerifiesPhone;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Регистрация')]
class Register extends Component
{
    use VerifiesPhone;

    public string $firstName = '';

    public string $lastName = '';

    public string $businessName = '';

    public function mount()
    {
        $user = Auth::user();

        if ($user?->business) {
            return $this->redirectRoute('dashboard');
        }

        if ($user) {
            $this->fill(['firstName' => $user->first_name, 'lastName' => $user->last_name, 'phone' => $user->phone]);
        }
    }

    public function submit(): void
    {
        $this->sendCode($this->detailRules());
    }

    public function confirm(RegisterBusiness $registerBusiness)
    {
        $details = $this->validate($this->detailRules());

        $user = $registerBusiness->handle(
            $this->verifiedPhone(),
            trim($details['firstName']),
            trim($details['lastName']),
            trim($details['businessName']) ?: null,
        );

        Auth::login($user);

        return $this->redirectRoute($user->business->workingHours()->exists() ? 'dashboard' : 'schedule');
    }

    private function detailRules(): array
    {
        return [...$this->nameRules(), 'businessName' => ['nullable', 'string', 'max:150']];
    }

    public function render()
    {
        return view('livewire.register');
    }
}
