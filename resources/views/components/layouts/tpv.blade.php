@props(['title' => null, 'terminal' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title . ' · ' : '' }}TPV carnes4you</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-neutral-100 text-neutral-900 antialiased print:bg-white">

    <header class="bg-neutral-900 text-white print:hidden">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
            <span class="text-lg font-bold">carnes4you <span class="font-normal text-red-400">TPV</span></span>

            @if ($terminal)
                <span class="text-sm text-neutral-300">
                    {{ $terminal->store->name }} · {{ $terminal->name }}
                </span>
            @endif
        </div>
    </header>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 print:max-w-none print:p-0">
        @if (session('status'))
            <div class="mb-6 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-green-800 print:hidden">
                {{ session('status') }}
            </div>
        @endif

        {{ $slot }}
    </main>

</body>
</html>