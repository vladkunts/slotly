<div>
    <h1 class="mb-5 text-2xl font-bold">Записи клиентов</h1>

    @if ($isConfigured)
        <x-calendar-link :url="$business->calendarUrl()" />
    @else
        <p class="card mb-6">Сначала <a class="text-indigo-600 underline" href="{{ route('schedule') }}">настройте расписание</a> — после этого появится ссылка для клиентов.</p>
    @endif

    @forelse ($days as $day => $slots)
        <h2 class="mb-2 mt-6 font-semibold first-letter:uppercase">{{ $slots->first()->localStart()->translatedFormat('l, j F') }}</h2>
        <div class="space-y-3">
            @foreach ($slots as $slot)
                <div wire:key="slot-{{ $slot->id }}" class="card flex gap-5">
                    <div class="w-16 shrink-0">
                        <p class="text-lg font-semibold">{{ $slot->localStart()->format('H:i') }}</p>
                        @if ($slot->capacity > 1)
                            <p class="text-sm text-slate-500">{{ $slot->confirmedBookings->count() }} из {{ $slot->capacity }}</p>
                        @endif
                    </div>
                    <ul class="min-w-0 flex-1 space-y-2">
                        @foreach ($slot->confirmedBookings as $booking)
                            <li class="flex flex-wrap items-baseline gap-x-3">
                                <span class="font-medium">{{ $booking->user->fullName() }}</span>
                                <a class="text-slate-600" href="tel:{{ $booking->user->phone }}">{{ \App\Support\Phone::format($booking->user->phone) }}</a>
                                @if ($booking->webhookDelivery)
                                    <span class="text-xs text-slate-400">webhook: {{ $booking->webhookDelivery->status->label() }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @empty
        <p class="card text-slate-600">Пока никто не записался. Отправьте клиентам ссылку — новые записи появятся здесь.</p>
    @endforelse
</div>
