<div>
    <h1 class="mb-5 text-2xl font-bold">Расписание</h1>

    @if (session('schedule-saved'))
        <p class="mb-5 rounded-lg bg-emerald-50 px-4 py-3 text-emerald-800" role="status">Расписание сохранено. Календарь доступен по ссылке ниже.</p>
    @endif

    @if ($calendarUrl)
        <x-calendar-link :url="$calendarUrl" />
    @else
        <p class="mb-5 text-slate-600">Проверьте рабочие часы и сохраните — после этого появится ссылка для клиентов.</p>
    @endif

    <form wire:submit="save" class="card space-y-6">
        <fieldset>
            <legend class="mb-3 font-semibold">Рабочие дни и часы</legend>
            <div class="space-y-3">
                @foreach (\App\Livewire\Schedule::WEEKDAYS as $weekday => $name)
                    <div wire:key="day-{{ $weekday }}" class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <label class="flex w-36 items-center gap-2">
                            <input type="checkbox" class="size-4" wire:model.live="days.{{ $weekday }}.enabled">
                            {{ $name }}
                        </label>
                        @if ($days[$weekday]['enabled'] ?? false)
                            <div class="flex items-center gap-2">
                                <input type="time" class="input w-auto!" wire:model="days.{{ $weekday }}.start" aria-label="{{ $name }}: начало">
                                <span>—</span>
                                <input type="time" class="input w-auto!" wire:model="days.{{ $weekday }}.end" aria-label="{{ $name }}: окончание">
                            </div>
                        @else
                            <span class="text-slate-400">Выходной</span>
                        @endif
                        @error("days.$weekday")
                            <p class="w-full text-sm text-red-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>
            @error('days')
                <p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
            @enderror
            <p class="mt-3 text-sm text-slate-500">Запись длится 60 минут. Время делится на часовые интервалы от начала рабочего дня.</p>
        </fieldset>

        <fieldset>
            <legend class="mb-3 font-semibold">Формат записи</legend>
            <div class="space-y-2">
                <label class="flex items-center gap-2">
                    <input type="radio" value="individual" wire:model.live="format"> Индивидуальный — один клиент на выбранное время
                </label>
                <label class="flex items-center gap-2">
                    <input type="radio" value="group" wire:model.live="format"> Групповой — несколько клиентов
                </label>
            </div>
            @if ($format === 'group')
                <div class="mt-4 max-w-xs">
                    <x-field name="capacity" label="Максимум участников" type="number" min="2" max="100" />
                </div>
            @endif
        </fieldset>

        <div class="max-w-xs">
            <label class="label" for="timezone">Часовой пояс</label>
            <select id="timezone" class="input" wire:model="timezone">
                @foreach (config('slotly.timezones') as $zone => $label)
                    <option value="{{ $zone }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('timezone')
                <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <p class="text-sm text-slate-500">Изменение расписания не отменяет уже созданные записи.</p>
        <button class="btn" wire:loading.attr="disabled">Сохранить</button>
    </form>
</div>
