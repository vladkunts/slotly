<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — Slotly' : 'Slotly — онлайн-запись' }}</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <nav class="mx-auto flex max-w-3xl flex-wrap items-center gap-x-5 gap-y-3 px-4 py-3 text-sm">
            <a href="{{ route('home') }}" class="mr-auto text-lg font-bold text-indigo-600">Slotly</a>
            @auth
                <div class="order-last flex w-full gap-x-5 sm:order-none sm:w-auto">
                    @if (auth()->user()->business)
                        <x-nav-link route="dashboard">Записи клиентов</x-nav-link>
                        <x-nav-link route="schedule">Расписание</x-nav-link>
                    @endif
                    <x-nav-link route="my-bookings">Мои записи</x-nav-link>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="text-slate-500 hover:text-slate-900">Выйти</button>
                </form>
            @else
                <x-nav-link route="login">Войти</x-nav-link>
            @endauth
        </nav>
    </header>
    <main class="mx-auto max-w-3xl px-4 py-6 sm:py-10">
        @if (session('success'))
            <p class="mb-5 rounded-lg bg-emerald-50 px-4 py-3 text-emerald-800" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="mb-5 rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ session('error') }}</p>
        @endif
        {{ $slot }}
    </main>
</body>
</html>
