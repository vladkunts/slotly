<?php

namespace App\Livewire;

use App\Models\Slot;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Записи клиентов')]
class Dashboard extends Component
{
    public function mount()
    {
        if (! Auth::user()->business) {
            return $this->redirectRoute('register');
        }
    }

    public function render()
    {
        $business = Auth::user()?->business;

        $slots = $business
            ? $business->slots()
                ->where('starts_at', '>', now()->subMinutes(Slot::DURATION_MINUTES))
                ->has('confirmedBookings')
                ->with(['business', 'confirmedBookings.user', 'confirmedBookings.webhookDelivery'])
                ->orderBy('starts_at')
                ->get()
            : collect();

        return view('livewire.dashboard', [
            'business' => $business,
            'isConfigured' => (bool) $business?->workingHours()->exists(),
            'days' => $slots->groupBy(fn (Slot $slot) => $slot->localStart()->toDateString()),
        ]);
    }
}
