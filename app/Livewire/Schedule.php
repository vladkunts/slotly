<?php

namespace App\Livewire;

use App\Actions\SaveSchedule;
use App\Models\Business;
use App\Models\Slot;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Расписание')]
class Schedule extends Component
{
    public const WEEKDAYS = [
        1 => 'Понедельник', 2 => 'Вторник', 3 => 'Среда', 4 => 'Четверг',
        5 => 'Пятница', 6 => 'Суббота', 7 => 'Воскресенье',
    ];

    /** @var array<int, array{enabled: bool, start: string, end: string}> */
    public array $days = [];

    public string $format = 'individual';

    public int|string $capacity = 10;

    public string $timezone = '';

    public function mount()
    {
        if (! Auth::user()->business) {
            return $this->redirectRoute('register');
        }

        $business = $this->business();
        $hours = $business->workingHours->keyBy('weekday');

        foreach (array_keys(self::WEEKDAYS) as $weekday) {
            $interval = $hours->get($weekday);
            $this->days[$weekday] = [
                'enabled' => $hours->isEmpty() ? $weekday <= 5 : $interval !== null,
                'start' => $interval ? $this->toTime($interval->start_minute) : '09:00',
                'end' => $interval ? $this->toTime($interval->end_minute) : '18:00',
            ];
        }

        $this->timezone = $business->timezone;

        if ($business->capacity > 1) {
            $this->format = 'group';
            $this->capacity = $business->capacity;
        }
    }

    public function save(SaveSchedule $saveSchedule)
    {
        $business = $this->business();

        $this->validate([
            'format' => ['required', 'in:individual,group'],
            'capacity' => $this->format === 'group' ? ['required', 'integer', 'between:2,100'] : [],
            'timezone' => ['required', 'in:'.implode(',', array_keys(config('slotly.timezones')))],
        ]);

        $saveSchedule->handle(
            $business,
            $this->timezone,
            $this->format === 'group' ? (int) $this->capacity : 1,
            $this->validatedHours(),
        );

        session()->flash('success', 'Расписание сохранено. Календарь доступен по ссылке ниже.');

        // The save button is below the fold, so reload to show the link at the top.
        return $this->redirectRoute('schedule');
    }

    /** @return array<int, array{weekday: int, start_minute: int, end_minute: int}> */
    private function validatedHours(): array
    {
        $hours = [];
        $errors = [];

        foreach (self::WEEKDAYS as $weekday => $_) {
            $day = $this->days[$weekday] ?? [];

            if (! ($day['enabled'] ?? false)) {
                continue;
            }

            $start = $this->toMinutes($day['start'] ?? null);
            $end = $this->toMinutes($day['end'] ?? null);

            if ($start === null || $end === null) {
                $errors["days.$weekday"] = 'Укажите время начала и окончания.';

                continue;
            }

            // 00:00 as the end of the day means midnight.
            $end = $end === 0 ? 1440 : $end;

            if ($end - $start < Slot::DURATION_MINUTES) {
                $errors["days.$weekday"] = 'Окончание должно быть хотя бы на час позже начала.';

                continue;
            }

            $hours[] = ['weekday' => $weekday, 'start_minute' => $start, 'end_minute' => $end];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        if (! $hours) {
            throw ValidationException::withMessages(['days' => 'Выберите хотя бы один рабочий день.']);
        }

        return $hours;
    }

    private function toMinutes(mixed $time): ?int
    {
        if (! is_string($time) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $parts)) {
            return null;
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    private function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    /** Always the signed-in owner's business; there is no ID to tamper with. */
    private function business(): Business
    {
        return Auth::user()?->business ?? abort(403);
    }

    public function render()
    {
        $business = Auth::user()?->business;

        return view('livewire.schedule', [
            'calendarUrl' => $business?->workingHours()->exists() ? $business->calendarUrl() : null,
        ]);
    }
}
