@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title . ' · ' : '' }}carnes4you</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-neutral-50 text-neutral-900 antialiased">

    <header class="border-b border-neutral-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4">
            <div class="flex items-center gap-6">
                <a href="{{ route('home') }}" class="text-xl font-bold text-red-700">carnes4you</a>
                <a href="{{ route('catalog') }}" class="text-sm hover:text-red-700">Productos</a>
            </div>

            <nav class="flex items-center gap-4 text-sm">
                @auth
                    @php
                        $cartLines = app(\App\Services\CartService::class)->lineCount(auth()->user());
                    @endphp

                    <a href="{{ route('cart') }}" class="hover:text-red-700">
                        Carrito
                        @if ($cartLines > 0)
                            <span class="ml-1 rounded-full bg-red-700 px-2 py-0.5 text-xs font-medium text-white">{{ $cartLines }}</span>
                        @endif
                    </a>

                    <a href="{{ route('account') }}" class="hover:text-red-700">Mi cuenta</a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="hover:text-red-700">Salir</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="hover:text-red-700">Entrar</a>
                    <a href="{{ route('register') }}" class="rounded-md bg-red-700 px-3 py-1.5 font-medium text-white hover:bg-red-800">Crear cuenta</a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                {{ session('status') }}
            </div>
        @endif

        {{ $slot }}
    </main>

    <footer class="border-t border-neutral-200 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-4 text-sm text-neutral-500">
            © {{ date('Y') }} carnes4you
        </div>
    </footer>

</body>
</html>