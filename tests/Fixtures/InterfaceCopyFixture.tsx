/**
 * EL FIXTURE del escaner de literales de la interfaz (F3-13c).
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
 *  4. Un literal en la propiedad `title` de un objeto de CONFIGURACION.
 *
 * Y TRAE ADEMAS lo que el escaner NO puede marcar: los atributos TECNICOS
 * (`className`, `type`, `id`, `href`, `value`, `data-*`, `role`, `method`,
 * `action`, `autoComplete`...) y los atributos del SVG. La regla es una lista
 * POSITIVA de atributos de copy, asi que lo tecnico no puede dar falsos
 * positivos: no se examina.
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

            {/* (4) Un literal en la propiedad `title` de un objeto de CONFIGURACION. */}
            <a href={fixtureMenu[0].url}>{fixtureMenu[0].title}</a>

            {/* Lo TECNICO: el escaner no lo examina, y por eso no lo marca. */}
            <form id="fixture" method="post" action="/fixture" data-testid="fixture">
                <input name="fixture" value="fixture" autoComplete="off" role="textbox" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                    <path d="M4 4h16v16H4z" />
                </svg>
            </form>
        </div>
    );
}
