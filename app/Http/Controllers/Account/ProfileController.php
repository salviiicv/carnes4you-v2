<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Redirect;

class ProfileController extends Controller
{
    public function edit(): View
    {
        return view('account.profile');
    }

    // Datos personales y marketing. El email no se cambia desde aquí.
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'marketing' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        $user->fill([
            'name' => $data['name'],
            'surname' => $data['surname'],
            'phone' => $data['phone'] ?? null,
        ]);

        // Si ya había aceptado, se conserva la fecha original; si lo desmarca, se borra
        $user->marketing_opt_in_at = $request->boolean('marketing')
            ? ($user->marketing_opt_in_at ?? now())
            : null;

        $user->save();

        return back()->with('status', 'Tus datos se han guardado.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],        
        ]);

        // El modelo convierte la contraseña en hash al asignarla (cast "hashed")
        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Tu contraseña se ha cambiado.');
    }
}