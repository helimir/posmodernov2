# ADR-0009 · El SMS es un OUTBOX, y el TRANSPORTE es una interfaz

- **Estado**: Aceptado
- **Fecha**: 2026-12-30
- **Ámbito**: Fase 0 — Fundaciones (`fase0-fundaciones`) · unidad **F3-79** (U-5 de `docs/mapa-funcional-contra-el-v2.md`)
- **Diseño**: `docs/mapa-funcional-contra-el-v2.md` §U-5 · `Documentacion/mapa-funcional.md` (legacy) §3.23

## Contexto

El legacy tenía un módulo de SMS **completo**: tres pantallas
(`admin/sms_setting.php`, la configuración de los gateways; `admin/sms_send.php`,
el envío; `admin/sms_report.php`, el informe de entregas) y una biblioteca con
**seis** transportes (`_inc/sms/config.php`: ITS24, Clickatell, Twilio, Msg91,
Mimsms y Onnorokomsms).

El v2 tiene **el esquema y CERO función**. La migración
`2026_11_01_000025_create_languages_and_messages_table.php` (M25) sembró las tres
tablas: `sms_providers` (con `credential_env_prefix`), `message_templates` (el
catálogo de etiquetas `{{.}}`) y `sms_messages` (el **outbox**, con `status`,
`sent_at` y `response`). Pero `SmsProvider`, `SmsMessage` y `MessageTemplate`
**no aparecen en ningún sitio fuera de `app/Models/`**: no hay trabajo, no hay
controlador y no hay comando. Es el patrón que la exploración de Fase 3 llamó
**«dominio huérfano»**: un esquema sin función.

La auditoría `docs/mapa-funcional-contra-el-v2.md` (U-5, **GRAVEDAD MEDIA**)
lo dejó escrito: *«El v2 tiene las tablas y el patrón de outbox y cero código que
envíe. La decisión documentada no se ha cumplido»*.

Y esa decisión documentada es de la **autoridad máxima**: el mapa del legacy
(§9, decisión 8) dice *«¿Se conservan WhatsApp/SMS? **Sí**. Se conserva la
abstracción de gateway; las credenciales pasan a variables de entorno»*, y el
§7.1 lo confirma: *«La integración SMS (`_inc/sms/`) | Implementación real con 5
gateways | **Se conserva**»*.

**Y HAY UNA LECIÓN DEL PROPIO LEGACY, YA PAGADA**: la tabla `sms_setting` del
legacy guardaba **las credenciales en claro**, y por eso M25 la **eliminó** y la
sustituyó por `sms_providers`, que no guarda ningun secreto sino el **prefijo de
la variable de entorno** donde vive. Ese camino ya esta andado: la M25 dice, en
sus propias palabras, *«sms_setting (eliminado: credenciales en claro)»*.

Y EL v2 YA SABE HACER ESTO, en otro canal: el **acuse de la entrega**
(`app/Domain/Delivery/DocumentDelivery.php`) es un outbox con **reclamo atómico**,
**lease** y **tope de intentos**, y su reproductor (`ops:deliver-receipts`) es UN
solo comando que recoge lo pendiente. El SMS va a ser el **mismo patrón**, y no
un patrón nuevo inventado para el SMS.

## Decisión

1. **El SMS es un OUTBOX.** La fila se escribe **primero** (`sms_messages`, en
   `pending`) y el envío es de **segundo plano**: el trabajador de la cola
   (`php artisan queue:listen`) lo envía, y un comando (`ops:deliver-sms`) lo
   reintenta. **El envío NO ocurre dentro de la petición HTTP**: un mostrador
   que espera a Twilio es un mostrador que se cuelga cuando Twilio se cae.

2. **El TRANSPORTE es una INTERFAZ** (`SmsGateway`), y la fila decide cuál se
   usa (`sms_messages.sms_provider_id`). El dominio **no sabe** que existe
   Twilio: sabe que hay un transporte que acepta un texto y devuelve un
   resultado. Un proveedor nuevo es una clase nueva, no un `if` en el dominio.

3. **Las CREDENCIALES NUNCA ENTRAN EN LA BASE DE DATOS.** La fila del proveedor
   guarda el **prefijo** (`credential_env_prefix`), y las variables de entorno
   que lo siguen son las que tienen el secreto. La pantalla de configuración
   **dirá si están puestas**, nunca cuáles son.

4. **TWILIO es el primer TRANSPORTE REAL**, y hay además uno **local** (que
   escribe el envío en el log y no sale a la red), sembrado como el proveedor
   `local` de las facturas (`printer`). El patrón es el del canal fiscal: **un
   canal sembrado que funciona sin secretos**, para que una instalación sin
   credenciales no tenga un módulo muerto.

5. **Los ESTADOS son CINCO** (`pending`, `sending`, `sent`, `failed`, `dead`) y
   cada uno dice lo que se puede hacer: lo `pending` y lo `failed` son lo que
   el reproductor reclama, lo `sent` y lo `dead` son **terminales**, y lo
   `sending` tiene un trabajo encima. **No hay estado "entregado"**: el
   transporte dice que lo aceptó, y nadie confirma que llegara al teléfono.

6. **Los INTENTOS TIENEN TOPE**, y al tope el mensaje queda `dead`, con su
   motivo escrito y a la vista. **Reenviar es un acto humano**, no una manía
   del sistema: un envío que se pierde en silencio es un envío que nadie sabe
   que falló.

## Consecuencias

**Positivas**
- La decisión del mapa (§9, decisión 8 y §7.1) **se cumple**: el módulo
  existe, y existe como lo que el mapa pidió —una abstracción de gateway con
  las credenciales en variables de entorno.
- El esquema que M25 dejó sembrado **deja de ser huérfano**, y lo hace con las
  mismas piezas que ya funcionan en otro canal: outbox, reclamo atómico, lease,
  tope de intentos y un solo reproductor.
- El cajero **no espera al transporte**: la pantalla escribe el mensaje y
  sigue; el resultado se mira en el informe.

**Costes**
- **Una migración más**: `sms_messages` no tiene las columnas del reclamo
  (`attempts`, el lease) que el outbox de la entrega sí tiene, y hay que
  añadirlas (y el `CHECK` de los estados).
- **Un trabajo más y un comando más**: `DispatchSms` y `ops:deliver-sms`.
- **Un módulo más que mantener**: la configuración de los proveedores, el envío
  (a uno y a un grupo, con plantilla y con programación) y el informe de
  entregas con su reenvío.
- **Las credenciales son una cosa del despliegue**: sin variables de entorno no
  hay SMS, y el módulo lo dice en vez de fallar en silencio.

**Riesgo residual**
- **Twilio cobra por mensaje y es un servicio de fuera**: si Twilio se cae, los
  SMS se acumulan en `pending` y el reproductor los reintenta (con tope), pero
  nadie los manda. Por eso el estado `dead` es visible y no silencioso.
- **El número de teléfono es un DATO que viene de fuera**: un número mal escrito
  no lo detecta el sistema hasta que el transporte lo rechaza. El motivo queda
  escrito en la fila, que es lo que el informe enseña.

## Alternativas descartadas

| Alternativa | Por qué se descartó |
|---|---|
| Enviar el SMS **dentro de la petición HTTP** | Bloquea al cajero y pierde el envío si el proceso muere a mitad. El outbox no tiene ese problema: la fila ya está escrita. |
| Guardar las credenciales **en la base de datos** | Es lo que hacía el legacy (`sms_setting`, en claro), y M25 ya pagó esa lección borrando la tabla. Un secreto en la base es un secreto en todas las copias de la base. |
| Un **único proveedor** escrito en el código (Twilio a pelo) | La decisión del mapa pide una **abstracción de gateway**. Con un solo proveedor en el código, el siguiente toca el dominio. |
| **Reenviar solo** (sin `failed` ni `dead`) | Un envío fallido que se reintenta para siempre golpea un transporte caído cada cinco minutos, y un envío que se reintenta sin tope nunca se rinde: uno de los dos se pierde en silencio. |
| Un estado **`delivered`** | Nadie confirma que el SMS llegara al teléfono. Afirmar la entrega obliga a MENTIR (el mismo criterio que el acuse de la entrega, que no tiene estado `delivered`). |
| Un SMS **por venta** al cobrarla | El SMS es un canal, no una consecuencia de la venta: el mismo texto (cumpleaños, campaña, aviso) se manda a un cliente sin venderle nada. |
