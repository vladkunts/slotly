<?php

namespace App\Livewire;

use App\Actions\CancelBooking;
use App\Exceptions\BookingException;
use App\Models\Booking;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Мои записи')]
class MyBookings extends Component
{
    use WithPagination;

    private const HISTORY_PER_PAGE = 20;

    public function cancel(int $bookingId, CancelBooking $cancelBooking)
    {
        $booking = Booking::findOrFail($bookingId);
        $this->authorize('cancel', $booking);

        try {
            $cancelBooking->handle($booking);
            session()->flash('success', 'Запись отменена.');
        } catch (BookingException $exception) {
            session()->flash('error', $exception->getMessage());
        }

        // Reload, so an earlier message in the layout does not stay on the page.
        return $this->redirectRoute('my-bookings');
    }

    public function render()
    {
        $bookings = Auth::user()->bookings()
            ->with('slot.business.owner')
            ->join('slots', 'slots.id', '=', 'bookings.slot_id')
            ->select('bookings.*');

        return view('livewire.my-bookings', [
            'upcoming' => (clone $bookings)->where('status', 'confirmed')->where('slots.starts_at', '>', now())
                ->orderBy('slots.starts_at')->get(),
            'history' => (clone $bookings)
                ->where(fn ($query) => $query->where('status', 'cancelled')->orWhere('slots.starts_at', '<=', now()))
                ->orderByDesc('slots.starts_at')->orderByDesc('bookings.id')
                ->simplePaginate(self::HISTORY_PER_PAGE, pageName: 'history'),
        ]);
    }
}
