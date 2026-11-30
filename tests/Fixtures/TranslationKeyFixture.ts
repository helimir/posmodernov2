/**
 * EL FIXTURE del escaner de claves del catalogo de la i18n (F3-13a).
 *
 * Este fichero NO es codigo de la aplicacion: es la prueba de que el
 * escaner ESCUCHA. Sin el, un escaner roto (o que no escanea) pasaria en
 * verde y no probaria nada. Es el mismo patron que el fixture de literales
 * de pais (`tests/Fixtures/CountryLiteralFixture.php`).
 *
 * Trae las DOS cosas que hay que demostrar:
 *
 *  1. UNA CLAVE QUE NO ESTA EN EL CATALOGO: la llamada `t('...')` de mas
 *     abajo. El escaner tiene que verla y tiene que decir que el catalogo no
 *     la tiene (si no, la pantalla enseñaria la clave en crudo).
 *  2. UN CATALOGO CON UNA CLAVE MUERTA: el objeto de mas abajo declara una
 *     clave que nadie pide. El escaner tiene que decir que esa clave esta
 *     sembrada y que nadie la usa (si no, el copy muerto se acumula en
 *     silencio).
 *
 * Y EL TRADUCTOR ES LOCAL A PROPOSITO: el escaner mira LITERALES, no resuelve
 * nombres, y un `t` declarado aqui no cambia lo que ve.
 */
const t = (clave: string): string => clave;

/**
 * El CATALOGO del fixture: una clave sembrada que nadie pide.
 */
export const catalogoDelFixture = {
    'prueba.clave.muerta': ['Dead key', 'Clave muerta'],
};

/**
 * La llamada con una clave que NO esta en el catalogo.
 */
export function llamadaDelFixture(): string {
    return t('prueba.clave.ausente');
}
