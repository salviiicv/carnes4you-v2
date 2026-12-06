@props(['bag'])

<div class="grid grid-cols-2 gap-3">
    <label class="block">
        <span class="block text-sm font-medium">Código de empleado</span>
        <input
            name="employee_code"
            type="text"
            autocomplete="off"
            required
            class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg uppercase focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
        >
        @error('employee_code', $bag)
            <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
        @enderror
    </label>

    <label class="block">
        <span class="block text-sm font-medium">PIN</span>
        <input
            name="pin"
            type="password"
            inputmode="numeric"
            maxlength="6"
            autocomplete="off"
            required
            class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg tracking-widest focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
        >
        @error('pin', $bag)
            <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
        @enderror
    </label>
</div>