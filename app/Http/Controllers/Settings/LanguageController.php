<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\UserSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * El IDIOMA de la persona: un ajuste del PROPIO usuario, como la apariencia.
 *
 * REGLA que fija este controlador: *cambiar el idioma es cosa de la
 * PERSONA, no del negocio*, asi que no tiene permiso: un permiso de negocio
 * no protege el propio perfil, y un usuario sin rol tambien puede hablar en
 * su idioma.
 *
 * Y EL IDIOMA ES DATO, no un literal: el valor tiene que ser el SLUG de un
 * idioma del catalogo (`languages.slug`). Un idioma que no existe no se
 * acepta, porque un ajuste que no apunta a ningun sitio deja la pantalla en
 * el idioma por defecto sin que nadie lo sepa.
 *
 * Y RESPONDE CON JSON: la escritura sale por la API y la pagina se recarga,
 * que es el camino de la aplicacion (ver `ActiveStoreController`).
 */
class LanguageController extends Controller
{
    /**
     * Cambia el idioma de la persona.
     */
    public function update(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'language' => [
                'required',
                'string',
                'max:50',
                Rule::exists('languages', 'slug'),
            ],
        ]);

        $usuario = $request->user();
        $language = (string) $datos['language'];

        UserSetting::query()->updateOrCreate(
            ['user_id' => (int) $usuario->id],
            ['language' => $language]
        );

        return response()->json([
            'locale' => $language,
        ]);
    }
}
