<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Show the password reset page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        if ($status == Password::PasswordReset) {
            return to_route('login')->with('status', $this->mensaje($status));
        }

        throw ValidationException::withMessages([
            'email' => [$this->mensaje($status)],
        ]);
    }

    /**
     * El MENSAJE del broker de contrasenas, traducido del catalogo.
     *
     * REGLA que fija este metodo: *el estado del broker es un CODIGO, y el
     * texto es del catalogo*. Antes el `__($status)` devolvia la clave en
     * crudo (`password.reset`), porque no hay ficheros de los que partir: el
     * codigo se traduce contra el catalogo de la base.
     *
     * Y CADA RAMA PIDE SU CLAVE CON SU LITERAL: una clave guardada en un
     * mapa y pasada por variable escapa del escaner de claves (que solo ve
     * los literales), y una clave que escapa del escaner es una clave que
     * nadie comprueba.
     */
    private function mensaje(string $status): string
    {
        return match ($status) {
            Password::PASSWORD_RESET => app(TranslationCatalog::class)->trans('auth.password_reset'),
            Password::INVALID_TOKEN => app(TranslationCatalog::class)->trans('auth.password_token'),
            Password::INVALID_USER => app(TranslationCatalog::class)->trans('auth.password_user'),
            Password::RESET_THROTTLED => app(TranslationCatalog::class)->trans('auth.password_throttled'),
            default => app(TranslationCatalog::class)->trans('auth.password_failed'),
        };
    }
}
