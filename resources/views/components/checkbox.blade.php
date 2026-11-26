@props(['name'])

<div>
    <label class="flex items-start gap-2 text-sm text-neutral-700">
        <input
            type="checkbox"
            name="{{ $name }}"
            value="1"
            @checked(old($name))
            {{ $attributes->merge(['class' => 'mt-0.5 rounded border-neutral-300 text-red-700 focus:ring-red-600']) }}
        >
        <span>{{ $slot }}</span>
    </label>

    @error($name)
        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>