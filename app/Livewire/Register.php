<?php

namespace App\Livewire;

use App\Livewire\Concerns\VerifiesPhone;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        $this->validateDetails();
        $this->sendCode();
    }

    public function confirm()
    {
        $details = $this->validateDetails();
        $phone = $this->verifiedPhone();

        $user = DB::transaction(function () use ($details, $phone) {
            $user = User::updateOrCreate(
                ['phone' => $phone],
                ['first_name' => trim($details['firstName']), 'last_name' => trim($details['lastName'])],
            );

            // An existing owner keeps their business and is simply signed in.
            if (! $user->business()->exists()) {
                $business = new Business(['name' => trim($details['businessName']) ?: null]);
                $business->owner()->associate($user)->save();
            }

            return $user;
        });

        Auth::login($user);

        return $this->redirectRoute($user->business->workingHours()->exists() ? 'dashboard' : 'schedule');
    }

    private function validateDetails(): array
    {
        return $this->validate([...$this->nameRules(), 'businessName' => ['nullable', 'string', 'max:150']]);
    }

    public function render()
    {
        return view('livewire.register');
    }
}
