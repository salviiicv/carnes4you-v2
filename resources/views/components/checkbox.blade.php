@props(['name', 'checked' => false])

<div>
    <label class="flex items-start gap-2 text-sm text-neutral-700">
        <input
            type="checkbox"
            name="{{ $name }}"
            value="1"
            {{-- Tras un error de validación manda lo que el usuario había marcado; si no, el valor inicial. --}}
            @checked(session()->hasOldInput() ? old($name) : $checked)
            {{ $attributes->merge(['class' => 'mt-0.5 rounded border-neutral-300 text-red-700 focus:ring-red-600']) }}
        >
        <span>{{ $slot }}</span>
    </label>

    @error($name)
        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>