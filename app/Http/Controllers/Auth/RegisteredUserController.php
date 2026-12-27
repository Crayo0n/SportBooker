<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Roles;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $parts = preg_split('/\s+/', trim($request->name), 2);
        $rol = Roles::firstOrCreate(
            ['nombre' => 'ClienteOcasional'],
            ['descripcion' => 'Cliente verificado para reservas puntuales.']
        );

        $user = User::create([
            'role_id' => $rol->id,
            'nombre' => $parts[0],
            'apellido' => $parts[1] ?? '',
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone_number' => $request->input('phone_number', '0000000000'),
            'status' => 'Aprobado',
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
