<div>
    <h1 class="text-2xl font-bold">{{ $business->displayName() }}</h1>
    <p class="mb-5 mt-1 text-slate-600">
        {{ $business->capacity > 1 ? 'Групповая запись' : 'Индивидуальная запись' }}, 60 минут.
        Время: {{ config('slotly.timezones')[$business->timezone] ?? $business->timezone }}.
    </p>

    @if ($selected)
        <div class="card mx-auto max-w-md">
            <p class="text-sm text-slate-500">Вы выбрали</p>
            <p class="mb-5 text-lg font-semibold first-letter:uppercase">{{ $selected->localStart()->translatedFormat('l, j F, H:i') }}</p>

            @auth
                <form wire:submit="submit" class="space-y-4">
                    <p>Записать вас как <strong>{{ auth()->user()->fullName() }}</strong>, {{ \App\Support\Phone::format(auth()->user()->phone) }}?</p>
                    <div class="flex flex-wrap gap-3">
                        <button class="btn" wire:loading.attr="disabled">Записаться</button>
                        <button type="button" class="btn-secondary" wire:click="back">Другое время</button>
                    </div>
                </form>
            @elseif ($codeSent)
                <x-code-step :phone="$phone" action="Записаться" />
            @else
                <form wire:submit="submit" class="space-y-4">
                    <x-field name="firstName" label="Имя" autocomplete="given-name" />
                    <x-field name="lastName" label="Фамилия" autocomplete="family-name" />
                    <x-field name="phone" label="Телефон" type="tel" autocomplete="tel" placeholder="+7 999 123-45-67" />
                    <div class="flex flex-wrap gap-3">
                        <button class="btn" wire:loading.attr="disabled">Получить код</button>
                        <button type="button" class="btn-secondary" wire:click="back">Другое время</button>
                    </div>
                </form>
            @endauth
        </div>
    @elseif ($days->isEmpty())
        <p class="card text-slate-600">Сейчас нет свободного времени для записи. Загляните позже.</p>
    @else
        @error('slotId')
            <p class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ $message }}</p>
        @enderror

        <h2 class="mb-2 font-semibold">Выберите дату</h2>
        <div class="mb-6 flex gap-2 overflow-x-auto pb-2">
            @foreach ($days as $day => $slots)
                <button type="button" wire:key="day-{{ $day }}" wire:click="selectDate('{{ $day }}')" aria-pressed="{{ $day === $date ? 'true' : 'false' }}"
                    @class([
                        'shrink-0 rounded-xl border px-4 py-2 text-center',
                        'border-indigo-600 bg-indigo-600 text-white' => $day === $date,
                        'border-slate-300 bg-white hover:border-indigo-400' => $day !== $date,
                    ])>
                    <span class="block text-sm">{{ $slots->first()->localStart()->isoFormat('dd') }}</span>
                    <span class="block font-semibold">{{ $slots->first()->localStart()->translatedFormat('j M') }}</span>
                </button>
            @endforeach
        </div>

        <h2 class="mb-2 font-semibold">Выберите время</h2>
        <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
            @foreach ($days[$date] as $slot)
                <button type="button" wire:key="slot-{{ $slot->id }}" wire:click="selectSlot({{ $slot->id }})"
                    class="rounded-xl border border-slate-300 bg-white px-3 py-3 text-center hover:border-indigo-500 hover:text-indigo-700">
                    <span class="block font-semibold">{{ $slot->localStart()->format('H:i') }}</span>
                    @if ($slot->capacity > 1)
                        <span class="block text-xs text-slate-500">мест: {{ $slot->capacity - $slot->confirmed_bookings_count }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    @endif
</div>
