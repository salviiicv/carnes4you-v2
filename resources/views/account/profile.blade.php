<x-layouts.app title="Mis datos">
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('account') }}" class="text-sm text-red-700 hover:underline">← Mi cuenta</a>
        <h1 class="mt-2 text-2xl font-bold">Mis datos</h1>

        <form method="POST" action="{{ url('/mi-cuenta/datos') }}" class="mt-6 space-y-4 rounded-lg border border-neutral-200 bg-white p-6">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <x-input name="name" label="Nombre" :value="auth()->user()->name" autocomplete="given-name" required />
                <x-input name="surname" label="Apellidos" :value="auth()->user()->surname" autocomplete="family-name" required />
            </div>

            <x-input name="email" label="Email" type="email" :value="auth()->user()->email" disabled hint="Para cambiar tu email, contacta con la tienda." />
            <x-input name="phone" label="Teléfono" type="tel" :value="auth()->user()->phone" autocomplete="tel" />

            <x-checkbox name="marketing" :checked="auth()->user()->marketing_opt_in_at !== null">
                Quiero recibir ofertas y novedades por email.
            </x-checkbox>

            <x-button class="sm:w-auto">Guardar cambios</x-button>
        </form>

        <h2 class="mt-10 text-xl font-bold">Cambiar contraseña</h2>

        <form method="POST" action="{{ url('/mi-cuenta/contrasena') }}" class="mt-4 space-y-4 rounded-lg border border-neutral-200 bg-white p-6">
            @csrf
            @method('PUT')

            <x-input name="current-password" label="Contraseña actual" type="password" autocomplete="current-password" required />
            <x-input name="password" label="Contraseña nueva" type="password" autocomplete="new-password" hint="Mínimo 10 carácteres, con letras y números." required />
            <x-input name="password_confirmation" label="Repite la contraseña nueva" type="password" autocomplete="new-password" required />
            
            <x-button class="sm:w-auto">Cambiar contraseña</x-button>
        </form>
    </div>
</x-layouts.app>