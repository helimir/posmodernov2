<?php

return [

    /*
    |--------------------------------------------------------------------------
    | El idioma de RESPALDO del catalogo
    |--------------------------------------------------------------------------
    |
    | El INGLES es la FUENTE del catalogo: es el copy que la aplicacion
    | escribia a pelo antes de que el catalogo existiera. Una clave sin
    | traducir en el idioma activo sale de aqui, y si tampoco esta, sale la
    | CLAVE (visible, nunca vacia).
    |
    | Y NO es el idioma por defecto de la instalacion (`app.locale`): son dos
    | cosas distintas. El idioma por defecto es el que se usa cuando el
    | usuario no ha elegido ninguno; el de respaldo es la FUENTE del
    | catalogo, y por eso no depende de quien entre.
    |
    */
    'fallback_locale' => env('I18N_FALLBACK_LOCALE', 'en'),

    /*
    |--------------------------------------------------------------------------
    | La CACHE del catalogo
    |--------------------------------------------------------------------------
    |
    | El catalogo se lee en cada pagina, y leer la base en cada peticion es
    | una tonteria. La cache se invalida cuando el catalogo se ESCRIBE (por
    | el servicio, que es la unica via de escritura), asi que el TTL es solo
    | la red de seguridad.
    |
    */
    'cache_ttl' => (int) env('I18N_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | La CACHE del NAVEGADOR, por area
    |--------------------------------------------------------------------------
    |
    | El catalogo viaja por areas (F3-25): el navegador pide un area y la
    | reutiliza. Este es el tiempo que la guarda el navegador, y con el
    | `ETag` que manda la respuesta, un area que no ha cambiado se resuelve
    | con un 304 (cero bytes de copy).
    |
    | Y NO ES UN DIA: el copy se corrige, y un texto viejo en pantalla es un
    | texto que nadie revisa. Una hora es lo que tarda en notarse un cambio
    | de copy, y es menos que el TTL del servidor.
    |
    */
    'bundle_max_age' => (int) env('I18N_BUNDLE_MAX_AGE', 3600),

    /*
    |--------------------------------------------------------------------------
    | El prefijo de las claves de cache
    |--------------------------------------------------------------------------
    */
    'cache_prefix' => 'i18n.catalogo.',

];
