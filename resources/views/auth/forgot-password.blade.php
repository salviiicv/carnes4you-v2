<x-layouts.app title="Recuperar contraseña">
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">¿Has olvidado tu contraseña?</h1>
        <p class="mt-1 text-sm text-neutral-600">
            Escribe tu email y te enviaremos un enlace para elegir una nueva.
        </p>

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
            @csrf

            <x-input name="email" label="Email" type="email" autocomplete="email" required autofocus />

            <x-button>Enviar el enlace</x-button>
        </form>

        <p class="mt-6 text-center text-sm text-neutral-600">
            <a href="{{ route('login') }}" class="font-medium text-red-700 hover:underline">Volver a entrar</a>
        </p>
    </div>
</x-layouts.app>