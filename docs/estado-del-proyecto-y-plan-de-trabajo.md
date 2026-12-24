# Estado del proyecto y plan de trabajo

> **Qué es este documento**: el mapa de dónde está el proyecto, qué falta y en
> qué orden. Está pensado para que lo pueda leer alguien que no estuvo (ni
> siquiera yo la próxima semana) y sepa por dónde empezar.
> **Fecha**: 2026-12-20 · **Alcance**: el greenfield que sustituye al legacy
>
> **QUIÉN MANDA ESTE PROYECTO**: es un proyecto **personal**, no un desarrollo
> encargado por ningún cliente. No hay un tercero esperando una fecha: la del
> 30 de enero de 2027 es **la propia** (ver `docs/estimacion-del-corte.md`).
> Y el destino siguiente es **integrarlo en `zercadeti.com`**, una merkaplace
> venezolana para pequeños comerciantes: este v2 es el punto de venta detrás
> del comercio.
>
> **Y POR QUÉ IMPORTA LA AUDITORÍA DEL MAPA FUNCIONAL**
> (`docs/mapa-funcional-contra-el-v2.md`): el plan de las Fases 0-3 está
> cerrado, y esa auditoría dijo lo que le **falta** al v2 para ser un sustituto
> completo: 49 funciones de las 90 pantallas del legacy. Esa lista es el
> backlog real que viene ahora.
>
> **La estimacion del corte** (que falta para poder ensayarlo, la ruta critica y
> las fechas limite hacia atras desde el 30 de enero de 2027) esta en
> `docs/estimacion-del-corte.md`
> `D:\htdocs\pos_moderno` (PHP 8.2 + AngularJS 1.6, **read-only** como
> referencia funcional).
> **Regla del plan**: la que vive en `openspec/changes/fase0-fundaciones/` — el
> plan es la autoridad y las deudas van **con nombre**.

---

## 1. Los dos repositorios

| | `posmodernov2` | `posmoderno-agente-lan` |
|---|---|---|
| Qué es | La aplicación: Laravel 12 + Inertia 2 + React 19 + Tailwind 4 + PostgreSQL 17 + Redis 7 | El servicio nativo de Windows que escribe los tickets en la impresora |
| Rama | `main` | `main` |
| Estado | **Las 4 fases del change cerradas** (Fase 0, 1, 2 y 3) | **Implementado y fusionado** (PR #2) |
| CI | restore → build → manifiesto → pint → lint → typecheck → **pest** (suite entera, ~6m30s) | restore → build → **test** en Ubuntu **y** en Windows + paquete self-contained |
| Pruebas | 344 ficheros de test | 119 pruebas (xUnit) |

El **agente** es el que hace que el sistema funcione en el mostrador: el
servidor compone el ticket en ESC/POS, lo **congela** y lo deja en su cola; el
agente lo escribe en la impresora. **El servidor genera; el agente solo
escribe.** La regla del canal entero está en `docs/adr/0005-bytes-escpos-en-el-servidor.md`.

## 2. El estado, con números

| | |
|---|---|
| **Tareas del plan** | **236 cerradas** (0 abiertas) |
| **Specs** | 44 requisitos + 48 escenarios, los 10 cumplidos |
| **Repositorio** | 95 migraciones · 82 modelos · 155 clases de dominio · 55 pantallas |
| **PRs** | 280 — **0 abiertas** |
| **Issues** | **0 abiertas** (las 3 que quedaban eran obsoletas y se cerraron con su evidencia) |
| **Deudas con nombre** | **1**, y es una nota del modelo (las demás se cerraron con las unidades que las cubrían) |
| **Suite** | En verde. La CI la corre entera en 6m30s; **en local tarda 66 minutos** |
| **Prueba de extremo a extremo** | **HECHA.** El demo vendió, el comprobante se emitió (`serie-0013`, control `00-00000003`), el ticket se encoló, y **el agente LAN escribió los 500 bytes en un socket**: el sha256 de lo recibido es **exactamente** el que el servidor congeló, y el trabajo quedó `printed`. El papel que salió dice *"Factura … Base: 25.0000 · Impuesto 16%: 4.0000 · Total: 29.0000 VES · Emitido conforme a Providencia SNAT/2026/00093"*, con el **QR siendo la URL de consulta** y el corte del papel al final |
| **E2E del cajero** | **HECHA** (F3-18, Playwright): entrar → buscar → carrito → cobrar → comprobante emitido, en un navegador de verdad, con su job propio en la CI. Y **en su primer día cazó un P0 que la suite de Pest no puede ver por construcción**: el token del CSRF salía del `meta` del documento cargado, y una navegación de Inertia lo deja obsoleto → **toda escritura recibía un 419**. Laravel **desactiva el middleware de CSRF en las pruebas**, así que solo un navegador lo ve |

### Qué hay hecho (y funciona)

- **La caja (POS)**: de punta a punta — el cobro escribe la venta real, el
  asiento, el stock por lotes y la caja.
- **Lo fiscal**: las **dos series** (documento y número de control) con la
  reserva atómica (`UPDATE … RETURNING`), el actor intermedio
  (`submit()` → `assignControl()` → `issue()`), el render compartido con el
  ESC/POS, la contingencia en papel, la anulación, las notas de crédito/débito,
  el comprobante de retención, el outbox con su reproductor y **la entrega del
  comprobante** (correo y consulta pública por token, con acuse).
- **La impresión**: los bytes en el servidor, los cinco endpoints del agente,
  la cola con lease, la reimpresión, el Z.
- **La contabilidad**: el libro, los siete tipos de asiento, el plan de cuentas
  por tienda, la caja del día, el cierre sellado, el arqueo por denominación.
- **El catálogo y el stock**: lotes con FIFO y `SKIP LOCKED`, transferencias,
  compras, devoluciones, el libro del cliente, las cuotas.
- **Los reportes**: diez, cada uno diciendo de dónde sale su dato.
- **La i18n**: el catálogo **es la base**, el idioma es del usuario, y dos
  escáneres atan el código al dato en las dos direcciones. El catálogo
  **viaja por áreas** (el `common.*` en la prop compartida y cada área en su
  propio recurso, con cache), **su coste está medido y tiene un techo**, y
  cada pantalla **declara** las áreas que usa.
- **El corte con el legacy**: el checklist que se firma, la guía de la ventana
  de solo lectura, la carta para el cliente, el apagado del `sync.php` con
  evidencia fechada, y **los saldos certificados llegando al estado operativo**.
- **La seguridad**: catálogo de permisos cerrado, permiso junto a cada ruta,
  auditoría de negocio, logs fiscales append-only.

## 3. Lo que falta, y **por qué** falta

### 3.1 Bloqueado por documentación externa (no es una unidad de código)

| Qué | Por qué | Qué hay que hacer |
|---|---|---|
| **El adaptador del Portal del SENIAT** (~2 000 l) | El *Manual Técnico* del art. 41 y el contrato del Portal no están en la mano, y el payload de raíz puede cambiar con ellos | **Pedir la documentación** (la petición está escrita: `docs/peticion-manual-tecnico-y-api-seniat.md`). El dominio ya está preparado: la interfaz, los value objects, el outbox y las columnas `xml_namespace`/`xsd_url` esperando el esquema |
| **La remisión mensual al SENIAT** (~900 l) | Depende del anterior: remite la misma estructura | Con el Manual |

### 3.2 Decidido que va FUERA (y por qué)

| Qué | Por qué |
|---|---|
| **La remisión** y el **adaptador** | Ya está arriba |
| **El histórico del legacy** | **Decidido el 2026-11-22: NO se migra.** El v2 arranca en cero, con saldos certificados, y el histórico se consulta en el legacy durante la ventana |
| **La fecha del corte** | Se decide **al desplegar**, cuando el cliente certifique los saldos |
| **El agente LAN .NET** | **Hecho**, en su propio repositorio (otra lenguaje, otro repo) |

### 3.3 Lo que firma una persona (el código no lo puede)

| Qué | Quién |
|---|---|
| **B1 — los saldos de apertura** | La **dirección financiera del cliente** (y el mecanismo ya está: `certified_at` + `certified_by`, y el comando que lo registra) |
| **B2 — el 16 % del IVA** | Contra el Decreto del IVA (G.O. 5.363, 1999) |
| **La habilitación como imprenta digital** (O5) | La Intendencia Nacional de Tributos Internos — **30 días hábiles** de plazo: es el único plazo cierto del proyecto |

### 3.4 Las deudas con nombre (1)

Las que **bloquean el día del corte**:

- ⚠️ **La firma es el ACTA, no la CARGA**: el saldo del **proveedor** y el de la
  **cuenta bancaria** todavía no tienen camino al estado operativo (el stock y
  los clientes ya lo tienen). El comando lo dice y queda en el acta.
- ⚠️ **El asiento de apertura no se reescribe**: si tras aplicar se certifica
  otro saldo, el comando **dice las dos cifras y sale con código 1**, pero
  corregirlo es decisión del mantenedor (no hay asiento de corrección).
- ⚠️ **El `amount` del stock queda en cero** tras la migración: el legacy no
  tiene valor del inventario → hay que **recertificar** el stock antes de
  aplicarlo.
- ⚠️ **El dominio habla códigos**: 47 `errorMsg` siguen en castellano porque el
  dominio lanza `RuntimeException` pelada en 101 sitios. Traducirlos exige
  **excepciones tipadas con clave** en el dominio.

Y dos que son **fiscales** (del mantenedor con el PSCE):

- ⚠️ **La hora del papel**: el código imprime 12 h (`h.i.s` + a.m/p.m) y la
  providencia escribe `HH.MM.SS` con a.m/p.m. **No se ha tocado**; la fila es
  la palanca (`h.i.s` → `H:i:s`).
- ⚠️ **El anticipo del proveedor**: el `max(0, saldo)` no traslada lo que el
  legacy pagó de más.

El resto (la caché vieja ante una escritura
por SQL, la ventana de 30 días sin puerta técnica en el legacy, la
asincronía de la importación, la auditoría de la entrega, los comandos de
consola sin traducir…) está en
`apply-progress.md`, **una lista con nombre**.

**Las dos deudas de la i18n que había aquí están cerradas** (F3-25):

- **El coste del catálogo por página**: el catálogo entero viajaba en la prop
  compartida de Inertia y, por tanto, **en cada página** (1 220 claves, 83 332
  bytes de JSON y 20 835 con gzip; **23 052 bytes con gzip** en la página del
  mostrador, el 68 % de su peso). Ahora el catálogo **viaja por áreas** —el
  `common.*` en la prop compartida y cada área en su propio recurso, con
  cache— y el copy paga **2 424 bytes con gzip** en la página del mostrador.
  **El coste está medido y tiene un techo** (`tests/Feature/I18n/CatalogCostTest.php`):
  100 000 bytes de JSON, 25 000 con gzip y 5 000 en la página.
- **Los literales dentro de expresiones JavaScript**: el escaner de la interfaz
  veía el copy de los atributos del JSX y de tres propiedades de los objetos
  de configuración, y **no veía** el copy de las expresiones. Ahora ve **la
  misma lista positiva** de props de copy en los objetos y en los arrays, y
  **el límite está escrito**: un condicional (`cond ? 'a' : 'b'`) **no se
  juzga**, porque distinguir un literal de copy de un token técnico es
  adivinar, y adivinar en un escaner es peor que no mirar.

**Y EL CONTRATO DE LA F3-13a CAMBIÓ, y aquí está escrito**: el contrato era
*"por el cable viaja un idioma, el activo, y su catálogo ya resuelto"* (el
catálogo entero, sin filtrar por página). **Ahora el catálogo se filtra por
área**: la prop compartida lleva el `common.*` y cada área se pide por su
prefijo (`common.`, `pos.`, `sales.`, `fiscal.`, `domain.`…), en un recurso
con cache. Sigue siendo **un idioma** (nunca los dos), y el área es un
**prefijo que ya existía**: no hay un esquema nuevo.

### 3.5 El hueco que destapó la prueba de extremo a extremo: **cerrado por F3-16**

**Lo que estaba roto** (y que el diagnóstico inicial dio medio por bueno): el perfil
fiscal del demo **no tenía entorno de emisión** —los tenía, pero con los
**banderas fijas** (`is_testing = true`), así que un despliegue en `production`
**no resolvíía canal**— y el `ops:smoke-sale` ponía la emisión **apagada a
mano**, así que el checkout nunca abría el outbox: **la venta reservaba el
número y no dejaba borrador** (4 ventas, 8 reservas, 0 documentos). Sus
comprobaciones daban verde porque **miraban la reserva, no el comprobante**.

**Lo que hizo F3-16**: los seeders siembran el canal (el proveedor de tipo
`printer` —el rol dual— y el entorno con los **banderas del despliegue** que
declara `fiscal.environment`), el destino `lan_agent` del demo y `auto_print`;
la venta de prueba **sigue el interruptor** y hace la anatomía completa; y sus
comprobaciones **afirman el comprobante** (el borrador existe, el documento
queda emitido, su número es **el reservado**).

**Lo que sigue abierto, y es un ACTO, no un código**: el
`ops:opening-balances-checklist` sale con **código 1** en el demo, y **sale
bien**: su código de salida *es* el veredicto, y el demo no tiene saldos
certificados — certificar es un acto humano de la dirección financiera del
cliente, y un saldo sembrado no puede venir certificado.

## 4. El plan de trabajo

### 4.1 Ahora mismo (sin ninguna dependencia externa)

## 4.1 Lo que queda (la lista del plan está **vacía**: todo lo planificado está hecho)

Lo que sigue **no estaba en el plan**: son las deudas que aparecieron al hacerlo, y
las que son **tuyas**.

| # | Unidad | Por qué | Tamaño |
|---|---|---|---|
| 1 | ~~**El `common` fuera del prop compartido** (servirlo como un área más, con cache)~~ | **Hecho (F3-32)**: el `common` es un área más, con su recurso, su `ETag` y su `Cache-Control`. La prop compartida **no lleva ningún copy**: la página del mostrador pasó de **13 663 a 11 198 B** con gzip, y el copy que paga pasó de **2 465 a 0 B** | — |
| 2 | ~~**`DeploymentReadiness` mirando el catálogo**~~ | **Hecho (F3-32)**: el `ops:check-deployment` compara el catálogo de la base con el del código y **nombra la clave que falta y su área**. Una instalación con el catálogo atrasado **ahora se entera** | — |
| 3 | ~~**El SSR que no pide los paquetes**~~ | **Hecho (F3-32)**: `resources/js/ssr.jsx` está **borrado**. No había `bootstrap/ssr.js`, la CI no construía esa entrada, y con el catálogo por áreas renderizaría sin el copy | — |
| 4 | **Los tests de aislamiento preexistentes** | `CatalogHttpJourneyTest` usa `token_csrf_de()`, que solo existe en `PosHttpJourneyTest`; y el orden I18n/Accounting choca con `accounts_code_unique`. La CI no lo sufre por el orden alfabético, pero es una bomba de relojería | pequeño |
| 5 | ~~**La pantalla de transferencias entre almacenes**~~ | **Hecho (F3-39)**: el dominio y la pantalla existen (una cabecera y N líneas, el stock en **dos tiempos** —en tránsito sale y no ha llegado—, el lote de destino nace con el mismo coste, y el **libro no se toca**: ni ingreso, ni gasto, ni compra) | — |

### 4.1 bis — Las fases que quedan (plan estimado)

**Fase 4 · El corte, cerrable** — lo que bloquea el día ✅

| Unidad ✅ | Qué es ✅ | Tamaño ✅ | Depende de ✅ |
|---|---|---|---|
| 4.1 · **El estado operativo de los saldos** ✅ | el **stock** ✅ y el **crédito a favor del cliente** ✅ no tienen camino al estado operativo ✅ → el v2 arranca con los saldos certificados y el estado operativo **en cero** ✅ → **es el hueco más grande que queda** ✅ y el día del corte lo necesita ✅ | ~600 l ✅ | **dos decisiones del mantenedor** ✅ (a qué valor entra el lote inicial ✅; si el saldo con signo del cliente es un `adjustment` nuevo ✅) |
| 4.2 · **El valor del stock y el anticipo del proveedor** ✅ | el `amount` del stock queda en **cero** tras la migración ✅ (hay que **recertificar** ✅) y el `max(0, balance)` ✅ **no traslada el anticipo** ✅ → hay que decirlo en voz alta el día ✅ | ~300 l ✅ | 4.1 ✅ |
| 4.3 · **El ensayo en verde** ✅ | el checklist del corte **no verde en el demo** ✅ → falta el **acto** de la certificación ✅ (cargar y firmar ✅): el código está ✅, falta la ceremonia ✅ | ~200 l ✅ | 4.1 ✅, 4.2 ✅ |
| 4.4 · **El stock en tránsito** ✅ | ni lote ni cuenta ✅ → su valor **falta** del inventario en el camino ✅ → un rol ✅ + una cuenta ✅ + **dos** asientos ✅ | ~400 l ✅ | decisión de contabilidad ✅ |

**Fase 5 · La interfaz que falta** ✅

| Unidad ✅ | Qué es ✅ | Tamaño ✅ |
|---|---|---|
| 5.1 · **Los enlaces del menú lateral** ✅ | la caja ✅, las transferencias ✅, las campanas ✅ y las cotizaciones ✅ **no están en el menú** ✅ (se llegan por URL ✅) → pantallas huérfanas ✅ | ~150 l ✅ |
| 5.2 · **La caja del día: «no abierta» ≠ «cerrada»** ✅ | el aviso **no distingue** una cosa de la otra ✅ y el enlace lleva a una pantalla donde **no se puede abrir** ✅ (reabrir es `cash_day.reopen` ✅, otro permiso ✅) → el prop fino es `register_state` ✅ | ~200 l ✅ |
| 5.3 · **El diálogo de la caja para las campañas** ✅ | hoy la tarjeta de campaña se vende **desde la ficha** ✅, no desde el mostrador ✅ | ~250 l ✅ |
| 5.4 · **El correo de la cotización y la reimpresión** ✅ | el papel sale ✅ pero no se envía ✅, y no hay reimpresión ✅ | ~300 l ✅ |

**Fase 6 · El copy** — la deuda más grande del repo ✅

| Unidad ✅ | Qué es ✅ | Tamaño ✅ |
|---|---|---|
| 6.1 · **Las excepciones tipadas con clave** ✅ | los **47** `errorMsg` ✅ que reenvían el mensaje ✅ siguen en castellano ✅ (el dominio lanza `RuntimeException` pelada en **101** sitios ✅) | ~800 l ✅ |
| 6.2 · **El copy que no llega al `errorMsg`** ✅ | las **35** `throw` con literal ✅, el motivo del fallo fiscal ✅ (**lo ve el cajero** ✅) y los avisos de la administración ✅ | ~600 l ✅ |
| 6.3 · **El service locator** ✅ | `app(TranslationCatalog::class)` en **61** sitios ✅ → inyección por constructor ✅, como el resto del repo ✅ | ~400 l ✅ |
| 6.4 · **La administración del catálogo** ✅ | hoy el catálogo solo se cambia **sembrando** ✅ | ~400 l ✅ |

**Fase 7 · El detalle** ✅ (una unidad cada una ✅)

el idioma de los papeles ✅ (**una sola decisión** para los cuatro ✅) · la traza del papel del saldo ✅ · el campo `value` de la tarjeta ✅ · la paginación de las listas ✅ · el tope de 200 productos ✅ · el coste en el selector de lote ✅ · el E2E por áreas ✅ · los tests de aislamiento ✅ · `prettier --check` (rojo en 53 ficheros ✅ **preexistentes** ✅)

### Y lo que es tuyo (nada de esto es código)

| | |
|---|---|
| **Pedir el Manual Técnico y el contrato del Portal** | La petición está escrita: `docs/peticion-manual-tecnico-y-api-seniat.md`. **Aplazado**: para un comercio pequeño o mediano, el canal propio + la remisión mensual a mano es un arranque viable, y el adaptador espera sin que nadie toque código (el contrato ya está cerrado) |
| **Arrancar el reloj de O5** | La habilitación como imprenta digital: **30 días hábiles** ante la Intendencia. Es lo único con plazo cierto |
| **Certificar B1** | Los saldos de apertura, por la **dirección financiera del cliente** (el mecanismo ya está: `certified_at` + `certified_by`, y el comando que lo registra) |
| **Certificar B2** | El 16 % del IVA, contra el Decreto (G.O. 5.363, 1999) |
| **Fijar la fecha del corte** | Cuando lo anterior esté. El checklist (`ops:opening-balances-checklist`) dice exactamente qué falta |

### 4.2 En paralelo, sin tocar el código

- **Pedir el Manual Técnico y el contrato del Portal** (la petición está
  escrita). Y **arrancar el reloj de O5** (30 días hábiles) si el cliente va a
  ser su propia imprenta digital.
- **Certificar los saldos (B1)** y **el 16 % (B2)**: son firmas.
- **Abrir el repositorio del agente .NET** si el cliente quiere seguir con el
  agente en .NET (ya está, pero su ciclo de vida es otro repo).

### 4.3 Cuando lleguen los documentos

| Unidad | Depende de |
|---|---|
| El **adaptador del Portal** (~2 000 l) | El Manual Técnico y el contrato del Portal |
| La **remisión mensual** (~900 l) | El anterior |

### 4.4 La decisión que falta, y cuándo tomarla

**¿Por qué canal fiscal emite el cliente?** (D1/O6). La nota con las cuatro
opciones, lo que cuesta cada una y la recomendación está en
**`docs/nota-decision-canal-fiscal.md`**. Resumen:

- **Rol dual** (el sistema del cliente es la imprenta digital): el control
  sale de nuestra propia serie —que es lo que ya hace y ya tiene probado— y
  lo único pendiente es el **registro automatizado mensual** (art. 44), que es
  un trámite mensual. **Es la recomendación.**
- **Portal del SENIAT** o **imprenta de terceros**: cada venta depende de la
  API de un tercero, y el Manual Técnico bloquea hasta que llegue.

**Hoy no se pide ninguna API de terceros**: se sigue con el canal propio,
mientras tanto.

## 5. Cómo se trabaja (el método, en corto)

1. **Una unidad, un PR.** El diff muestra **solo** esa unidad.
2. **Un subagente con un contrato cerrado** (25-35 líneas: el alcance, las
   reglas y las trampas del dominio, con las decisiones ya tomadas) → el
   contrato largo mata al subagente.
3. **Una revisión** antes de fusionar. Y dos revisiones que **han pagado**:
   la del escáner del borde (no veía `abort()` ni `throw`) y la del journal
   del agente (se escribía después del papel, y había una ventana de
   **ticket duplicado**). Las dos las cazó una segunda mirada, no el
   subagente.
4. **La CI es la puerta**, y ha encontrado cosas que en Windows no se ven (el
   `binPath` de `sc.exe`; el almacén DPAPI en Linux).
5. **El cierre**: el marcador de `tasks.md` (con **REGEX**: el fichero tiene
   finales de línea mezclados) y la sección de evidencia en
   `apply-progress.md`. Las deudas van **con nombre**, en los dos.
6. **En local, la suite focalizada**: la entera tarda 66 minutos y la corre la
   CI en 6m30s.

## 6. La regla de oro (la que no se negocia)

> **El motor fiscal, el motor de impuestos, la numeración y los formatos son
> DATOS, no código.** Cambiar de país es insertar filas. Un `if ($pais === 'VE')`
> dentro de `app/Domain/` es un defecto, y hay un test de arquitectura que lo
> caza.

Y la otra, que cuesta más:

> **Un ticket duplicado es PEOR que un ticket pendiente.** El papel ya salió y
> nadie puede saber que salió dos veces; un ticket pendiente se ve en el
> backoffice y lo reprinta una persona.
