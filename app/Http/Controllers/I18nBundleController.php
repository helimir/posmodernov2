<?php

namespace App\Http\Controllers;

use App\Support\I18n\TranslationCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * F3-25 — el PAQUETE del catalogo de un AREA.
 *
 * REGLA que fija este controlador: *el catalogo viaja por areas, y cada area
 * es un recurso con CACHE*. El navegador pide el area una vez y la
 * reutiliza, de modo que la segunda visita a una pantalla no paga el copy
 * otra vez.
 *
 * Y EL PORQUE DE UN RECURSO APARTE: el catalogo entero viajaba en la prop
 * compartida de Inertia, y por eso viajaba en CADA pagina (medido: el 88 %
 * del peso con gzip de la pagina del mostrador era copy). Con el area por
 * recurso, la prop compartida lleva solo `common.*` y el resto se pide una
 * vez.
 *
 * Y POR QUE ES UNA PUERTA PUBLICA: el copy es COPY, no un dato de negocio.
 * La pantalla del acceso lo necesita (y no hay sesion todavia), y el mismo
 * texto viaja en la prop compartida de la pagina del acceso. Lo que NO es
 * publico es el dato de negocio, y ese no sale de aqui.
 */
class I18nBundleController extends Controller
{
    public function __construct(
        private readonly TranslationCatalog $catalogo,
    ) {}

    /**
     * El PAQUETE de un area, en el idioma pedido.
     *
     * Y LO QUE NO SE SIRVE: un idioma que no esta en el catalogo de idiomas
     * y un area que no existe son un 404, y no un paquete vacio: un paquete
     * vacio es un copy que no se ve, y el copy que no se ve es un 404
     * disfrazado.
     */
    public function show(Request $request, string $locale, string $area): Response
    {
        if (! $this->catalogo->tieneLocale($locale)) {
            abort(404);
        }

        if (! in_array($area, $this->catalogo->areas($locale), true)) {
            abort(404);
        }

        $bundle = $this->catalogo->bundle($locale, $area);

        // El JSON lleva los ACENTOS: `JSON_UNESCAPED_UNICODE` los deja como
        // son, y un catalogo con los acentos escapados pesa mas y se lee
        // peor en cualquier herramienta que lo mire.
        $json = json_encode($bundle, JSON_UNESCAPED_UNICODE);

        $respuesta = response($json, 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age='.(int) config('i18n.bundle_max_age'),
        ]);

        // El ETag es el HUELLO del contenido: con el mismo `If-None-Match`, el
        // servidor responde 304 y no manda un solo byte del catalogo.
        $respuesta->setEtag(hash('xxh128', (string) $json));

        $respuesta->isNotModified($request);

        return $respuesta;
    }
}
