<?php

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\TpvCashController;
use App\Http\Controllers\TpvController;
use App\Http\Controllers\TpvInvoiceController;
use App\Http\Controllers\TpvOrderController;
use App\Http\Controllers\TpvSalesController;
use App\Http\Middleware\EnsureTpvDevice;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Aviso de Stripe. No lleva la protección contra falsificación de formularios (no viene de un
// navegador): se protege comprobando la firma que Stripe incluye en cada aviso.
Route::post('/stripe/webhook', StripeWebhookController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('stripe.webhook');

// TPV (terminal punto de venta). Cada terminal solo funciona desde su equipo registrado.
Route::prefix('tpv')->group(function () {
    Route::get('/activar', [TpvController::class, 'activateForm'])->name('tpv.activate');
    Route::post('/activar', [TpvController::class, 'activate'])->middleware('throttle:5,1');

    Route::middleware(EnsureTpvDevice::class)->group(function () {
        Route::get('/', [TpvController::class, 'home'])->name('tpv');

        // Venta de mostrador, ticket y listado de ventas
        Route::get('/venta', [TpvController::class, 'sale'])->name('tpv.sale');
        Route::get('/venta/{number}/ticket', [TpvController::class, 'ticket'])
            ->where('number', 'C4Y-\d{4}-\d{6}')
            ->name('tpv.sale.ticket');
        Route::get('/ventas', [TpvSalesController::class, 'index'])->name('tpv.sales');

        // Descarga de facturas simplificadas.
        Route::get('/facturas/{invoice}/descargar', [TpvInvoiceController::class, 'download'])
            ->whereNumber('invoice')
            ->middleware('throttle:30,1')
            ->name('tpv.invoices.download');

        // Descarga de facturas mediante código y PIN del empleado.
        Route::post('/facturas/{invoice}/descargar', [TpvInvoiceController::class, 'downloadAuthenticated'])
            ->whereNumber('invoice')
            ->middleware('throttle:20,1')
            ->name('tpv.invoices.download-authenticated');

        // Pedidos online de la tienda: cada acción pide el código y el PIN del empleado
        Route::get('/pedidos', [TpvOrderController::class, 'index'])->name('tpv.orders');
        Route::post('/pedidos/{number}', [TpvOrderController::class, 'update'])
            ->middleware('throttle:20,1')
            ->where('number', 'C4Y-\d{4}-\d{6}')
            ->name('tpv.orders.update');

        // Caja: cada operación pide el código y el PIN del empleado
        Route::post('/caja/abrir', [TpvCashController::class, 'open'])
            ->middleware('throttle:20,1')
            ->name('tpv.cash.open');
        Route::post('/caja/movimiento', [TpvCashController::class, 'movement'])
            ->middleware('throttle:20,1')
            ->name('tpv.cash.movement');
        Route::post('/caja/cerrar', [TpvCashController::class, 'close'])
            ->middleware('throttle:20,1')
            ->name('tpv.cash.close');
        Route::get('/caja/{session}/resumen', [TpvCashController::class, 'summary'])
            ->whereNumber('session')
            ->name('tpv.cash.summary');
    });
});

// Catálogo público
Route::get('/productos', [CatalogController::class, 'index'])->name('catalog');
Route::get('/categoria/{slug}', [CatalogController::class, 'category'])->name('catalog.category');
Route::get('/producto/{slug}', [CatalogController::class, 'show'])->name('product');

// Solo para quien no ha iniciado sesión
Route::middleware('guest')->group(function () {
    Route::get('/registro', [RegisterController::class, 'create'])->name('register');
    Route::post('/registro', [RegisterController::class, 'store'])->middleware('throttle:6,1');

    Route::get('/entrar', [LoginController::class, 'create'])->name('login');
    Route::post('/entrar', [LoginController::class, 'store'])->middleware('throttle:6,1');

    // Recuperar contraseña. Los nombres (password.*) son los que usa Laravel
    // para construir el enlace del email.
    Route::get('/recuperar', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/recuperar', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/restablecer/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/restablecer', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

// Solo para quien ha iniciado sesión
Route::middleware('auth')->group(function () {
    Route::post('/salir', [LoginController::class, 'destroy'])->name('logout');

    // Verificación de email. Los nombres de ruta (verification.*) son los que usa Laravel
    // para construir el enlace del email y para redirigir a quien aún no ha verificado.
    Route::get('/email/verificar', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verificar/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('verification.verify');

    Route::post('/email/verificacion', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // Carrito: hace falta cuenta, pero no el email verificado (eso se pide al hacer el pedido)
    Route::get('/carrito', [CartController::class, 'show'])->name('cart');
    Route::post('/carrito', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/carrito/{item}', [CartController::class, 'update'])->whereNumber('item')->name('cart.update');
    Route::delete('/carrito/{item}', [CartController::class, 'destroy'])->whereNumber('item')->name('cart.destroy');

    // Solo con el email verificado
    Route::middleware('verified')->group(function () {
        // Hacer el pedido
        Route::get('/pedido', [CheckoutController::class, 'show'])->name('checkout');
        Route::post('/pedido/descuento', [CheckoutController::class, 'applyDiscount'])
            ->middleware('throttle:10,1')
            ->name('checkout.discount');
        Route::delete('/pedido/descuento', [CheckoutController::class, 'removeDiscount'])->name('checkout.discount.remove');
        Route::post('/pedido', [CheckoutController::class, 'place'])
            ->middleware('throttle:10,1')
            ->name('checkout.place');

        // Mi cuenta
        Route::view('/mi-cuenta', 'account.show')->name('account');

        Route::get('/mi-cuenta/datos', [ProfileController::class, 'edit'])->name('account.profile');
        Route::put('/mi-cuenta/datos', [ProfileController::class, 'update']);
        Route::put('/mi-cuenta/contrasena', [ProfileController::class, 'updatePassword'])
            ->middleware('throttle:6,1');

        // Descarga de facturas de usuarios autorizados
        Route::get('/facturas/{invoice}/descargar', [InvoiceController::class, 'download'])
            ->whereNumber('invoice')
            ->middleware('throttle:30,1')
            ->name('invoices.download');
        // Mis pedidos
        Route::get('/mi-cuenta/pedidos', [OrderController::class, 'index'])->name('orders');
        Route::get('/mi-cuenta/pedidos/{number}', [OrderController::class, 'show'])
            ->where('number', 'C4Y-\d{4}-\d{6}')
            ->name('orders.show');
        Route::post('/mi-cuenta/pedidos/{number}/pagar', [OrderController::class, 'pay'])
            ->middleware('throttle:10,1')
            ->where('number', 'C4Y-\d{4}-\d{6}')
            ->name('orders.pay');
        Route::post('/mi-cuenta/pedidos/{number}/cancelar', [OrderController::class, 'cancel'])
            ->where('number', 'C4Y-\d{4}-\d{6}')
            ->name('orders.cancel');
    });
});