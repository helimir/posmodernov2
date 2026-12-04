/**
 * EL FIXTURE del escaner de literales de la interfaz (F3-13c, F3-25).
 *
 * Este fichero NO es codigo de la aplicacion: es la prueba de que el
 * escaner ESCUCHA. Sin el, un escaner roto (o que no escanea) pasaria en
 * verde y no probaria nada. Es el mismo patron que el fixture de claves
 * (`tests/Fixtures/TranslationKeyFixture.ts`) y el de literales de pais
 * (`tests/Fixtures/CountryLiteralFixture.php`).
 *
 * Trae las CUATRO formas de escribir copy que el escaner ve, y solo cuatro:
 *
 *  1. Un NODO DE TEXTO del JSX (`>Cart<`).
 *  2. Un literal en un ATRIBUTO de copy (`placeholder="..."`).
 *  3. Un literal pasado a una funcion `set...Error`.
 *  4. Un literal en una PROP DE COPY de un objeto de JavaScript (los titulos
 *     del menu y las etiquetas de una configuracion viven ahi, no en un
 *     atributo).
 *
 * Y TRAE ADEMAS lo que el escaner NO puede marcar: los atributos TECNICOS
 * (`className`, `type`, `id`, `href`, `value`, `data-*`, `role`, `method`,
 * `action`, `autoComplete`...) y los atributos del SVG. La regla es una lista
 * POSITIVA de props de copy, asi que lo tecnico no puede dar falsos
 * positivos: no se examina.
 *
 * Y TRAE, ADEMAS, los TRES LIMITES del escaner, que estan escritos en el
 * escaner y en su prueba:
 *
 *  - un TOKEN tecnico (`type: 'active'`, `method: 'GET'`): no es una prop de
 *    copy, y la lista es POSITIVA: no se examina.
 *  - un CONDICIONAL (`label: flag ? 'Uno' : 'Dos'`): NO se juzga. Distinguir
 *    un literal de copy de un token tecnico dentro de un condicional es
 *    adivinar, y adivinar en un escaner es peor que no mirar.
 *  - una RESOLUCION del catalogo (`label: t('...')`) y una VARIABLE
 *    (`label: variable`): no son copy a pelo. El copy sale del catalogo, y
 *    una variable no se puede juzgar.
 */

/**
 * El SETTER del error: la familia del repositorio (`setChargeError`,
 * `setFiscalError`, `setVoidError`...) vive en las pantallas, y un literal
 * que se le pasa es copy escrito en el codigo.
 */
function setFixtureError(mensaje: string): void {
    void mensaje;
}

/**
 * El TRADUCTOR del fixture: la resolucion del catalogo. Un literal que se le
 * pasa es la CLAVE que se pide al catalogo, no copy a pelo.
 */
function t(clave: string): string {
    return clave;
}

/**
 * La CONFIGURACION del fixture: los titulos del menu viven en un objeto, no
 * en un atributo.
 */
const fixtureMenu = [
    {
        title: 'Fixture title',
        url: '/fixture',
    },
];

/**
 * El COPY de una EXPRESION: un literal en una prop de copy de un objeto de
 * JavaScript. La lista de props de copy es la MISMA que la de los atributos
 * (POSITIVA), y aqui la prop es `message`: no es un atributo del JSX, es una
 * propiedad de un objeto.
 */
const fixtureOpciones = [
    {
        message: 'Fixture message',
        value: 'fixture',
    },
];

/**
 * La BANDERA del fixture: el condicional necesita algo que condicione.
 */
const fixtureActivo = true;

/**
 * La ETIQUETA del fixture: el valor de una prop puede ser una VARIABLE, y una
 * variable no se puede juzgar.
 */
const fixtureEtiqueta = 'Fixture variable';

/**
 * Los LIMITES del escaner, que estan escritos en el escaner y en su prueba.
 */
const fixtureLimites = [
    // Un TOKEN tecnico: `type` y `method` no son props de copy.
    { type: 'active', method: 'GET' },
    // Un CONDICIONAL: NO se juzga (adivinar es peor que no mirar).
    { label: fixtureActivo ? 'Fixture uno' : 'Fixture dos' },
    // Una RESOLUCION del catalogo: no es copy a pelo.
    { label: t('common.label') },
    // Una VARIABLE: no se puede juzgar.
    { label: fixtureEtiqueta },
];

/**
 * La pantalla del fixture.
 */
export function InterfaceCopyFixture() {
    return (
        <div className="p-4">
            {/* (1) Un NODO DE TEXTO del JSX. */}
            <span>Fixture text</span>

            {/* (2) Un literal en un ATRIBUTO de copy. */}
            <input placeholder="Fixture placeholder" />

            {/* (3) Un literal pasado a una funcion `set...Error`. */}
            <button type="button" onClick={() => setFixtureError('Fixture error')}>
                Fixture action
            </button>

            {/* (4) Un literal en una PROP DE COPY de un objeto de CONFIGURACION. */}
            <a href={fixtureMenu[0].url}>{fixtureMenu[0].title}</a>

            {/* (4b) Y el MISMO caso en una prop que NO es un atributo del JSX. */}
            <span>{fixtureOpciones[0].message}</span>

            {/* Lo TECNICO: el escaner no lo examina, y por eso no lo marca. */}
            <form id="fixture" method="post" action="/fixture" data-testid="fixture">
                <input name="fixture" value="fixture" autoComplete="off" role="textbox" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                    <path d="M4 4h16v16H4z" />
                </svg>
            </form>

            {/* Los LIMITES: el escaner los trae, y NO los marca. */}
            <span>{fixtureLimites[0].type}</span>
            <span>{fixtureLimites[1].label}</span>
            <span>{fixtureLimites[2].label}</span>
            <span>{fixtureLimites[3].label}</span>
        </div>
    );
}
