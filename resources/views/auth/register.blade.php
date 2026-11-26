<x-layouts.app title="Crear cuenta">
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Crear cuenta</h1>
        <p class="mt-1 text-sm text-neutral-600">Necesitas una cuenta con el email verificado para hacer pedidos.</p>

        <form method="POST" action="{{ url('/registro') }}" class="mt-6 space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <x-input name="name" label="Nombre" autocomplete="given-name" required autofocus />
                <x-input name="surname" label="Apellidos" autocomplete="family-name" required />
            </div>

            <x-input name="email" label="Email" type="email" autocomplete="email" required />
            <x-input name="phone" label="Teléfono (opcional)" type="tel" autocomplete="tel" />
            <x-input name="password" label="Contraseña" type="password" autocomplete="new-password" hint="Mínimo 10 caracteres, con letras y números." required />
            <x-input name="password_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required />

            <x-checkbox name="terms" required>
                He leído y acepto los términos y la política de privacidad.
            </x-checkbox>

            <x-checkbox name="marketing">
                Quiero recibir ofertas y novedades por email (opcional).
            </x-checkbox>

            <x-button>Crear cuenta</x-button>
        </form>

        <p class="mt-6 text-center text-sm text-neutral-600">
            ¿Ya tienes cuenta?
            <a href="{{ route('login') }}" class="font-medium text-red-700 hover:underline">Entra aquí</a>
        </p>
    </div>
</x-layouts.app>