<?php

namespace App\Livewire;

use App\Livewire\Concerns\VerifiesPhone;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Вход')]
class Login extends Component
{
    use VerifiesPhone;

    public function submit(): void
    {
        $this->sendCode();
    }

    public function confirm()
    {
        $user = User::firstWhere('phone', $this->verifiedPhone());

        // Reported only after verification, so the form does not reveal who has an account.
        if (! $user) {
            $this->changePhone();

            throw ValidationException::withMessages(['phone' => 'Аккаунт с этим номером не найден. Зарегистрируйтесь или запишитесь по ссылке бизнеса.']);
        }

        Auth::login($user);

        return $this->redirectIntended(route($user->business ? 'dashboard' : 'my-bookings'));
    }

    public function render()
    {
        return view('livewire.login');
    }
}
