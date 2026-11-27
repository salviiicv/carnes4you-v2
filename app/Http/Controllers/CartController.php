<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CartService;
use App\Support\Price;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private CartService $carts)
    {
    }

    public function show(Request $request): View
    {
        $cart = $this->carts->activeFor($request->user());

        return view('cart.show', [
            'summary' => $this->carts->summary($cart),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'string', 'max:20'],
            'preparation_type_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        // Solo se pueden añadir productos visibles; si no, 404
        $product = Product::visible()->with('preparationTypes')->findOrFail($data['product_id']);

        $quantity = $this->validQuantity($product, $data['quantity']);

        $preparationId = isset($data['preparation_type_id']) ? (int) $data['preparation_type_id'] : null;

        if ($preparationId !== null
            && ! $product->preparationTypes->where('is_active', true)->contains('id', $preparationId)) {
            throw ValidationException::withMessages([
                'preparation_type_id' => 'Esa preparación no está disponible para este producto.',
            ]);
        }

        $notes = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;

        $this->carts->add($request->user(), $product, $quantity, $preparationId, $notes);

        return back()->with('status', 'Producto añadido al carrito.');
    }

    // Cambia la cantidad de una línea
    public function update(Request $request, int $item): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'string', 'max:20'],
        ]);

        $cart = $this->carts->activeFor($request->user());
        $line = $cart->items()->with(['product' => fn ($query) => $query->withTrashed()])->findOrFail($item);

        $product = Product::visible()->find($line->product_id);

        if ($product === null) {
            throw ValidationException::withMessages([
                'quantity' => 'Este producto ya no está disponible. Quítalo del carrito.',
            ]);
        }

        $line->update(['quantity' => $this->validQuantity($product, $data['quantity'])]);

        return back()->with('status', 'Cantidad actualizada.');
    }

    public function destroy(Request $request, int $item): RedirectResponse
    {
        $cart = $this->carts->activeFor($request->user());

        $cart->items()->findOrFail($item)->delete();

        return back()->with('status', 'Producto quitado del carrito.');
    }

    // Lee la cantidad escrita por el cliente y comprueba mínimo y salto del producto
    private function validQuantity(Product $product, string $input): string
    {
        $quantity = Price::parseQuantity($input);

        if ($quantity === null || ! Price::isValidQuantity($product, $quantity)) {
            $min = Price::quantityLabel((string) $product->min_quantity, $product->unit_type);
            $step = Price::quantityLabel((string) $product->step_quantity, $product->unit_type);

            throw ValidationException::withMessages([
                'quantity' => "Elige una cantidad desde {$min}, de {$step} en {$step}.",
            ]);
        }

        return $quantity;
    }
}