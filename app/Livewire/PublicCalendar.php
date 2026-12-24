<?php

namespace App\Livewire;

use App\Actions\BookSlot;
use App\Exceptions\BookingException;
use App\Livewire\Concerns\VerifiesPhone;
use App\Models\Business;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class PublicCalendar extends Component
{
    use VerifiesPhone;

    #[Locked]
    public int $businessId;

    #[Url]
    public string $date = '';

    #[Locked]
    public ?int $slotId = null;

    public string $firstName = '';

    public string $lastName = '';

    public function mount(string $slug): void
    {
        $this->businessId = Business::where('slug', $slug)->firstOrFail()->id;
    }

    public function selectDate(string $date): void
    {
        $this->date = $date;
        $this->back();
    }

    public function selectSlot(int $slotId): void
    {
        $slot = $this->business()->slots()->available()->find($slotId);

        if (! $slot) {
            $this->addError('slotId', 'Это время уже занято. Выберите другое.');

            return;
        }

        $this->resetValidation();
        $this->slotId = $slot->id;
    }

    public function back(): void
    {
        $this->reset('slotId', 'code', 'codeSent');
        $this->resetValidation();
    }

    /** Guests continue to phone verification; signed-in customers book at once. */
    public function submit()
    {
        if ($user = Auth::user()) {
            return $this->book($user);
        }

        $this->validate($this->nameRules());
        $this->sendCode();
    }

    public function confirm()
    {
        $details = $this->validate($this->nameRules());

        $user = User::updateOrCreate(
            ['phone' => $this->verifiedPhone()],
            ['first_name' => trim($details['firstName']), 'last_name' => trim($details['lastName'])],
        );

        Auth::login($user);

        return $this->book($user);
    }

    /** Always ends with a redirect, because signing in replaces the CSRF token of this page. */
    private function book(User $user)
    {
        $slot = $this->business()->slots()->findOrFail($this->slotId);

        try {
            app(BookSlot::class)->handle($user, $slot);
        } catch (BookingException $exception) {
            session()->flash('error', $exception->getMessage());

            return $this->redirectRoute('calendar', ['slug' => $this->business()->slug, 'date' => $this->date]);
        }

        session()->flash('success', 'Вы записаны! Ждём вас '.$this->describe($slot).'.');

        return $this->redirectRoute('my-bookings');
    }

    private function describe(Slot $slot): string
    {
        return $slot->localStart()->translatedFormat('j F, H:i').' — '.$slot->business->displayName();
    }

    private function business(): Business
    {
        return Business::with('owner')->findOrFail($this->businessId);
    }

    public function render()
    {
        $business = $this->business();

        /** @var Collection<string, Collection<int, Slot>> $days */
        $days = $business->slots()->available()->withCount('confirmedBookings')->orderBy('starts_at')->get()
            ->each->setRelation('business', $business)
            ->groupBy(fn (Slot $slot) => $slot->localStart()->toDateString());

        if (! $days->has($this->date)) {
            $this->date = $days->keys()->first() ?? '';
        }

        return view('livewire.public-calendar', [
            'business' => $business,
            'days' => $days,
            'selected' => $this->slotId ? $business->slots()->find($this->slotId)?->setRelation('business', $business) : null,
        ])->title($business->displayName());
    }
}
