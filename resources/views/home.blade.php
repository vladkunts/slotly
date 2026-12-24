<x-layouts::app>
    <div class="py-8 text-center">
        <h1 class="text-3xl font-bold sm:text-4xl">Онлайн-запись для вашего бизнеса</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg text-slate-600">
            Укажите рабочие часы, отправьте клиентам ссылку — и они запишутся сами. Индивидуально или в группу.
        </p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a class="btn" href="{{ route('register') }}">Зарегистрировать бизнес</a>
            <a class="btn-secondary" href="{{ route('login') }}">Войти</a>
        </div>
    </div>
</x-layouts::app>
