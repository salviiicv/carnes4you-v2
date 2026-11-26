<x-layouts.app title="Entrar">
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Entrar</h1>

        <form method="POST" action="{{ url('/entrar') }}" class="mt-6 space-y-4">
            @csrf

            <x-input name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-input name="password" label="Contraseña" type="password" autocomplete="current-password" required />

            <div class="flex items-center justify-between">
                <x-checkbox name="remember">Mantener la sesión iniciada</x-checkbox>
                <a href="{{ route('password.request') }}" class="text-sm text-red-700 hover:underline">¿Olvidaste tu contraseña?</a>
            </div>
            

            <x-button>Entrar</x-button>
        </form>

        <p class="mt-6 text-center text-sm text-neutral-600">
            ¿No tienes cuenta?
            <a href="{{ route('register') }}" class="font-medium text-red-700 hover:underline">Créala aquí</a>
        </p>
    </div>
</x-layouts.app>