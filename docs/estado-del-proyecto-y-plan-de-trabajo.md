# Estado del proyecto y plan de trabajo

> **Qué es este documento**: el mapa de dónde está el proyecto, qué falta y en
> qué orden. Está pensado para que lo pueda leer alguien que no estuvo (ni
> siquiera yo la próxima semana) y sepa por dónde empezar.
> **Fecha**: 2026-12-02 · **Alcance**: el greenfield que sustituye al legacy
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
| Pruebas | 242 ficheros de test | 95 pruebas (xUnit) |

El **agente** es el que hace que el sistema funcione en el mostrador: el
servidor compone el ticket en ESC/POS, lo **congela** y lo deja en su cola; el
agente lo escribe en la impresora. **El servidor genera; el agente solo
escribe.** La regla del canal entero está en `docs/adr/0005-bytes-escpos-en-el-servidor.md`.

## 2. El estado, con números

| | |
|---|---|
| **Tareas del plan** | **194 de 194 cerradas** (0 abiertas) |
| **Specs** | 44 requisitos + 48 escenarios, los 10 cumplidos |
| **Repositorio** | 71 migraciones · 78 modelos · 110 clases de dominio · 55 pantallas |
| **PRs** | 97 (los 6 de esta sesión: #185, #187, #189, #191, #193, #195) · **0 abiertas** |
| **Issues** | **0 abiertas** (las 3 que quedaban eran obsoletas y se cerraron con su evidencia) |
| **Deudas con nombre** | **48**, todas escritas en `tasks.md` y `apply-progress.md` |
| **Suite** | En verde. La CI la corre entera en 6m30s; **en local tarda 66 minutos** |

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
  escáneres atan el código al dato en las dos direcciones.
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

### 3.4 Las deudas con nombre (48)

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

El resto (el coste del catálogo por página, la caché vieja ante una escritura
por SQL, la ventana de 30 días sin puerta técnica en el legacy, la
asincronía de la importación, los literales dentro de expresiones JavaScript,
la auditoría de la entrega, los comandos de consola sin traducir…) está en
`apply-progress.md`, **una lista con nombre**.

### 3.5 Un hueco que la prueba de extremo a extremo destapó (y sigue abierto)

**El canal fiscal propio NO está sembrado**, así que **la demo no puede emitir
comprobantes**:

- El perfil fiscal del demo **no tiene entorno de emisión**
  (`fiscal_profile_environments` sin sembrar) → el canal **no se puede
  resolver** → `RuntimeException: el canal fiscal no se puede resolver`.
- Y con el entorno creado a mano, la venta de prueba (`ops:smoke-sale`) deja
  **el número reservado y SIN borrador del comprobante**: 4 ventas, 8
  reservas, **0 documentos**. El checkout llama al outbox
  (`CheckoutService:432`), pero el borrador no aparece en ese camino — y las
  verificaciones del comando dan **verde sin comprobarlo**.
- **Los seeders tienen que sembrar el entorno del canal propio**, y hay que
  averiguar por qué el borrador no queda en el camino de la demo (los tests de
  la CI pasan, así que el camino probado y el de la demo **no son el mismo**).

Esto **no bloquea el código**: bloquea el **ensayo del corte**, que es lo que
necesita el cliente para la fecha.

## 4. El plan de trabajo

### 4.1 Ahora mismo (sin ninguna dependencia externa)

| # | Unidad | Por qué | Tamaño |
|---|---|---|---|
| 1 | **El seed del entorno del canal fiscal** + el borrador de la venta de prueba | Sin esto **no hay ensayo del corte** ni demo que facture | ~300 l |
| 2 | **Los caminos del proveedor y de la cuenta bancaria al estado operativo** | Desbloquean el día del corte | ~600 l |
| 3 | **El asiento de corrección** del desfase | Hoy el desfase se dice y sale con código 1; corregirlo es de dominio | ~400 l |
| 4 | **El dominio habla códigos** (47 `errorMsg` → excepciones tipadas) | El último «copy en castellano» que llega al usuario | ~700 l |
| 5 | **Un E2E del flujo del cajero** (Playwright) | El repo **no tiene E2E**, y la CI ya cazó un defecto que solo existía en el navegador | ~400 l + CI |
| 6 | **La guía de despliegue** (VirtualHost, worker, planificador, usuarios reales) | El README la lista como faltante | un documento |
| 7 | **D9 de la i18n** (los literales dentro de expresiones JS) + el coste del catálogo por página | Las dos deudas de la i18n que ni el código ni los escáneres cubren | ~400 l |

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
