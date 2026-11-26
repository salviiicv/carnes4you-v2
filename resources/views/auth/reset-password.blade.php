<x-layouts.app title="Nueva contraseña">
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Elige una contraseña nueva</h1>

        <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
            @csrf

            <input type="hidden" name="token" value="{{ $token }}">

            <x-input name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
            <x-input name="password" label="Contraseña nueva" type="password" autocomplete="new-password" hint="Mínimo 10 caracteres, con letras y números." required autofocus />
            <x-input name="password_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required />

            <x-button>Guardar contraseña</x-button>
        </form>
    </div>
</x-layouts.app>