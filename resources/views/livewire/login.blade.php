<div class="card mx-auto max-w-md">
    <h1 class="mb-5 text-2xl font-bold">Вход</h1>

    @if ($codeSent)
        <x-code-step :phone="$phone" action="Войти" />
    @else
        <form wire:submit="submit" class="space-y-4">
            <x-field name="phone" label="Телефон" type="tel" autocomplete="tel" placeholder="+7 999 123-45-67" autofocus />
            <button class="btn w-full" wire:loading.attr="disabled">Получить код</button>
        </form>
        <p class="mt-4 text-center text-sm text-slate-600">
            Нет аккаунта? <a class="text-indigo-600 underline" href="{{ route('register') }}">Зарегистрировать бизнес</a>
        </p>
    @endif
</div>
