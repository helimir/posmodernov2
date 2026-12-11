/**
 * El ESTADO del dia de caja: los TRES estados de la misma pantalla.
 *
 * REGLA que fija este fichero: *la caja tiene DOS estados y el dia tiene
 * TRES*. El tercero no es un estado de la caja: es la AUSENCIA de la caja.
 *
 * Y ESO ES LO QUE ROMPIA EL MOSTRADOR: un dia que NUNCA se abrio y un dia que
 * YA se cerro enseñaban lo mismo, y el enlace llevaba a la pantalla del dia,
 * donde en el primer caso se puede abrir y en el segundo NO (reabrir es
 * `cash_day.reopen`, y es otro permiso). Un aviso que promete una accion que
 * no se puede hacer es una trampa.
 *
 * Y EL ESTADO LO DICE EL SERVIDOR (el dominio, `CashDayState`): la pantalla
 * no lo deduce, lo lee. Esta declaracion es la CONTRATACION de los tres
 * valores, y las dos pantallas que los enseñan (la del dia y la del mostrador)
 * los leen de aqui y no los escriben por su cuenta.
 *
 * - `not_opened`: el dia que nunca se abrio. NO hay caja para esa fecha de
 *   negocio.
 * - `open`: la caja esta abierta. Se puede cobrar.
 * - `closed`: la caja ya se cerro. NO se puede abrir: reabrirla es otra
 *   operacion, con otro permiso.
 */
export type CashDayState = 'not_opened' | 'open' | 'closed';
