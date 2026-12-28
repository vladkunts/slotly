@props(['phone', 'action' => 'Подтвердить'])

<form wire:submit="confirm" class="space-y-4">
    <p class="text-slate-600">Подтвердите номер <span class="font-medium text-slate-900">{{ \App\Support\Phone::format($phone) }}</span></p>
    <x-field name="code" label="Код подтверждения" inputmode="numeric" autocomplete="one-time-code" maxlength="4" x-init="$el.focus()" />
    <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
        Демо-режим: SMS не отправляется, код — <strong>0000</strong>.
    </p>
    <div class="flex flex-wrap gap-3">
        <button class="btn" wire:loading.attr="disabled">{{ $action }}</button>
        <button type="button" class="btn-secondary" wire:click="changePhone">Изменить данные</button>
    </div>
</form>
