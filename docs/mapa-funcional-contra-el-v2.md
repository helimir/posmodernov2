# El mapa funcional del legacy contra el v2: qué función falta

> **Qué es este documento**: la respuesta a la pregunta que nadie había hecho
> todavía: **¿el v2 trae todo lo que el legacy traía, que es lo que el cliente
> pagó?** El legacy tiene un mapa funcional verificado contra su código
> (`D:\htdocs\pos_moderno\Documentacion\mapa-funcional.md`, 1 550 líneas). Este
> documento lo recorre entero y lo enfrenta, **función por función**, contra el
> código del v2.
>
> **Fecha**: 2026-12-24 · **Unidad**: F3-63 del change `fase0-fundaciones` ·
> **Alcance**: auditoría de sólo lectura. No se implementa nada de lo que falte.
>
> **Fuentes** (las dos, y sólo las dos):
>
> - El legacy: `D:\htdocs\pos_moderno\Documentacion\mapa-funcional.md` (§3
>   pantallas, §4 endpoints y menú, §5 permisos, §6 los 94 defectos), contrastado
>   con el código del legacy (`admin/*.php`, `_inc/*.php`).
> - El v2: `routes/` (11 ficheros), `app/Http/Controllers/` (61 clases),
>   `resources/js/pages/` (63 páginas), `app/Domain/` (156 clases),
>   `app/Models/` (82 modelos), `database/migrations/` (95 migraciones),
>   `app/Domain/Auth/Enums/Permission.php` (84 permisos).
>
> **Regla de este documento**: cada afirmación **cita el fichero o la ruta del
> v2** y el apartado del mapa del legacy. Lo que no se pudo verificar está
> marcado como **"no verificado"**. Ningún número sale de una impresión: todos
> salen del recuento de §1, que explica cómo se cuenta para que otro lo repita.

---

## 1. Qué se cuenta y cómo

### 1.1 La unidad de cuenta: la PANTALLA

La unidad de cuenta es **una pantalla del legacy**, es decir un fichero
`admin/*.php` que es una pantalla de negocio. No se cuenta "una función" como
una abstracción: se cuenta **la cosa que el cliente pagaba**, que en el legacy
tiene nombre propio en el disco.

- **90 pantallas** en total: los **95** ficheros de `admin/` menos los **5** que
  no son pantallas de negocio (`header.php`, `footer.php`, `left_sidebar.php`,
  `index.php` —el login— y `logout.php`).
- **85 pantallas usables**: menos las **5** que el propio legacy tenía rotas o
  huérfanas y que el mapa declara así en §4 ("Entradas rotas / huérfanas") y
  §6: `banner.php` (§3.12, §6 #45), `order.php` + `order_edit.php` (§3.6,
  §6 #35-#38), `purchase_edit.php` (§3.10, §6 #39) y `report_pos_overview.php`
  (§3.17, §6 #40).

> **Corrección de una cifra de partida**: el encargo hablaba de "191 rutas web
> y 85 pantallas" en el v2. Las **191 rutas** están verificadas
> (`php artisan route:list --json` → 191). Las **85 pantallas son del LEGACY**
> (90 − 5 huérfanas), no del v2: el v2 tiene **56 pantallas de negocio**
> (**63** ficheros `.tsx` en `resources/js/pages/`, menos **6** de `pages/auth/`
> y menos `welcome.tsx`).
> `docs/estado-del-proyecto-y-plan-de-trabajo.md:39` dice "**55 pantallas**"
> (fechado 2026-12-20): la diferencia de uno con el recuento de aquí es, con
> toda probabilidad, el **panel**, que es un esqueleto. **No verificado** por qué
> aquel documento cuenta 55 y no 56 (S-11).

### 1.2 La segunda verificación: los HANDLERS

La segunda comprobación es sobre los **86** handlers de `_inc/*.php` del legacy
(los ficheros que devuelven JSON o un fragmento HTML). Cada pantalla del legacy
tiene su handler por la receta de 5 ficheros (§2.2 del mapa), así que los dos
recuentos se corroboran: una función está **cubierta** si **o** su pantalla
**o** su handler tienen equivalente en el v2, y está **FALTA** si ninguno de
los dos lo tiene.

De los 86 handlers, **85** son de negocio y **1** (`ecnesil.php`) es el núcleo
ofuscado del legacy (§2.1: "línea 7 = ~26 KB de escapes y goto"), no una
función: queda **no aplica**.

### 1.3 Las tres verificaciones que se hacen en cada función

1. **¿Existe la pantalla?** Se busca por **lo que hace**, no por el nombre: una
   pantalla de reports con sus filtros es la misma función aunque se llame
   distinto. La evidencia es la **ruta** (`routes/*.php`) y la **página**
   (`resources/js/pages/`), con el controlador que las une.
2. **¿Existe la operación?** Se comprueba que la operación write va donde
   tendría que ir (el `CheckoutInput`, el `InstallmentService`, el
   `TransferService`…), no sólo que haya un botón.
3. **¿Lo hace igual, mejor, peor o a propósito?** Una diferencia **a propósito**
   necesita su motivo, y el motivo tiene que estar escrito en el v2 (una
   migración, un ADR, una decisión del plan). Si no está escrito, la diferencia
   es **una diferencia sin motivo declarado**, que es peor que una omisión:
   parece una decisión y no lo es.

### 1.4 Lo que NO se cuenta, y por qué

- Las **columnas** (`dt`) de cada listado: el v2 no tiene DataTables ni
  `aoColumns`; tiene un contrato de props por pantalla. Comparar columnas una
  a una no aporta: lo que importa es **la información que la columna daba**
  (p. ej. "el precio de compra" del producto), y eso sí se comprueba, dentro
  de cada función.
- Los **slugs de permiso**: el v2 tiene un catálogo cerrado de **84** permisos
  en **26** módulos (`app/Domain/Auth/Enums/Permission.php`) contra los ~190
  del legacy; el mapa §5.4 ya dice que los del legacy eran una lista suelta
  con typos y huérfanos. Se comprueba **la capacidad**, no el slug.
- El **menú**: se comprueba que la función sea **alcanzable**, y si el v2 tiene
  una pantalla que no está en el menú se dice (§4, diferencia D-28).

---

## 2. El veredicto, en números

### 2.1 Por pantalla (la cuenta principal)

| | Pantallas | % |
|---|---:|---:|
| **Cubierta** (misma función, misma forma) | **14** | 15,6 % |
| **Cubierta con diferencia** (la función está, pero no igual) | **27** | 30,0 % |
| **FALTA** (no hay ni pantalla ni operación equivalente) | **49** | 54,4 % |
| **Total** | **90** | 100 % |

**Cobertura de la función**: 41 de 90 = **45,6 %**.
**Agueros**: 49 de 90 = **54,4 %**.

### 2.2 Por handler (la corroboración)

| | Handlers | |
|---|---:|---|
| Cubierta | 6 | |
| Cubierta con diferencia | 36 | |
| FALTA | 43 | |
| No aplica (`ecnesil.php`) | 1 | |
| **Total** | **86** | |

**Cobertura**: 42 de 85 = **49,4 %**. Los dos recuentos (45,6 % y 49,4 %)
difieren en **3,8 puntos** (unas 3 pantallas): el hueco **no** es de nombres, es
de módulos enteros.

### 2.3 Los 49 huecos, agrupados

| Bloque | Pantallas que faltan |
|---|---:|
| **A. El panel y la analítica** | 3 |
| **B. Los catálogos maestros** (categorías, marcas, unidades, cajas, alícuotas, formas de pago, monedas) | 7 |
| **C. Los préstamos** | 2 |
| **D. Los pedidos** | 2 |
| **E. El SMS** | 3 |
| **F. La bitácora de cobros y de pagos a proveedor** | 2 |
| **G. Los informes que el legacy entregaba y el v2 no** | 9 |
| **H. El alta de tiendas** (las pantallas que faltan; las de personas son "con diferencia") | 2 |
| **I. Las cuentas del negocio** (categorías de gasto, fuentes de ingreso, cuentas bancarias, balances mensuales) | 6 |
| **J. La configuración que se edita** (traducciones, plantillas, códigos de barras, backups, borrado masivo) | 6 |
| **K. Las fichas y los informes que el legacy tenía** (productos caducados, informe de cuotas, ficha de proveedor, ficha de marca) | 4 |
| **Subtotal de huecos reales** | **46** |
| **L. Las que el mapa declara fuera de alcance** (§2.4) | 3 |
| **Total** | **49** |

Además hay **4 capacidades que faltan dentro de pantallas que sí existen** (el
precio editable en el mostrador, los filtros de la lista de ventas, los portes
y la nota de venta): van en **U-11** y en §4, y **no** suman al total de
pantallas.

### 2.4 Lo que NO es un agujero de corte (5 pantallas)

Cinco de las 49 no son un agujero: el propio mapa las marca para no portarse.

| Pantalla | Por qué no es un agujero |
|---|---|
| `purchase_edit.php` (§3.10, §6 #39) | §7.3: "**Descartar** (duplicado de cotización)". El v2 edita la compra desde `compras`. |
| `report_pos_overview.php` (§3.17, §6 #40) | §7.3: "**Descartar** (clon huérfano de P&G)". |
| `banner.php` (§3.12, §6 #45) | §8.6 lo declara fuera de alcance: "Módulo nuevo, no migración". |
| `order.php` + `order_edit.php` (§3.6) | **NO cuenta como resuelto**: hay un **conflicto entre dos autoridades** (§3.1, U-4). |

Las otras 3 sí están resueltas (`purchase_edit`, `report_pos_overview` y
`banner`). **El hueco real son 46 pantallas**, de las cuales **43** no tienen
ninguna justificación escrita en el v2.

---

## 3. Las FUNCIONES QUE FALTAN

Esta es la parte que importa. Cada bloque lleva: **qué falta**, **qué pasa en
el negocio si sigue faltando**, **la evidencia** y **un nombre de unidad
candidata**. El **nombre de la unidad es una propuesta**: el alcance del corte
no lo decide esta unidad.

### U-1 — El panel que muestra el negocio · **GRAVEDAD ALTA**

| Falta | Legacy | v2 |
|---|---|---|
| El panel (`dashboard.php`, §3.1) | KPIs de facturas, clientes, proveedores y productos (con variante "hoy"); depósito y retiro del día; las 3 últimas transacciones; un gráfico (`_inc/report_collection.php`); una botonera de 9 acciones | `resources/js/pages/dashboard.tsx` **es el esqueleto del starter kit**: 37 líneas de `PlaceholderPattern` y nada más |
| La analítica (`analytics.php`, §3.22) | 4 gráficos de torta (top productos, clientes, proveedores y marcas), resumen de caja, panel de clientes (cumpleaños del día, mejor cliente), ingresos vs gastos, y los 50 últimos accesos | **no hay ninguna ruta** de analítica (`php artisan route:list` → ninguna) |
| El resumen (`report_overview.php`, §3.17) | parciales con KPIs y listas (pestaña ventas / pestaña compras) | **no hay ninguna ruta** |

**Qué pasa en el negocio si sigue faltando**: el cliente entra al sistema y ve
**una pantalla vacía**. Es la primera pantalla de todas y es la que el dueño
mira para saber cómo va el mes. Hoy el v2 tiene 12 reportes y **ninguno
agregado**: no hay un "cómo va el mes" en ninguna parte. Los 20 años de
"analítica" del legacy (§3.22 dice que **no** era un motor analítico: no había
cohortes ni embudos) se reducen a gráficos de torta, y **eso sí se puede
rehacer**. El hueco es de **pantalla**, no de capacidad.

**Evidencia**: `resources/js/pages/dashboard.tsx:1` (`PlaceholderPattern`),
`routes/web.php:108` (la ruta `dashboard` renderiza `dashboard`), y la ausencia
de `analytics` y de `report_overview` en las 191 rutas.

**Unidad candidata**: **F3-64 — El panel del negocio: los KPIs, el resumen y la
analítica.**

### U-2 — Los catálogos maestros se administran · **GRAVEDAD ALTA**

| Falta | Legacy | v2 |
|---|---|---|
| Categorías (`category.php`, §3.12) | alta, edición, borrado, `parent_id`, imagen, slug | `Category` **sólo como selector**: `app/Http/Controllers/CatalogController.php:754` |
| Marcas (`brand.php`) | alta, edición, imagen, por tienda | `Brand` **sólo como selector**: `CatalogController.php:755` |
| Unidades (`unit.php`) | alta, edición | `Unit` **sólo como selector**: `CatalogController.php:756` |
| Cajas (`box.php`) | alta, edición, detalles | `Box` **sólo como selector**: `CatalogController.php:757` |
| Alícuotas (`taxrate.php`) | alta, edición, código, porcentaje | **no hay editor**: `TaxRate` sólo se lee (`TaxRateResolver`) |
| Formas de pago (`pmethod.php`) | alta, edición, **activar/desactivar** | **no hay editor**: `payment_methods` se siembran (`PaymentMethodSeeder`) y los crea `SmokeSaleCommand` (un comando de prueba) |
| Monedas (`currency.php`) | alta, edición, símbolo, decimales | **no hay editor**: `currencies` viene del país (`M01`) |

**Qué pasa en el negocio si sigue faltando**: **el catálogo no se puede
administrar**. El día que el cliente quiera una categoría, una marca, una
unidad, una forma de pago o una alícuota, hay que **tocar la base de datos a
mano**. Y esto **ya está pasando en el corte**: la F3-36 delega en el mantenedor
las **23 filas del catálogo propio del legacy sin equivalencia** (14 categorías
de gasto, 8 ingresos y el medio de pago "VISA"), y **no hay ninguna pantalla
donde declararlas**. La deuda que la F3-36 escribió ("las declara el mantenedor")
depende de esta unidad.

**Evidencia**: `CatalogController.php:734-765` (`selectores()`: los cuatro
catálogos se leen, no se escriben); `Category::create`, `Brand::create`,
`Unit::create`, `Box::create`, `Currency::create`, `PaymentMethod::create`,
`TaxCategory::create` → **0 apariciones** en todo `app/` (verificado por
búsqueda). El único `insert` de `payment_methods` está en
`app/Console/Commands/SmokeSaleCommand.php:892`.

**Unidad candidata**: **F3-65 — Los catálogos maestros se administran: una
pantalla de taxonomías y otra de numeración.**

### U-3 — Los préstamos · **GRAVEDAD MEDIA-ALTA**

| Falta | Legacy | v2 |
|---|---|---|
| Préstamos (`loan.php`, §3.16) | alta con interés, pago, filtros `paid`/`due`, ficha | **no hay código**: las tablas `loans` y `loan_payments` las crea `2026_11_01_000016_create_loans_table.php` y **nadie las lee** |
| Resumen del préstamo (`loan_summary.php`) | ficha + últimos pagos | **no hay código** |

**Qué pasa en el negocio si sigue faltando**: el legacy prestaba dinero a
clientes y lo cobraba en cuotas (con interés simple, §9 decisión 7). **El
cliente pagaba por ese módulo** y en el v2 **no existe**: no hay forma de
prestar ni de cobrar un préstamo. El hueco no es el defecto (el v2 no repite
el P0 #18 ni el #19 porque no tiene el módulo), es **la función**.

**Evidencia**: `database/migrations/2026_11_01_000016_create_loans_table.php`
(las tablas existen) · **no existe** `app/Models/Loan.php` · la única mención de
`loans` en `app/` es un comentario (`app/Domain/Credit/InstallmentService.php:23`).
`exploration-fase3.md:107-108` ya dijo de #18 y #19: "**no entra en este
corte**".

**Unidad candidata**: **F3-66 — Los préstamos del cliente: el módulo que ya
tiene las tablas.**

### U-4 — Los pedidos: un CONFLICTO ENTRE DOS AUTORIDADES · **GRAVEDAD ALTA**

| Authority | Qué dice |
|---|---|
| El mapa del legacy, §3.6 y §9.1 | "los pedidos **son un módulo real en uso**, así que el módulo **se rehace** como entidad de primera clase: estructura propia, máquina de estados propia y conversión a factura funcionando" |
| El v2, `database/migrations/2026_12_05_000004_drop_dead_quotations_trada.php:28-30` | "**Y NO SE PORTA EL `is_order` DEL LEGACY**: la cotizacion y el pedido son COSAS DISTINTAS (una es el documento para el cliente y el otro el carrito del cajero)" |
| El v2, `app/Domain/Pos/HoldingService.php` + `resources/js/pages/pos/index.tsx` | El "pedido en espera" del v2 es **el carrito apartado** (`pos_holdings`), no un pedido comercial |

**Qué pasa en el negocio si sigue faltando**: el legacy usaba `quotation_info`
con `is_order` para dos cosas: la **cotización** (documento para el cliente) y
el **pedido** (documento comercial con estado propio). El v2 ha resuelto la
primera muy bien y ha **borrado la segunda** sin escribir por qué. Si el
cliente usaba el pedido como documento comercial con su propio ciclo de vida
(pedido → factura), esa pantalla **no existe** en el v2.

**Esto no lo decide esta unidad**: es una decisión de alcance. Lo que sí hay que
dejar escrito es que **hay dos autoridades que se contradicen**, y que la del
v2 es **más reciente** pero **no cita** la del mapa.

**Evidencia**: `mapa-funcional.md` §3.6 y §9.1 · la migración citada ·
`exploration-fase3.md:95` lo lista entre "pantallas que el v2 no tiene"
("**pedidos**") sin marcarlo como decisión.

**Unidad candidata**: **F3-67 — Los pedidos: se rehacen, o se declaran fuera de
alcance (decisión del mantenedor + ADR que cite §9.1).**

### U-5 — El SMS y WhatsApp · **GRAVEDAD MEDIA**

| Falta | Legacy | v2 |
|---|---|---|
| Configuración de gateways (`sms_setting.php`, §3.23) | 5 pestañas (Clickatell, Twilio, Msg91, Onnorokomsms, Mimsms) | `sms_providers` existe (`M25`) con `credential_env_prefix`; **no hay pantalla** |
| Envío (`sms_send.php`) | individual y por grupo, con plantillas y cola programada | **no hay gateway, ni job, ni pantalla** |
| Informe (`sms_report.php`) | estados de entrega, reenvío | **no hay pantalla** |

**Qué pasa en el negocio si sigue faltando**: el mapa **decidió** que esto se
conserva: §9 decisión 8 ("¿Se conservan WhatsApp/SMS? **Sí**. Se conserva la
abstracción de gateway; las credenciales pasan a variables de entorno") y §7.1
("La integración SMS (`_inc/sms/`) | Implementación real con 5 gateways | **Se
conserva**"). El v2 tiene **las tablas y el patrón de outbox** (`sms_messages`
como outbox, que además el propio v2 usa como modelo del outbox fiscal,
`exploration-fase3.md:237`) y **cero código que envíe**. La decisión documentada
**no se ha cumplido**: es un módulo con el **esquema sin la función**, el
mismo patrón que la exploración de Fase 3 llamó "dominio huérfano".

**Evidencia**: `database/migrations/2026_11_01_000025_create_languages_and_messages_table.php`
(las 3 tablas) · `app/Models/{SmsProvider,SmsMessage,MessageTemplate}.php`
existen · **cero** apariciones de `SmsMessage` / `SmsProvider` /
`MessageTemplate` fuera de `app/Models/` (verificado: no hay job, no hay
controlador, no hay comando).

**Unidad candidata**: **F3-68 — El SMS: el outbox que envía y las pantallas que
lo mandan y lo vigilan.**

### U-6 — La bitácora de cobros y de pagos a proveedor · **GRAVEDAD MEDIA**

| Falta | Legacy | v2 |
|---|---|---|
| Bitácora de cobros (`sell_log.php`, §3.3) | `id`, fecha, tipo, cliente, medio de pago, usuario, importe | **no hay ninguna pantalla**: `sale_payments` existe y se ve **dentro** de cada venta (`sales/show.tsx`), pero **no hay lista** |
| Bitácora de pagos a proveedor (`purchase_log.php`, §3.10) | id, fecha, tipo, proveedor, medio, usuario, importe | **no hay ninguna pantalla** |
| Informe de pagos de venta (`report_sell_payment.php`) | tipo, ref, medio, nota, importe | **no hay informe** |
| Informe de pagos a proveedor (`report_purchase_payment.php`) | ídem | **no hay informe** |
| Informe de deuda pagada al proveedor (`report_supplier_due_paid.php`) | payments a proveedor con su vista | **no hay informe**: el v2 tiene aging **de clientes** (`reportes/clientes`) y **ninguno de proveedores** |

**Qué pasa en el negocio si sigue faltando**: el contador no puede responder
"¿qué cobré el martes, a quién y con qué medio?" ni "¿qué le he pagado al
proveedor?". El saldo con el proveedor **sí** se ve (`proveedores` muestra
`balance` y `due` derivados: `purchasing/suppliers.tsx:142-143`), pero **no hay
ninguna bitácora** que diga de dónde sale, y **no hay un aging de
proveedores** como sí lo hay de clientes (`reportes/clientes`).

**Evidencia**: `routes/web.php` no tiene ninguna ruta de pagos ni de deuda de
proveedores (las 191 rutas, revisadas) · `reportes/clientes` es el único aging.

**Unidad candidata**: **F3-69 — El libro de cobros y de pagos: las dos
bitácoras y la deuda con el proveedor.**

### U-7 — Los informes que el legacy entregaba y el v2 no · **GRAVEDAD MEDIA**

El legacy tenía **20** informes (§3.17). El v2 tiene **12** pantallas de
reporte (`resources/js/pages/reports/`) y exporta **11** de ellas
(`ReportExportController::reportes()`). Faltan **9** informes:

| Informe que falta | Legacy | Nota |
|---|---|---|
| Ventas por categoría | `report_sell_categorywise.php` | el dropdown §3.17 ofrecía `itemwise` / `categorywise` / `supplierwise` |
| Ventas por proveedor | `report_sell_supplierwise.php` | ídem |
| Compras por producto | `report_purchase_itemwise.php` | |
| Compras por categoría | `report_purchase_categorywise.php` | |
| Compras por proveedor | `report_purchase_supplierwise.php` | |
| Pagos de compra | `report_purchase_payment.php` | (con U-6) |
| Impuesto de las compras | `report_purchase_tax.php` | el legacy lo tenía **a medias**: la pestaña decía "Unavailable Now…" (§6 #61) |
| Recaudación por cobrador | `report_collection.php` | el v2 tiene `reportes/ventas/cajeros` (≈) |
| Resumen de ventas y compras | `report_overview.php` | (con U-1) |

**Qué pasa en el negocio si sigue faltando**: el dueño no puede responder
"¿qué vendí de esta marca?" ni "¿cuánto compré por proveedor?". Con el motor
de reportes ya construido (`app/Domain/Reports/`, 8 clases), estas son
**consultas, no módulos**: es la unidad más barata de la lista.

**Evidencia**: `app/Domain/Reports/` tiene `SalesReport` (por periodo, por
producto, por cajero), `VatByRateReport`, `ProfitAndLossReport`,
`CashBookReport`, `CustomerAgingReport`, `ValuedInventoryReport`,
`TransitAccountReport`, `CashCloseReport` — **no hay** ninguna variante por
categoría, por proveedor ni de compras.

**Unidad candidata**: **F3-70 — Los informes que el legacy entregaba: ventas
por categoría y por proveedor, compras, impuesto de compra y pagos.**

### U-8 — El alta de personas y de tiendas · **GRAVEDAD ALTA**

| Falta | Legacy | v2 |
|---|---|---|
| Alta de usuario (`user.php`, §3.19) | alta con usuario, email, móvil, contraseña, rol, tienda, estado | **no hay alta**: `UserAdministrationController` sólo tiene `index()` (:64) y `updateRole()` (:78) |
| Listado de tiendas (`store.php`, §3.20) | listado con activar tienda | **no hay listado**: sólo el selector de tienda activa (`api/tienda-activa`) |
| Alta de tienda (`store_create.php`, §3.20) | alta con 8 pestañas | **no hay alta**: `Store::create` → **0** apariciones en `app/` |
| Ficha del usuario (`user_profile.php`, §3.19) | sus ventas + el **log de accesos** | hay `reportes/ventas/cajeros` (sus ventas); **el log de accesos no** (`login_logs` existe en `M05`, `_inc/user_log.php` no tiene equivalente) |

**Qué pasa en el negocio si sigue faltando**: **no se puede dar de alta a un
cajero ni abrir una sucursal** sin tocar la base de datos. En el día del corte,
si el cliente tiene dos tiendas y dos cajeros por tienda, eso se hace por SQL.
La exploración de Fase 3 ya lo dijo: "Usuarios y roles | PARCIAL | **asignar sí;
crear no**" (`exploration-fase3.md:79`). Y "instalar un cliente nuevo es una
**tarea de base de datos**" (`exploration-fase3.md:127`).

**Evidencia**: `app/Http/Controllers/UserAdministrationController.php:64,78`
(los dos únicos métodos públicos) · `routes/web.php`: `usuarios.index` y
`api.usuarios.rol.update`, nada más · `Store::create` → 0 en `app/`.

**Unidad candidata**: **F3-71 — Se dan de alta las personas y las tiendas.**

### U-9 — Las cuentas del negocio · **GRAVEDAD MEDIA**

| Falta | Legacy | v2 |
|---|---|---|
| Categorías de gasto (`expense_category.php`, §3.16) | alta, edición, `parent_id`, slug | **no hay alta**: `ExpenseController` las **elige** de una lista (`ExpenseController.php:278`) |
| Fuentes de ingreso (`income_source.php`) | alta, edición, `parent_id`, slug | **no hay alta**: `IncomeController.php:263` las elige |
| Cuentas bancarias (`bank_account.php`) | alta, edición, contacto, saldo inicial | **no hay alta**: `bank_accounts` se siembran (`M20`) |
| Hoja de cuentas (`bank_account_sheet.php`) | saldo por cuenta: depósito, retiro, transferencias, saldo | **no hay**: no hay saldo por cuenta bancaria |
| Gastos del mes (`expense_monthwise.php`) | una columna por categoría + total | **no hay** |
| Ingresos del mes (`income_monthwise.php`) | una columna por fuente + total | **no hay** |

**Qué pasa en el negocio si sigue faltando**: el gasto se registra **con una
categoría que no se puede crear**: hay las que siembran y punto. Y **no se
puede abrir una cuenta bancaria**: las del banco se siembran, con lo que el
puesto "cuenta bancaria" del legacy (`bank_account.php` + `bank_transfer.php`)
queda en el v2 como un movimiento entre cuentas de la **tesorería** — que es
otra cosa (el v2 mueve dinero entre **cuentas contables**, no entre **cuentas
bancarias** del legacy).

**Evidencia**: `app/Http/Controllers/ExpenseController.php:278` y
`IncomeController.php:263` leen las listas; `ExpenseCategory::create` →
**0** en `app/`; `BankAccount::create` → **0** en `app/`; `bank_accounts` la
crea `2026_11_01_000020_add_opening_balance_to_bank_accounts_table.php`.

**Unidad candidata**: **F3-72 — Las cuentas del negocio: categorías de gasto,
fuentes de ingreso, cuentas bancarias y el balance mensual.**

### U-10 — La configuración que se edita · **GRAVEDAD BAJA-MEDIA**

| Falta | Legacy | v2 | Nota |
|---|---|---|---|
| Editor de traducciones (`language.php`, §3.21) | editar `lang_key`/`lang_value` por idioma | **no hay**: `PUT settings/language` cambia el **idioma del usuario**, no el catálogo | el catálogo son **1 622 claves** en la base local (2 idiomas → 3 244 filas) |
| Editor de plantilla de comprobante (`receipt_template.php`) | editor de `postemplatecontent` + CSS con tags `{{ }}` | **no hay**: el comprobante lo compone el perfil fiscal (`app/Domain/Fiscal/ReceiptTemplate.php`) | `pos_templates` existe (`M08`) y **nadie lo lee** |
| Vista previa del comprobante (`preview_receipt.php`) | render de prueba | **no hay** | |
| Hoja de códigos de barras (`barcode_print.php`) | 40/30/24/… por página, campos a elegir | **no hay** | el legacy **tampoco** imprimía códigos de barras en el ESC/POS (`escpos-agente-lan.md:522`) |
| Explorador de ficheros (`filemanager.php`) | componente Angular | **diferencia**: hay `storage/{path}` + subida, pero no explorador | |
| Copia de seguridad (`backup_restore.php`) | exportar / restaurar por pantalla | **diferencia**: hay `BackupCommand` y `RestoreCommand`, **no hay pantalla** | |
| Borrado masivo (`reset.php`, §3.19) | borra ~32 tablas | **no hay** (y no debe haber: el v2 es verde) | |

**Qué pasa en el negocio si sigue faltando**: lo único que **duele de verdad**
es el **editor de traducciones**: el catálogo tiene **1 622 claves** (2 idiomas →
3 244 filas, verificado en la base local) y **sólo se cambia por SQL**. Y el
**editor de la plantilla del comprobante**: el comprobante fiscal lo compone el
perfil fiscal (decisión de diseño correcta: el comprobante es normativo), pero
**el legacy permitía al cliente cambiar el papel**, y el v2 **no da ninguna
puerta**. Si el cliente tenía un ticket con su formato, esa capacidad se perdió.

**Evidencia**: `app/Http/Controllers/Settings/LanguageController.php` — un solo
método, `update()`; `pos_templates` → 0 apariciones en `app/` (sólo el docblock
de `app/Models/PosTemplateStore.php:12`); `resources/js/lib/i18n-areas.json` y
`app/Support/I18n/TranslationCatalog.php` leen, no escriben.

**Unidad candidata**: **F3-73 — La configuración que se edita: el catálogo de
traducciones y la plantilla del papel.**

### U-11 — El mostrador y el catálogo, al nivel de detalle del legacy · **GRAVEDAD ALTA**

Estas cuatro diferencias **no** son módulos que falten: son capacidades que el
legacy tenía **dentro** de una pantalla que el v2 sí tiene. Van en §4, pero
**se listan aquí** porque son las que el cajero nota el primer día.

| Capacidad | Legacy | v2 | Evidencia |
|---|---|---|---|
| **El precio de la línea se puede cambiar** | `change_item_price_while_billing` (preferencia de tienda) + input `#item_price_{{id}}` | **no**: la línea toma `product.sell_price` | `resources/js/pages/pos/index.tsx:558` (`unit_price: line.product.sell_price`) |
| **Filtros y paginación en la lista de ventas** | 6 filtros (hoy/todas/deuda/todas las deudas/pagadas/inactivas) + selector de cliente + DataTables server-side | **ninguno**: `SalesController@index()` **no recibe `Request`** y hace `->limit(50)` | `app/Http/Controllers/SalesController.php:63,80,89` |
| **Portes y otros cargos** | `#shipping-amount` (admite %) y `#others-charge` en el cálculo del total | **no**: `CheckoutInput` no los tiene | `app/Domain/Checkout/CheckoutInput.php` |
| **Nota de venta** | `#invoice-note` | **no**: `CheckoutInput` no la tiene | ídem |

**Qué pasa en el negocio si sigue faltando**: el **precio editable** es el
recargo del mostrador: sin él, el cajero **no puede cerrar la venta** como le
piden. Y la **lista de ventas sin filtros** es, en el día 30, la pantalla por la
que el contador busca la factura de hace tres semanas: **no la encuentra**, porque
la lista sólo enseña las 50 últimas.

**Unidad candidata**: **F3-74 — El mostrador y la lista de ventas, al nivel del
legacy.**

### U-12 — Las 11 unidades, en una línea

| Unidad | Bloque | Gravedad |
|---|---|---|
| F3-64 | U-1 · El panel que muestra el negocio | ALTA |
| F3-65 | U-2 · Los catálogos maestros se administran | ALTA |
| F3-66 | U-3 · Los préstamos del cliente | MEDIA-ALTA |
| F3-67 | U-4 · Los pedidos: **decisión del mantenedor** | ALTA |
| F3-68 | U-5 · El SMS | MEDIA |
| F3-69 | U-6 · El libro de cobros y de pagos | MEDIA |
| F3-70 | U-7 · Los informes que faltan | MEDIA |
| F3-71 | U-8 · El alta de personas y de tiendas | ALTA |
| F3-72 | U-9 · Las cuentas del negocio | MEDIA |
| F3-73 | U-10 · La configuración que se edita | BAJA-MEDIA |
| F3-74 | U-11 · El mostrador y la lista de ventas | ALTA |

Los **nombres** son una propuesta de esta auditoría; el **alcance del corte**
no lo decide esta unidad.

---

## 4. Las diferencias que importan

Las **27** pantallas "cubiertas con diferencia". Se agrupan por lo que cambia;
cada una cita su evidencia.

| # | Pantalla del legacy | Qué hace el v2 | ¿Mejor, peor o a propósito? | Evidencia |
|---|---|---|---|---|
| D-1 | `pos.php` (§3.2) | El precio de la línea **no** se edita; no hay portes, otros cargos ni nota; el impuesto **no** lo calcula el navegador | **Peor** en 4 capacidades (U-11); **mejor** en el impuesto (se elimina el P0 #13) | `pos/index.tsx:558` · `CheckoutInput.php` · `TaxCalculator` |
| D-2 | `invoice.php` (§3.3) | Sin filtros, sin paginación, sin búsqueda; tope de 50 | **Peor** (U-11) | `SalesController.php:63,80,89` |
| D-3 | `view_invoice.php` (§3.3) | El comprobante es **fiscal** (`comprobantes/{documento}`), con QR, control, entrega por correo y consulta pública por token | **Mejor**, y a propósito (la decisión fiscal es del change) | `ReceiptController`, `PublicReceiptToken`, `ReceiptDelivery` |
| D-4 | `stock_alert.php` (§4) | `reportes/stock` con un **umbral global** de `config/pos.php`, no `alert_quantity` por producto | **A propósito**, pero **sin motivo escrito**: el legacy ajustaba el umbral por producto | `StockReportController.php:79` · `products` **no** tiene `alert_quantity` |
| D-5 | `expired.php` (§4) | **No existe** el concepto: `products` no tiene `expiry_date` | **A propósito**, sin motivo escrito (el legacy sí lo tenía y el menú lo ofrecía) | `2026_11_01_000008_create_catalog_tables.php` |
| D-6 | `customer_transaction.php` (§3.9) | El extracto vive **dentro de la ficha del cliente** (`clientes/{id}`) | **Mejor** (menos pantallas, misma información) | `CustomerController.php:519` (`'entries' => el extracto`) |
| D-7 | `customer_profile.php` (§3.14) | La ficha del cliente es una pantalla, y el extracto es su parte inferior | **Mejor** | `resources/js/pages/customers/show.tsx` |
| D-8 | `quotation_edit.php` (§3.4) | La cotización emitida **no se edita**: se cancela con motivo y se emite otra | **A propósito** (F3-37: "una cotización emitida no se cambia") | `apply-progress.md` §F3-37 |
| D-9 | `installment_payment.php` (§3.8) | El cobro de cuota vive en la pantalla de planes (`cuotas`) y en la del cliente | **Mejor** | `credit/installments.tsx` · `api/cuotas/{cuota}/cobro` |
| D-10 | `purchase.php` (§3.10) | La compra no tiene **edición**: se anula con motivo; la devolución repone el lote exacto | **A propósito** (F3-04) | `PurchaseService` · `LotReturner` |
| D-11 | `product.php` (§3.12) | Sin imágenes, sin acciones masivas, sin papelera; el stock **no** se edita a mano (es caché de los lotes) | **A propósito** en el stock; **peor** en imágenes y masivas | `CatalogController.php:48` ("EL STOCK NO SE EDITA A MANO") · `product_images` → **0** usos en `app/` |
| D-12 | `product_details.php` (§3.12) | La ficha muestra el stock y los precios por tienda, pero **no** el registro de lotes ni el gráfico | **Peor** | `catalog/form.tsx` |
| D-13 | `import_product.php` (§3.12) | La importación es del **catálogo del legacy** (`ops:extract-legacy-catalogue` / `ops:import-legacy-catalogue`), por código, y es idempotente | **A propósito** (F3-36) y **mejor**: identifica por código, no borra la ficha de la tienda | `app/Domain/Cutover/LegacyCatalogueImporter.php` |
| D-14 | `printer.php` (§3.12) | `impresion/impresoras` es de verdad (alta, edición, destinos, prueba de conexión) | **Mejor** | `PrintAdministrationController` |
| D-15 | `bank_transfer.php` (§3.16) | El movimiento bancario tiene `from`/`to` y cada lado puede ser efectivo o banco | **Mejor** (cubre depósito, retiro y transferencia en un movimiento) | `BankMovementController.php:288-291` |
| D-16 | `report_collection.php` (§3.17) | `reportes/ventas/cajeros` | **A propósito**, parecido | `SalesReportController.php:66` |
| D-17 | `report_customer_due_collection.php` (§3.17) | `reportes/clientes` (aging) | **Mejor** (el aging es más útil que la lista de cobros) | `CustomerAgingReport` |
| D-18 | `report_sell_tax.php` (§3.17) | `reportes/iva` | **Mejor**: el IVA sale de los **comprobantes**, no de los porcentajes recalculados | `VatByRateReport` |
| D-19 | `report_tax_overview.php` (§3.17) | `reportes/iva` (por alícuota); la pestaña de compras del legacy **no** estaba implementada | **Mejor** que la mitad del legacy | `VatByRateReport` |
| D-20 | `report_stock.php` (§3.17) | `reportes/inventario` (valorado) + `reportes/stock` (bajo) | **Mejor** (el P0 #63 no se repite: el precio de compra no se muestra en el informe de stock bajo) | `ValuedInventoryReport` · `StockReportController` |
| D-21 | `report_profit_and_loss.php` (§3.17) | `reportes/resultados`: el resultado sale del **libro**, no de `income_sources.profitable` | **Mejor** (el P0 #66 no se repite) | `ProfitAndLossReport` |
| D-22 | `report_income_and_expense.php` (§3.17) | `reportes/resultados` + `reportes/libro-caja` | **Mejor** (el P0 #65 no se repite: el gasto sale de `expenses`) | `ExpenseService` · `CashBookReport` |
| D-23 | `giftcard_topup.php` (§3.18) | El libro de la tarjeta **es** la verdad; no se borra una recarga | **Mejor**: el P0 #20 es estructuralmente imposible | `GiftCardService` · `apply-progress.md` §F3-34 |
| D-24 | `user.php` (§3.19) | Se **asignan** roles; **no se crean** usuarios (U-8) | **Peor** | `UserAdministrationController.php:64,78` |
| D-25 | `user_profile.php` (§3.19) | Sus ventas: sí (`reportes/ventas/cajeros`). El **log de accesos**: no | **A propósito** para las ventas; **peor** para el log | `login_logs` en `M05`, sin pantalla |
| D-26 | `user_preference.php` (§3.19) | Idioma y apariencia en `settings/appearance`; el panel del POS y el patrón **no** | **A propósito** (el v2 no tiene panel configurable) | `resources/js/layouts/settings/layout.tsx:11-36` |
| D-27 | `store_single.php` (§3.20) | `settings/store` edita **2 de 17** columnas de `store_settings` (los dos umbrales) | **Peor** (`exploration-fase3.md:84`: "**2 de 17 columnas** con puerta") | `Settings/StoreController.php:159` (`updateOrInsert`) |

### 4.1 Dos diferencias que no son del legacy, pero son del v2

| # | Qué | Evidencia |
|---|---|---|
| D-28 | **Dos pantallas del v2 no están en el menú**: el plan de cuentas (`contabilidad/cuentas`) y la auditoría (`contabilidad/auditoria`). Se llegan por URL | `resources/js/components/app-sidebar.tsx:41-282` (40 entradas; ninguna es `contabilidad.cuentas` ni `contabilidad.auditoria`) |
| D-29 | **El informe de stock bajo no se exporta**: `ReportExportController::reportes()` declara 11 y el low-stock no está | `app/Http/Controllers/Reports/ReportExportController.php:59-72` |

---

## 5. Los 94 defectos del §6: qué arrastra el v2

La pregunta es: **de los 94 defectos del legacy, ¿cuáles son funcionalidades
que el v2 no cubre y por tanto arrastra el defecto?** Hay tres respuestas
posibles y se separan:

- **RESUELTO**: el v2 tiene la función **y** no repite el defecto.
- **ARRASTRADO**: la función que lo producía **no existe** en el v2 → el
  defecto sigue ahí **para el negocio** (no porque el v2 lo repita, sino
  porque la capacidad que lo causaba falta).
- **NO VERIFICADO**: no se ha podido comprobar.

### 5.1 El recuento

| Bloque | RESUELTO | ARRASTRADO (la función no existe) | NO VERIFICADO |
|---|---:|---:|---:|
| **P0** (1-24) | 20 | **4** (#7, #18, #19, #23) | 0 |
| **P1** (25-34) | 8 | **2** (#31, #34) | 0 |
| **P2** (35-94) | 46 | **14** | 0 |
| **Total** | **74** | **20** | **0** |

### 5.2 Lo primero, y es lo bueno: **el v2 no repite NINGÚN P0**

De los 24 P0 del legacy, **ninguno** está reproducido en el v2. Se comprobó uno
por uno:

| # | Defecto del legacy (§6) | Por qué no se repite en el v2 | Evidencia |
|---|---|---|---|
| 1 | `createInvoice()` escribe 8+ tablas **sin transacción** | El checkout es **una transacción** | `app/Domain/Checkout/CheckoutService.php:138` |
| 2 | `UPDATE installment_orders` **sin `WHERE invoice_id`** | El plan de cuotas es **una fila** y el cobro va por id | `InstallmentService.php:129` |
| 3 | `UPDATE selling_price` **sin `store_id`** | El cobro imputa en **la tienda del cobro** | `CustomerPaymentService.php:88` |
| 4 | Cascada de cuotas sobre 8 tablas **sin transacción** | Todo el plan y su cobro, transaccional | `InstallmentPlanService.php:138` · `InstallmentCollectionService.php:124` |
| 5 | `UPDATE customers` **sin `WHERE`** | No existe esa escritura | `CustomerController` con Eloquent y FK |
| 6 | `editPreference()` **reescribe `_init.php`** | El v2 no tiene `_init.php`; `store_settings` es tipado | `2026_11_01_000004_create_stores_table.php` |
| 8 | El gasto suma a `total_deposit` | El saldo se **deriva de los asientos** | `app/Domain/Accounting/LedgerWriter.php:87` |
| 9 | Borrar una compra revierte **un** `item_id` | La compra se anula y la devolución repone el **lote exacto** | `LotReturner.php:56` |
| 10 | La devolución actualiza `purchase_item` con dos claves | Idem (un lote exacto, una clave) | `LotReturner.php:56` |
| 11 | `customer_to_store.due` puede quedar **negativa** | El libro del cliente es la verdad | `CustomerBalanceService.php:540` |
| 12 | El FIFO **no ordena por antigüedad** | `ORDER BY received_at ASC, id ASC` | `LotFifoAllocator.php:87` |
| 13 | El impuesto se calcula sobre el **precio de catálogo** | El motor calcula sobre el **precio cobrado** | `app/Domain/Checkout/CheckoutLineInput.php` ("el PRECIO COBRADO") |
| 14 | `$capital` puede ser 0 → división por cero | `BigDecimal`; no hay división por el capital | `app/Domain/Tax/TaxCalculator.php` |
| 15 | Al vender una cotización no se borran sus líneas | La cotización emitida **no se cambia**: se cancela | `apply-progress.md` §F3-37 |
| 16 | La transferencia al destino **omite `brand_id`** | La marca es del **maestro** (`products`), no del puente: `product_stores` **no tiene** `brand_id` | `2026_11_01_000009_create_bridge_tables.php` · `TransferService.php:851` |
| 17 | Una transferencia de N ítems genera **N** cabeceras | **Una** cabecera | `TransferService.php:149` |
| 20 | Borrar una tarjeta genera **dos retiros** | La tarjeta **se cancela**; el libro es la verdad | `apply-progress.md` §F3-34 |
| 21 | `editGiftcard` no actualiza `value` ni `balance` | El saldo es la **suma del libro**; no se edita a mano | `GiftCardService` |
| 22 | `editPreference()` **reemplaza** el blob | `updateOrInsert` por clave, tipado | `Settings/StoreController.php:159` |
| 24 | `selling_item.tax` (porcentaje) junto a `item_tax` (importe) | `sale_items.tax_rate_snapshot` + `tax_amount`; `sale_totals.tax_total` | `2026_11_01_000011_create_sales_tables.php` |

### 5.3 Los **20** que el v2 arrastra

No los arrastra **por repetir el defecto**: los arrastra **porque la función
que lo causaba no existe**. Éstos son los que el cliente sigue sin tener.

| # | Gravedad | Defecto | Por qué lo arrastra | Unidad |
|---|---|---|---|---|
| **#7** | **P0** | `reset.php`: SQL por concatenación + borrado masivo de ~32 tablas | El módulo de borrado masivo **no existe** (ni debe existir: el v2 es verde; `ops:` lo resuelve por familias) | U-10 / F3-73 |
| **#18** | **P0** | `editLoan` no recalcula `amount`, `interest`, `payable`, `due` | El módulo de préstamos **no existe** | U-3 / F3-66 |
| **#19** | **P0** | El pago de un préstamo valida `paid <= due` **sin transacción** → sobrepago concurrente | Ídem | U-3 / F3-66 |
| **#23** | P0 | El selector de clientes de la bitácora de cobros usa un campo inexistente | La bitácora de cobros **no existe** (y con ella, el selector) | U-6 / F3-69 |
| **#31** | P1 | Credenciales de gateway **en claro** en la base de datos | El esquema **está arreglado** (`sms_providers.credential_env_prefix`, secreto por entorno) pero el **módulo de SMS no existe**: nadie introduce la credencial, así que nadie la filtra | U-5 / F3-68 |
| **#34** | P1 | `backup_restore.php` con `&&` entre `backup` y `restore` | **No hay pantalla** de backup (hay comandos) | U-10 / F3-73 |
| **#45** | P2 | `banner.php` huérfano, con `hide_colums` desplazado | **Fuera de alcance declarado** (§8.6) → **no es un agujero** | — |
| **#52** | P2 | `!$x < 0` es un no-op (importación XLS) | **No hay importación XLS** (la del v2 es la del catálogo del legacy) | U-2 / F3-65 |
| **#61** | P2 | La pestaña de impuestos de compras dice "Unavailable Now…" | **No hay informe de impuesto de compras** | U-7 / F3-70 |
| **#74** | P2 | La vista previa del comprobante sale con datos vacíos | **No hay vista previa** | U-10 / F3-73 |
| **#75** | P2 | `$request->get['template_id']` sin `isset` | Ídem | U-10 / F3-73 |
| **#76** | P2 | `<option value="40">` siempre `selected` | **No hay hoja de códigos de barras** | U-10 / F3-73 |
| **#77** | P2 | Typo `button_dublicate_entry`; acciones por query string | **No hay editor de traducciones** | U-10 / F3-73 |
| **#84** | P2 | Slugs de vista y handler incompatibles (`loan_summary`) | **No hay módulo de préstamos** | U-3 / F3-66 |
| **#85** | P2 | El envío de SMS es **síncrono** en el POST | **No hay envío de SMS** | U-5 / F3-68 |
| **#86** | P2 | `PROCEEDSCHEDULESMS` sólo para 2 de 5 gateways | Ídem | U-5 / F3-68 |
| **#87** | P2 | `WHERE type='mimsms'` vs. la fila `'Mimsms'` | Ídem | U-5 / F3-68 |
| **#88** | P2 | El rango de fechas del informe SMS se arma por concatenación | Ídem | U-5 / F3-68 |
| **#89** | P2 | N+1: 3 consultas por celda y día en los informes mensuales | **No hay informes mensuales** (el motor de reportes hace una consulta por informe) | U-9 / F3-72 |
| **#91** | P2 | `store_create.php` fuerza `deposit_account_id = 1` | **No hay alta de tienda** | U-8 / F3-71 |

**Los 3 P0 arrastrados** (#7, #18, #19) son, exactamente, los tres módulos que
faltan: el borrado masivo (que no debe existir), los préstamos (que sí) y …
los préstamos (que sí). **Ninguno de los tres es un defecto que el v2 repita**:
son funciones ausentes.

### 5.4 El §6 ya triado por el propio v2 (coherencia)

`exploration-fase3.md:98-113` ya hizo esta triage en 2026-11-23 y coincide:
resuelve #2, #3, #4 (F3-05) y #9 (F3-04), y deja #15, #18, #19, #20 y #21
"fuera de este corte". **Este documento actualiza esa triage**: #15, #20 y #21
**ya están resueltos** (F3-03 y F3-34 los cerraron), y **#18 y #19 siguen
abiertos** porque el módulo de préstamos nunca se abrió.

---

## 6. Los supuestos

Cada supuesto dice **qué se|Verificó o no**, y **qué pasa si es falso**.

| # | Supuesto | Verificación | Si es falso |
|---|---|---|---|
| S-1 | La **unidad de cuenta** es la pantalla del legacy (90) y no el handler (86) | El mapa §3 organiza por pantalla; §4 lista endpoints | El recuento de §2.1 cambia de base y el **veredicto en números** hay que rehacerlo; las 49 funciones que faltan **no** cambian (son las mismas pantallas) |
| S-2 | De las **5 pantallas huérfanas** del legacy, **3** están declaradas fuera de alcance (`banner`, `purchase_edit`, `report_pos_overview`) y **2** (`order`, `order_edit`) siguen contando como hueco | Mapa §4 "Entradas rotas / huérfanas", §7.3, §8.6 y la migración `2026_12_05_000004` | Si `order` y `order_edit` **no** contaban (si el módulo de pedidos no se usaba en el negocio real), el hueco baja de **49 a 47** y U-4 desaparece |
| S-3 | Ningún módulo del legacy está **oculto** dentro de una pantalla del v2 sin ser alcanzable (p. ej. el extracto dentro de la ficha del cliente **sí** es alcanzable) | Cada "cubierta" cita la ruta y la página | Si un módulo está oculto y no se puede llegar a él, pasa a "cubierta con diferencia" y el hueco sube |
| S-4 | El **esquema sin la función** (loans, `pos_templates`, `sms_*`) **no** cuenta como cobertura | El v2 lo llama "el ESQUEMA sin la FUNCION" (`2026_12_05_000004`:27) | Los préstamos, el SMS y la plantilla pasarían a "cubiertas" y el recuento de huecos baja de 49 a 46 |
| S-5 | Los **comandos de consola** (`BackupCommand`, `RestoreCommand`, `ops:*`) **no** cubren una pantalla de negocio | El legacy no tenía consola para esto (su `cron.php` sólo hace backup) | El backup/restaurar pasaría a "cubierto con diferencia" (la diferencia es "por consola, no por pantalla") |
| S-6 | La **ausencia de rutas** es prueba suficiente de que una función no existe | Las 191 rutas se sacaron con `php artisan route:list --json` y se revisaron una a una | Si hay una pantalla que se sirve por otra vía (un `Inertia::render` sin ruta con nombre), el recuento sube |
| S-7 | Los **21 legacy** endpoints de SMS y los **5 gateways** siguen siendo una función que el cliente paga | Mapa §9 decisión 8 y §7.1 | Si el cliente nunca usó el SMS, U-5 baja de gravedad a "BAJA" (sigue siendo un hueco) |
| S-8 | Las **columnas** (`dt`) del legacy no se comparan una a una | El v2 no tiene DataTables; el §1.4 lo explica | Si el cliente dependía de una columna concreta (p. ej. "beneficio por producto"), habría que revisar **dentro** de cada función |
| S-9 | El **mapa del legacy** describe el legacy **deployed**, no el del dump | El mapa dice "verificado en el código y en el esquema real" | Las cifras de pantallas podrían cambiar; **las conclusiones** (los módulos que faltan) no |
| S-10 | La **decisión de no portar los pedidos** (M31) es **deliberada** | La migración lo escribe como razón | Si fue un descuido y no una decisión, U-4 pasa a "falta sin justificar" y **sube** de gravedad |
| S-11 | El recuento de **56 pantallas de negocio** del v2 es el bueno, y el "55" de `docs/estado-del-proyecto-y-plan-de-trabajo.md:39` cuenta una menos | 63 ficheros `.tsx` − 6 de `auth/` − `welcome.tsx` = 56 | Si el panel no cuenta como pantalla, son 55; **ningún número de §2 depende de esto** (el recuento del legacy es el que da el veredicto) |

### 6.1 Lo que este documento NO afirma

- **No** dice que el v2 esté mal hecho. Dice que **le faltan módulos**, y que
  la mayoría de los que faltan **no se habían escrito**.
- **No** decide el alcance del corte. Las 11 unidades propuestas son
  **nombres**, no un plan.
- **No** comprueba la **calidad** de lo que el v2 sí trae: comprueba que la
  función existe y que la diferencia está escrita.

---

## 7. Las deudas que quedan con nombre

Las deudas que este documento **añade** a las que ya viven en
`apply-progress.md`. Todas tienen nombre, y ninguna se ha resuelto en esta
unidad.

| Deuda | Qué es | Dónde |
|---|---|---|
| **DEU-1 · EL PANEL ES UN ESQUELETO** | `resources/js/pages/dashboard.tsx` renderiza el `PlaceholderPattern` del starter kit: **37 líneas** y **cero** información. La primera pantalla del sistema está vacía | `resources/js/pages/dashboard.tsx` |
| **DEU-2 · NO SE PUEDE DAR DE ALTA A NADIE NI A NINGUNA TIENDA** | `UserAdministrationController` sólo asigna roles; `Store::create` no existe en `app/` | `app/Http/Controllers/UserAdministrationController.php` |
| **DEU-3 · LOS CATÁLOGOS MAESTROS NO SE ADMINISTRAN** | 7 catálogos del legacy son **selectores** en el v2 | `app/Http/Controllers/CatalogController.php:734-765` |
| **DEU-4 · LA LISTA DE VENTAS NO TIENE FILTROS NI PAGINACIÓN** | `SalesController@index()` no recibe `Request` y corta en 50 | `app/Http/Controllers/SalesController.php:63,80,89` |
| **DEU-5 · EL PRECIO DE LA LÍNEA NO SE PUEDE CAMBIAR EN EL MOSTRADOR** | El legacy sí (`change_item_price_while_billing`) | `resources/js/pages/pos/index.tsx:558` |
| **DEU-6 · LOS PRÉSTAMOS TIENEN TABLAS Y NADA MÁS** | `M16` creó `loans` y `loan_payments`; **nadie** las lee | `database/migrations/2026_11_01_000016_create_loans_table.php` |
| **DEU-7 · EL SMS TIENE TABLAS Y NADA MÁS** | `M25` creó las 3 tablas del outbox; **nadie** envía | `database/migrations/2026_11_01_000025_create_languages_and_messages_table.php` |
| **DEU-8 · LOS PEDIDOS: DOS AUTORIDADES QUE SE CONTRADICEN** | El mapa §9.1 dice que se rehacen; `M31` dice que no se portan. **Ninguna cita a la otra** | `mapa-funcional.md` §9.1 vs. `2026_12_05_000004_drop_dead_quotations_trada.php:28` |
| **DEU-9 · EL CATÁLOGO DEL LEGACY NO SE PUEDE EDITAR** | 23 filas sin equivalencia las declara el mantenedor, y **no hay pantalla** donde declararlas (deuda ya escrita en la F3-36, que depende de D-3) | `apply-progress.md` §F3-36 |
| **DEU-10 · EL CATÁLOGO DE PRODUCTO NO TIENE PUERTA** | El precio por tienda **sí**; las categorías, marcas, unidades y cajas del legacy **no** | `app/Http/Controllers/CatalogController.php:734-765` |
| **DEU-11 · DOS PANTALLAS DEL v2 NO ESTÁN EN EL MENÚ** | El plan de cuentas y la auditoría se llegan por URL | `resources/js/components/app-sidebar.tsx:41-282` |
| **DEU-12 · EL INFORME DE STOCK BAJO NO SE EXPORTA** | `ReportExportController::reportes()` declara 11 y no está el low-stock | `app/Http/Controllers/Reports/ReportExportController.php:59-72` |
| **DEU-13 · EL INFORME DE PRODUCTOS NO PIDE IMÁGENES** | `product_images` existe (`M08`) y **nadie** la lee; el legacy tenía la pestaña "Images" | `2026_11_01_000008_create_catalog_tables.php` |

---

## 8. Cómo repetir este recuento

Para que otro lo repita y obtenga las mismas cifras:

```bash
# 1. Las 90 pantallas del legacy (95 ficheros - 5 de layout)
ls D:/htdocs/pos_moderno/admin/*.php | wc -l          # 95
#    y borrar de la lista: header footer left_sidebar index logout  -> 90

# 2. Las 86 pantallas del v2 (ficheros .tsx) y las 191 rutas
cd D:/htdocs/pos-moderno-v2
php artisan route:list --json | php -r '$d=json_decode(file_get_contents("php://stdin"),true);echo count($d),"\n";'
find resources/js/pages -name '*.tsx' | wc -l          # 63

# 3. Que un catálogo maestro NO se pueda crear (la prueba de la U-2)
grep -rn "Category::create\|Brand::create\|Unit::create\|Box::create\|PaymentMethod::create" app/ | wc -l   # 0

# 4. Que el panel sea un esqueleto
grep -c "PlaceholderPattern" resources/js/pages/dashboard.tsx     # 3

# 5. Que la lista de ventas no tenga filtros ni paginación
grep -n "public function index" app/Http/Controllers/SalesController.php   # sin Request
grep -n "LIMITE" app/Http/Controllers/SalesController.php                 # 50

# 6. Que las tablas de préstamos y de SMS no tengan código
grep -rn "loans\|loan_payments" app/ | wc -l     # 0 (sólo un comentario)
grep -rn "SmsMessage\|SmsProvider" app/ | wc -l   # sólo app/Models/

# 7. Que las escrituras del dominio sean transaccionales
grep -rn -- "->transaction(" app/Domain/ | wc -l  # 52
```

Cada punto del §3 y del §4 se comprobó con estas o con la lectura del fichero
citado. **Lo que no se verificó** está marcado como tal en §6.

---

## 9. Resumen para el mantenedor

| Pregunta | Respuesta |
|---|---|
| ¿Trae el v2 todo lo que el legacy traía? | **No.** Faltan **49 de 90** pantallas del legacy (**54 %**) |
| ¿Cuántas funciones quedan por decidir? | **11 unidades candidatas** (§3), de las que **3** son de gravedad **ALTA** (el panel, los catálogos maestros, el alta de personas y tiendas) |
| ¿El v2 repite algún defecto del legacy? | **No.** De los 24 P0, **ninguno** se reproduce (§5.2). Los 20 que "arrastra" (§5.3) son **funciones ausentes**, no bugs repetidos |
| ¿Lo que el v2 hace, lo hace bien? | En el **dominio**, sí: 52 fronteras transaccionales, FIFO con `ORDER BY`, el impuesto sobre el precio cobrado, el saldo derivado del libro |
| ¿Lo que el v2 hace, lo hace al nivel de detalle del legacy? | **No siempre**: la lista de ventas no tiene filtros (D-2), el precio de la línea no se edita (D-1), no hay imágenes de producto (D-11), no hay formas de pago ni categorías administrables (U-2) |
| ¿Hay un conflicto entre las dos autoridades? | **Sí, uno**: los pedidos (§3.1, U-4). El mapa §9.1 dice que se rehacen; `M31` dice que no se portan. **Ninguna cita a la otra** |
| ¿Qué es lo primero? | El **panel** (DEU-1): es la primera pantalla del sistema y está vacía |
