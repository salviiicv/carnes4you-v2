<x-filament-panels::page>
    <div class="space-y-4">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Consulta las existencias de cada producto por establecimiento
            y configura los umbrales de stock bajo. Las cantidades se
            actualizan mediante los movimientos de inventario.
        </p>

        {{ $this->table }}
    </div>
</x-filament-panels::page>