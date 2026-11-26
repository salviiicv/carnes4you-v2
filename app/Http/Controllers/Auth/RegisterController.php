<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            // El email es único sin distinguir mayúsculas y también cuenta el de usuarios borrados,
            // igual que el índice de la base de datos
            'email' => [
                'required', 'string', 'email', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (User::withTrashed()->where('email', mb_strtolower(trim($value)))->exists()) {
                        $fail('Este email ya está registrado.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'terms' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
        ]);

        // El rol no viene del formulario: la base de datos lo deja siempre en "customer"
        $user = User::create([
            'name' => $data['name'],
            'surname' => $data['surname'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'terms_accepted_at' => now(),
            'marketing_opt_in_at' => $request->boolean('marketing') ? now() : null,
        ]);

        // Este evento hace que Laravel envíe el email de verificación
        event(new Registered($user));

        Auth::login($user);

        return redirect()->route('verification.notice');
    }
}