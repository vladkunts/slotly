@props(['url'])

<div class="card mb-6" x-data="{ copied: false }">
    <h2 class="font-semibold">Ссылка для клиентов</h2>
    <p class="mt-1 text-sm text-slate-600">Отправьте её клиентам — по ней они выберут время и запишутся.</p>
    <div class="mt-3 flex flex-wrap gap-3">
        <input class="input basis-full sm:min-w-0 sm:flex-1" x-ref="url" readonly value="{{ $url }}" aria-label="Ссылка на календарь" x-on:focus="$el.select()">
        <button type="button" class="btn-secondary"
            x-on:click="$refs.url.select(); navigator.clipboard ? navigator.clipboard.writeText($refs.url.value) : document.execCommand('copy'); copied = true; setTimeout(() => copied = false, 2000)">
            <span x-text="copied ? 'Скопировано' : 'Копировать'">Копировать</span>
        </button>
        <a class="btn-secondary" href="{{ $url }}" target="_blank">Открыть</a>
    </div>
</div>
