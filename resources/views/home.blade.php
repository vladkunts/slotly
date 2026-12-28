<x-layouts::app>
    <div class="py-8 text-center">
        <h1 class="text-3xl font-bold sm:text-4xl">Онлайн-запись для вашего бизнеса</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg text-slate-600">
            Укажите рабочие часы, отправьте клиентам ссылку — и они запишутся сами. Индивидуально или в группу.
        </p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            @auth
                <a class="btn" href="{{ auth()->user()->homeUrl() }}">Перейти к записям</a>
            @else
                <a class="btn" href="{{ route('register') }}">Зарегистрировать бизнес</a>
                <a class="btn-secondary" href="{{ route('login') }}">Войти</a>
            @endauth
        </div>
    </div>
    <ol class="grid gap-4 sm:grid-cols-3">
        @foreach ([
            'Настройте расписание' => 'Рабочие дни, часы и формат: один клиент или группа.',
            'Отправьте ссылку' => 'У каждого бизнеса свой календарь со свободным временем.',
            'Принимайте записи' => 'Клиент подтверждает телефон, а вы видите запись в кабинете.',
        ] as $title => $text)
            <li class="card">
                <span class="flex size-8 items-center justify-center rounded-full bg-indigo-50 font-semibold text-indigo-600">{{ $loop->iteration }}</span>
                <h2 class="mt-3 font-semibold">{{ $title }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $text }}</p>
            </li>
        @endforeach
    </ol>
</x-layouts::app>
