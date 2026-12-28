@props(['route'])

<a href="{{ route($route) }}" @class(['hover:text-indigo-600', 'font-medium text-indigo-600' => request()->routeIs($route)])
    @if (request()->routeIs($route)) aria-current="page" @endif>{{ $slot }}</a>
