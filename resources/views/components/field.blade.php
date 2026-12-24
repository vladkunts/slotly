@props(['name', 'label', 'hint' => null])

<div>
    <label class="label" for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" wire:model="{{ $name }}" {{ $attributes->merge(['type' => 'text', 'class' => 'input']) }}>
    @if ($hint)
        <p class="mt-1 text-sm text-slate-500">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror
</div>
