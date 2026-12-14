<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\CartService;
use App\Services\DiscountService;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\StockService;
use App\Support\Price;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    private const DISCOUNT_SESSION_KEY = 'checkout_discount';

    public function __construct(
        private CartService $carts,
        private PricingService $pricing,
        private DiscountService $discounts,
        private OrderService $orders,
    ) {
    }

    // Resumen previo al pedido
    public function show(Request $request): View|RedirectResponse
    {
        $cart = $this->carts->activeFor($request->user());
        $summary = $this->carts->summary($cart);

        if (count($summary['lines']) === 0) {
            return redirect()->route('cart');
        }

        if ($summary['has_unavailable']) {
            return redirect()->route('cart')
                ->withErrors(['cart' => 'Quita del carrito los productos que ya no están disponibles para poder hacer el pedido.']);
        }

        // Descuento guardado en la sesión: se vuelve a comprobar cada vez
        $discount = null;
        $discountError = null;
        $code = $request->session()->get(self::DISCOUNT_SESSION_KEY);

        if ($code !== null) {
            try {
                $baseTotal = $this->pricing->quote($summary['lines'], null)['total'];
                $discount = $this->discounts->find($code, $baseTotal);
            } catch (ValidationException $e) {
                $request->session()->forget(self::DISCOUNT_SESSION_KEY);
                $discountError = $e->errors()['discount_code'][0] ?? 'Ese código no se puede usar.';
            }
        }

        $stores = Store::where('is_active', true)
            ->orderBy('name')
            ->get();

        $requiredUnits = [];

        foreach ($summary['lines'] as $line) {
            $productId = $line['product']->id;

            $requiredUnits[$productId] = ($requiredUnits[$productId] ?? 0)
                + Price::toUnits((string) $line['item']->quantity, 3);
        }

        $stock = app(StockService::class);
        $storeAvailability = [];

        foreach ($stores as $store) {
            $storeAvailability[$store->id] = true;

            foreach ($requiredUnits as $productId => $required) {
                $available = Price::toUnits(
                    $stock->availableQuantity($store->id, $productId),
                    3,
                );

                if ($available < $required) {
                    $storeAvailability[$store->id] = false;

                    break;
                }
            }
        }

        $quote = $this->pricing->quote($summary['lines'], $discount);

        $requiresFullInvoice = $quote['total'] > InvoiceService::SIMPLIFIED_LIMIT_CENTS;

        return view('checkout.show', [
            'quote' => $quote,
            'requiresFullInvoice' => $requiresFullInvoice,
            'discount' => $discount,
            'discountError' => $discountError,
            'stores' => $stores,
            'storeAvailability' => $storeAvailability,
        ]);
    }

    public function applyDiscount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'discount_code' => ['required', 'string', 'max:50'],
        ]);

        $cart = $this->carts->activeFor($request->user());
        $summary = $this->carts->summary($cart);
        $baseTotal = $this->pricing->quote($summary['lines'], null)['total'];

        // Si no es válido, lanza el error y se muestra en el formulario
        $discount = $this->discounts->find($data['discount_code'], $baseTotal);

        $request->session()->put(self::DISCOUNT_SESSION_KEY, $discount->code);

        return redirect()->route('checkout')->with('status', 'Código aplicado.');
    }

    public function removeDiscount(Request $request): RedirectResponse
    {
        $request->session()->forget(self::DISCOUNT_SESSION_KEY);

        return redirect()->route('checkout');
    }

    // Crea el pedido
    public function place(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'full_invoice' => ['nullable', 'boolean'],
            'invoice_customer' => ['nullable', 'array'],
        ]);

        $customer = $request->boolean('full_invoice')
            ? ($data['invoice_customer'] ?? [])
            : null;

        $order = $this->orders->place(
            $request->user(),
            (int) $data['store_id'],
            $request->session()->get(self::DISCOUNT_SESSION_KEY),
            $data['notes'] ?? null,
            $customer,
        );

        $request->session()->forget(self::DISCOUNT_SESSION_KEY);

        return redirect()->route('orders.show', $order->order_number)
            ->with('status', 'Pedido creado.');
    }
}