<x-layouts.tpv title="Nueva venta" :terminal="$terminal">
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-xl font-bold">Nueva venta</h1>
        <a href="{{ route('tpv') }}" class="text-sm text-red-700 hover:underline">← Volver al inicio</a>
    </div>

    @livewire(\App\Livewire\Tpv\Sale::class)
</x-layouts.tpv>