<div class="card mx-auto max-w-md">
    <h1 class="mb-5 text-2xl font-bold">Регистрация бизнеса</h1>

    @if ($codeSent)
        <x-code-step :phone="$phone" action="Зарегистрироваться" />
    @else
        <form wire:submit="submit" class="space-y-4">
            <x-field name="firstName" label="Имя" autocomplete="given-name" />
            <x-field name="lastName" label="Фамилия" autocomplete="family-name" />
            <x-field name="phone" label="Телефон" type="tel" autocomplete="tel" placeholder="+7 999 123-45-67" />
            <x-field name="businessName" label="Название бизнеса (необязательно)" hint="Если не указать, клиенты увидят ваши имя и фамилию." />
            <button class="btn w-full" wire:loading.attr="disabled">Получить код</button>
        </form>
        <p class="mt-4 text-center text-sm text-slate-600">
            Уже есть аккаунт? <a class="text-indigo-600 underline" href="{{ route('login') }}">Войти</a>
        </p>
    @endif
</div>
