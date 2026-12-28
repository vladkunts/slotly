<div>
    <h1 class="mb-5 text-2xl font-bold">Мои записи</h1>

    <div class="space-y-3">
        @forelse ($upcoming as $booking)
            <div wire:key="booking-{{ $booking->id }}" class="card flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-semibold first-letter:uppercase">{{ $booking->slot->localStart()->translatedFormat('l, j F, H:i') }}</p>
                    <p class="text-slate-600">
                        <a class="hover:underline" href="{{ $booking->slot->business->calendarUrl() }}">{{ $booking->slot->business->displayName() }}</a>
                        <span class="text-sm text-slate-400">{{ config('slotly.timezones')[$booking->slot->business->timezone] ?? $booking->slot->business->timezone }}</span>
                    </p>
                </div>
                <button type="button" class="btn-secondary" wire:click="cancel({{ $booking->id }})" wire:confirm="Отменить запись?" wire:loading.attr="disabled">Отменить</button>
            </div>
        @empty
            <p class="card text-slate-600">Предстоящих записей нет. Чтобы записаться, откройте ссылку на календарь бизнеса.</p>
        @endforelse
    </div>

    @if ($history->isNotEmpty() || ! $history->onFirstPage())
        <h2 class="mb-3 mt-8 font-semibold">Прошедшие и отменённые</h2>
        <ul class="space-y-2">
            @foreach ($history as $booking)
                <li wire:key="history-{{ $booking->id }}" class="flex flex-wrap justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-500">
                    <span>{{ $booking->slot->localStart()->translatedFormat('j F Y, H:i') }} · {{ $booking->slot->business->displayName() }}</span>
                    <span class="text-sm">{{ $booking->status === \App\Enums\BookingStatus::Cancelled ? 'Отменена' : 'Прошла' }}</span>
                </li>
            @endforeach
        </ul>
        @if ($history->hasPages())
            <nav class="mt-4 flex gap-3" aria-label="Страницы истории">
                @unless ($history->onFirstPage())
                    <button type="button" class="btn-secondary" wire:click="previousPage('history')" wire:loading.attr="disabled">Новее</button>
                @endunless
                @if ($history->hasMorePages())
                    <button type="button" class="btn-secondary" wire:click="nextPage('history')" wire:loading.attr="disabled">Раньше</button>
                @endif
            </nav>
        @endif
    @endif
</div>
