/**
 * EL FIXTURE del escaner del menu (F3-43).
 *
 * Este fichero NO es codigo de la aplicacion: es la prueba de que el
 * escaner ESCUCHA. Sin el, un escaner roto (o que no escanea) pasaria en
 * verde y no probaria nada. Es el mismo patron que el fixture de literales
 * (`tests/Fixtures/InterfaceCopyFixture.tsx`) y el de claves
 * (`tests/Fixtures/TranslationKeyFixture.ts`).
 *
 * Y TRAE EL DEFECTO: la entrada escribe la URL A MANO (`/ventas`) en vez del
 * NOMBRE de su ruta (`route('ventas.index')`), que es lo que el menu real
 * hace.
 */

/**
 * El TRADUCTOR del fixture: la resolucion del catalogo.
 */
function t(clave: string): string {
    return clave;
}

/**
 * El MENU del fixture: una entrada con la URL escrita a mano.
 */
export function MenuFixture() {
    const mainNavItems = [
        {
            title: t('common.sales'),
            url: '/ventas',
            icon: 'Receipt',
            permission: 'sales.read',
        },
    ];

    return <div>{mainNavItems.length}</div>;
}
