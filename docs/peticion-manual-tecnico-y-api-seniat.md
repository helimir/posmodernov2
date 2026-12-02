# Petición del Manual Técnico y del contrato de integración con el SENIAT

> **A quién va**: al cliente, a su asesoría legal y al PSCE (Intendencia Nacional
> de Tributos Internos).
> **De quién**: del proveedor del sistema (este repositorio).
> **Por qué**: el sistema ya está construido y probado (Fases 0 a 3 cerradas, 194
> tareas), pero **el canal fiscal que se usará en producción** depende de
> documentos que no tenemos. No estamos pidiendo que decidan por nosotros: estamos
> pidiendo la **especificación** que la ley manda usar.
> **Estado**: este documento es un entregable del change `fase0-fundaciones`.

---

## 1. Lo que ya está hecho, y por qué esto no es una urgencia

El v2 tiene el motor fiscal completo y probado: las dos series (documento y
número de control) con la reserva atómica, el actor intermedio (`submit()` →
`assignControl()` → `issue()`), el render compartido con el ESC/POS, la
contingencia, la anulación, las notas derivadas, el comprobante de retención, el
outbox con su reproductor y la entrega del comprobante al cliente.

**No falta el sistema: falta el contrato del canal.** Y hay una decisión de
negocio que puede evitarlo (ver `docs/nota-decision-canal-fiscal.md`): si el
sistema del cliente se habilita como **imprenta digital** (F1 art. 39), el canal
que ya funciona es el de producción y lo único pendiente es el **registro
automatizado mensual** (art. 44), que es un trámite mensual y no una dependencia
por venta.

## 2. Lo que pedimos, artículo por artículo

### 2.1 — O1: el Manual Técnico del art. 41

**Qué es**: el formato técnico de la estructura que el emisor remite para su
validación (F2 art. 18.6; F1 art. 41 y 42.1).

**Lo que necesitamos, en concreto**:

- El **esquema** de la estructura del documento (XML o JSON, con su *namespace*
  y su `xsd`/JSON Schema), o la referencia al documento que lo contiene.
- La lista de **campos obligatorios** y su formato (identificación del emisor y
  del receptor, numeración, la base imponible y el impuesto discriminados por
  alícuota, los totales, el receptor y su identificativo fiscal, las marcas de
  exento/exonerado/no gravado, y el comprobante digital del RIF del emisor que
  pide la imprenta —F2 art. 29.2—).
- Las **reglas de validación** que la autoridad aplica (qué se rechaza y por
  qué), porque el sistema debe rechazarlo **antes** de remitir, no después.
- La **firma o el sellado** que exige la providencia (art. 18.2: integridad,
  autenticidad y trazabilidad; el research verificó que **la norma no fija
  algoritmo**, así que necesitamos el que la autoridad use).
- Si la estructura **se remite por documento o por lote**, y con qué periodicidad.

**Para qué lo necesitamos**: hoy las columnas `fiscal_profiles.xml_namespace` y
`fiscal_profiles.xsd_url` están **en `NULL` a propósito**, esperando este
documento. Sin él, no hay esquema, y un adaptador escrito de memoria sería
escrito dos veces: la primera versión se tiraría entera cuando llegara el
Manual, porque el Manual puede cambiar el payload de raíz.

### 2.2 — O4: el contrato técnico del Portal / API del SENIAT

**Qué es**: el contrato de integración con el Portal Web y la Aplicación Móvil
del SENIAT (F1 art. 4.1.1, que son **gratuitos** y no requieren
intermediario), y el de la remisión de contingencias (F1 art. 7; DF Sexta de F2).

**Lo que necesitamos, en concreto**:

- **Endpoints** (o la URL base y el patrón de las rutas) y los **verbos**.
- **Autenticación**: qué mecanismo (certificado digital, usuario y contraseña,
  token, OAuth), con su ciclo de vida y su rotación.
- **Payloads** de entrada y de salida, con un ejemplo real de cada uno.
- **Catálogo de errores**: el código de cada error y su significado. Sin esto no
  se puede escribir el manejo de fallos, y un fallo de la autoridad se
  confundirá con un fallo de red.
- **Ambiente de pruebas**: si existe, cómo se accede y qué datos exige.
- **Límites y ventanas**: peticiones por minuto, tamaño máximo, y si hay
  ventanas de mantenimiento.

### 2.3 — O5: el procedimiento de habilitación ante la Intendencia

**Qué es**: los requisitos, el formulario y el **plazo** para la autorización
(F2 art. 17 y 20), y las **causas de revocación** del emisor (F2 art. 21).

**Lo que necesitamos**: los requisitos y el formulario (para saber si el cliente
puede habilitarse a sí mismo — **es una decisión de fecha, no de software**, y O5
es severidad Media por eso), y el plazo real.

**Por qué lo pedimos aunque no sea software**: el research lo dice — *"Media
(go-live, no software)"*. Es el único elemento con **plazo cierto**: son
30 días hábiles. La decisión del canal y la habilitación deben empezar antes
de que el cliente quiera operar.

### 2.4 — O6: el listado de las imprentas digitales autorizadas

**Qué es**: cuáles existen, **qué API ofrecen** y **si el sistema del cliente
puede ser una de ellas** (F1 art. 39).

**Lo que necesitamos**: el listado con su API (o su ausencia) y, sobre todo, el
**criterio** para que un sistema propio sea habilitable como imprenta digital:
requisitos técnicos, pruebas exigidas, si exige firma digital del comprobante,
si exige la remisión de cada documento o una remisión mensual (art. 44), y qué
obligaciones se asumen.

## 3. Lo que NO pedimos

- **No pedimos interpretación legal.** Las cuatro questions anteriores son
  técnicas. La pregunta *"¿qué papel juega cada uno en el esquema"* es de la
  asesoría legal del cliente, no nuestra; nosotros implementamos los canales
  como **datos** (`fiscal_providers.kind`), de modo que cambiar de canal es
  una fila y una clase, no un rediseño.
- **No pedimos que se adelante un documento.** Si el Manual o la API no están
  listos, saberlo **hoy** es más útil que recibirlos a medias.

## 4. Si no llegan, qué hacemos (para que nadie tenga que esperar)

| Falta | Qué hacemos mientras tanto |
|---|---|
| El Manual Técnico (O1) | El sistema opera por el **canal propio** (rol dual, si se habilita) y el registro mensual se prepara **a mano** por la contabilidad del cliente. |
| La API del Portal (O4) | El *smoke test* del canal se hace con el proveedor local; el portal entra por detrás cuando su contrato llegue. |
| El procedimiento de habilitación (O5) | Es el camino crítico del go-live, y se empieza **ya**, con o sin los otros tres documentos. |

## 5. Texto breve para el correo (copiable y pegable)

> Asunto: Solicitud de documentación técnica para la integración fiscal (art. 41
> y 42 de la Providencia SNAT/2026/00093; arts. 18.4, 18.6 y 29 de la
> SNAT/2024/000102)
>
> Estimados: hemos desarrollado el sistema de facturación y necesitamos la
> documentación que la propia providencia remite a los proveedores de integración
> para poder entregar la remisión técnica:
>
> 1. El **Manual Técnico del art. 41**, con el esquema de la estructura que el
>    emisor remite para validación y las reglas de validación de la autoridad.
> 2. El **contrato de integración** del Portal Web y la Aplicación Móvil (art.
>    4.1.1): endpoints, autenticación, payloads, catálogo de errores y ambiente
>    de pruebas.
> 3. El **procedimiento de habilitación** ante la Intendencia Nacional de
>    Tributos Internos, con sus requisitos y su plazo (arts. 17 y 20).
> 4. El **listado de las imprentas digitales autorizadas** y la API que ofrecen
>    (art. 39).
>
> Cada punto va con los artículos que lo motivate. Si alguno de ellos lo
> tramita una oficina distinta, les agradeceríamos que nos indiquen a quién
> dirigirnos.
>
> Quedamos a la espera.

---

**Referencias internas**: `research/senat-venezuela.md` (los bloqueos O1, O4,
O5 y O6, con sus artículos), `docs/nota-decision-canal-fiscal.md` (la decisión
de canal), `app/Domain/Fiscal/Enums/ProviderKind.php` (los canales como dato).
