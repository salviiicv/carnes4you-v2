<?php

namespace App\Filament\Resources\ProductBatches\Pages;

use App\Filament\Resources\ProductBatches\ProductBatchResource;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\StockService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ManageProductBatches extends ManageRecords
{
    protected static string $resource = ProductBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Recibir mercancía')
                ->modalHeading('Recepción de mercancía')
                ->modalSubmitActionLabel('Registrar entrada')
                ->createAnother(false)
                ->successNotificationTitle('Lote recibido correctamente')
                ->using(function (array $data): ProductBatch {
                    $store = Store::query()
                        ->where('is_active', true)
                        ->find($data['store_id']);

                    $product = Product::query()
                        ->where('is_active', true)
                        ->find($data['product_id']);

                    $supplier = Supplier::query()
                        ->where('is_active', true)
                        ->find($data['supplier_id']);

                    if (! $store || ! $product || ! $supplier) {
                        throw ValidationException::withMessages([
                            'product_id' => 'La tienda, el producto y el proveedor deben estar activos.',
                        ]);
                    }

                    $quantity = (string) $data['quantity_received'];

                    if (
                        $product->unit_type->value === 'unit'
                        && (float) $quantity !== floor((float) $quantity)
                    ) {
                        throw ValidationException::withMessages([
                            'quantity_received' => 'Los productos vendidos por unidades deben recibirse en cantidades enteras.',
                        ]);
                    }

                    return app(StockService::class)->receiveBatch(
                        storeId: $store->id,
                        productId: $product->id,
                        supplierId: $supplier->id,
                        batchCode: trim($data['batch_code']),
                        quantity: $quantity,
                        userId: (int) Auth::id(),
                        receivedAt: $data['received_at'],
                        expiresAt: $data['expires_at'] ?? null,
                        origin: $data['origin'] ?? null,
                        costPrice: isset($data['cost_price'])
                            ? (string) $data['cost_price']
                            : null,
                    );
                }),
        ];
    }
}
