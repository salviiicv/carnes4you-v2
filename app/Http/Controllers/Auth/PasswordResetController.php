<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    // Formulario "he olvidado mi contraseña"
    public function requestForm(): View
    {
        return view('auth.forgot-password');
    }

    // Envía el enlace por email
    public function sendLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink([
            'email' => mb_strtolower(trim($request->input('email'))),
        ]);

        // Siempre la misma respuesta, exista o no el email, para no revelar qué correos están registrados
        return back()->with('status', 'Si ese email está registrado, te hemos enviado un enlace para restablecer la contraseña.');
    }

    // Pantalla a la que llega el cliente desde el email
    public function resetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    // Guarda la contraseña nueva
    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ]);

        $status = Password::reset(
            [
                'email' => mb_strtolower(trim($request->input('email'))),
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $request->input('token'),
            ],
            function (User $user, string $password) {
                // El modelo convierte la contraseña en hash al asignarla (cast "hashed").
                // El remember_token nuevo cierra las sesiones "recordadas" en otros equipos.
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PasswordReset) {
            return redirect()->route('login')->with('status', 'Contraseña actualizada. Ya puedes entrar.');
        }

        throw ValidationException::withMessages([
            'email' => __($status),
        ]);
    }
}