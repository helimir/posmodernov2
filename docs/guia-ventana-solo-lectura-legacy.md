# La ventana de solo lectura del legacy: cómo se hace el corte

- **Ámbito**: Fase 3 — F3-14 (el corte con el legacy, preparado), F3-15 (los
  saldos certificados llegan al estado operativo), F3-20 (el desfase del
  asiento se corrige con un asiento nuevo), **F3-35 (el corte, ENSAYABLE:
  las cifras se sacan con un script y el día se ejecuta entero)** y **F3-36 (el
  CATÁLOGO del legacy: los productos y sus precios pasan al v2)**
- **Estado**: la **FECHA DEL CORTE ESTÁ EN BLANCO** (ver §7). Se decide al desplegar.
- **Decisiones del mantenedor que esta guía aplica**: la ventana es de **30 días**
  (D1); **la dirección financiera del cliente** certifica los cuatro saldos (D2);
  el **mantenedor escribe el aviso y el cliente lo envía** (D3); el apagado del
  `sync.php` del legacy es un **paso manual con evidencia fechada** (D4); y la
  cifra del **stock son DOS números** —la cantidad y el **valor**, que lo
  certifica la dirección financiera del cliente porque el legacy solo tiene el
  contador— (F3-15).

---

## 1. El histórico NO se migra, y el v2 arranca en cero

**Decidido el 2026-11-22: el histórico no se migra.**

El historial del negocio (las ventas, las compras, los gastos, los movimientos de
caja y los comprobantes anteriores al corte) **no se copia al v2**. Se queda donde
está: en el legacy, que sigue en pie durante la ventana de solo lectura.

El v2 **arranca en cero**. En su base no hay ni una venta de antes del corte. Lo
único con lo que arranca es con los **saldos certificados** a la fecha del corte:

| Familia | Qué es | Dónde vive en el v2 |
|---|---|---|
| `stock` | Las existencias por tienda y producto: la **cantidad** (la del contador) y el **valor** (que el legacy no tiene) | `opening_balances` |
| `customer_balance` | El saldo y la deuda de cada cliente, por tienda | `opening_balances` |
| `supplier_balance` | El saldo y la deuda de cada proveedor, por tienda | `opening_balances` |
| `cash` | El saldo de cada cuenta bancaria, por cuenta y tienda | `opening_balances` |

**Y EL CATÁLOGO NO ES UN SALDO**: es el **catálogo** (los productos con su
categoría, su marca, su unidad, su impuesto y **su precio por tienda**), y se
carga con su **propia importación** (§4.10). El stock es cosa de los saldos; el
catálogo es cosa del catálogo, y **una cantidad de stock sin el producto al que
pertenece no es nada**.

**POR QUÉ NO SE MIGRA**: un histórico migrado a medias es peor que un histórico
que se consulta donde está. En el momento del corte hay dos cosas que no se
pueden tener a la vez: o el v2 tiene las ventas de antes (y entonces el
inventario, la caja y la deuda del cliente son un problema de migración, con
miles de filas que cuadran o no cuadran), o el v2 no las tiene (y entonces
nadie mira un solo dato viejo por error). **El corte elige la segunda**: el v2
nace con la foto del corte y sin historia. La historia se consulta en el legacy.

**Y LA FECHA NO SE FIJA AHORA**: se decide AL DESPLEGAR, cuando el cliente
certifique los saldos (§7). Esta guía está escrita para que ese día sea
mecánico, no para fijar el día.

---

## 2. La ventana de 30 días

Desde el corte, el legacy queda **en solo lectura durante 30 días** (D1).

### Lo que SÍ se puede hacer en el legacy durante la ventana

- **Consultar** ventas, compras, gastos, ingresos, movimientos de caja y
  comprobantes anteriores al corte.
- **Consultar** saldos: existencias, cuentas por cobrar y cuentas por pagar.
- **Imprimir** y **exportar** reportes del histórico.
- **Responder** preguntas de clientes y del contador sobre operaciones ya
  ocurridas.

### Lo que NO se puede hacer en el legacy durante la ventana

- **Vender.** Ninguna venta nueva en el legacy.
- **Comprar** ni registrar entradas de mercancia.
- **Registrar gastos ni ingresos.**
- **Emitir comprobantes** en el legacy.
- **Mover caja**: ni movimientos de caja, ni arqueos, ni notas de crédito de la caja.
- **Sincronizar**: el `sync.php` del legacy está apagado (§6).

**POR QUÉ NO SE VENDE**: el legacy pasa de ser la caja a ser el archivo. Si se
vende en el legacy, esa venta **no está en el v2**, y los saldos que el cliente
certificó dejan de cuadrar el primer día — que es exactamente lo que el corte
existe para evitar. Un corte con dos sistemas vendiendo es un corte que no corta
nada.

**EL PLAZO**: los 30 días son un plazo de **consulta**, no de operación. Al
cumplirse, el legacy se apaga (o se archiva) y el histórico pasa a ser un
respaldo.

---

## 3. No se mezclan bases

**La regla, en una línea**: si la pregunta es de **antes** del corte, se pregunta
al **legacy**; si es de **después**, se pregunta al **v2**. **Nunca se comparan
las dos bases.**

| La pregunta es sobre… | Se pregunta a |
|---|---|
| Una venta de enero, una compra de marzo, el saldo de un cliente al 31 de mayo | El **legacy** (solo lectura) |
| Las ventas de ayer, la caja de hoy, el stock de ahora | El **v2** |
| Un número de factura viejo frente a uno nuevo | **Ninguno**: no se comparan |

**POR QUÉ**: comparar cifras de dos bases distintas produce dos verdades, y la
que "cuadra" no es la que tiene los datos. Mezclar el histórico con lo nuevo
inventa saldos que no existen en ninguna de las dos bases. El v2 es
íntegro desde su fecha de corte y el legacy es íntegro hasta ella; **cada uno
contesta por su periodo**.

---

## 4. El checklist de los cuatro saldos

El checklist es **la hoja que se firma**: dice, por tienda y por familia, cuántos
saldos hay, cómo se llama cada entidad, con qué importe y con qué fecha, y
**quién lo certificó y cuándo**.

### 4.1 El comando

```bash
php artisan ops:opening-balances-checklist          # la hoja que se imprime y se firma
php artisan ops:opening-balances-checklist --json   # la evidencia que se adjunta al acta
```

**Lo que imprime**, por tienda y por familia:

```
Checklist de los saldos de apertura: los cuatro saldos que hay que certificar antes del corte con el legacy.

Tienda #1: Sucursal Centro
  SALDO DE STOCK: 1 saldo (certificados: 0, pendientes: 1, sin cargar: 0)
    Producto: Café molido | Cantidad: 12.0000 | Valor: 30.0000 | Fecha del saldo: 2026-12-01 | PENDIENTE DE CERTIFICAR
  SALDO DE CLIENTE: 1 saldo (certificados: 1, pendientes: 0, sin cargar: 0)
    Cliente: Ana Pérez | Importe: -150.0000 | Fecha del saldo: 2026-12-01 | Certificado por: Rosa Medina el 2026-12-01 06:17
  SALDO DE PROVEEDOR: 1 saldo (certificados: 1, pendientes: 0, sin cargar: 0)
    Proveedor: Distribuidora del Centro | Importe: 40.0000 | Fecha del saldo: 2026-12-01 | Certificado por: Rosa Medina el 2026-12-01 06:17
  SALDO DE CAJA: 1 saldo (certificados: 1, pendientes: 0, sin cargar: 0)
    Cuenta bancaria: Cuenta corriente principal | Importe: 2500.0000 | Fecha del saldo: 2026-12-01 | Certificado por: Rosa Medina el 2026-12-01 06:17

Saldos: 4 | Certificados: 4 | Pendientes: 0 | Sin cargar: 0
Todos los saldos estan certificados: el corte con el legacy puede hacerse.
```

**Los TRES estados de un saldo**, porque son tres hechos distintos:

| Estado | Qué significa | En el texto |
|---|---|---|
| `certified` | Hay saldo, con `certified_at` **y** `certified_by` | `Certificado por: <nombre> el <fecha y hora>` |
| `pending` | Hay saldo, pero sin certificar | `PENDIENTE DE CERTIFICAR` |
| `missing` | **No hay saldo**: todavía no se ha cargado en el v2 | `SIN SALDO CARGADO` |

**El tercero es el que hace que el checklist sirva.** Un checklist que mirara
solo las filas de `opening_balances` —o solo el estado operativo de la tienda—
diría "no hay nada" el día del corte, y el corte pasaría sin que nadie hubiera
mirado un solo saldo. El checklist **une** las dos cosas: lo que el negocio
tiene (stock, deuda, cuenta de caja) **y** lo que ya está cargado. Por eso un
v2 recién desplegado (que no tiene ni stock ni deudas porque arranca en cero)
sí ve los saldos que el fichero trajo.

### 4.2 El código de salida es el veredicto

| Código | Qué dice |
|---|---|
| `0` | Todos los saldos de las tiendas activas están certificados: **el corte puede hacerse** |
| distinto de `0` | Hay saldos sin certificar o sin cargar: **el corte NO puede hacerse** |

Los comprobantes son el código de salida: el comando no pregunta, verifica.

**LO QUE BLOQUEA ES EL VEREDICTO DEL COMANDO, NO EL ARRANQUE**: lo que impide el
corte es que `ops:check-opening-balances` **no salga con código 0**. La
certificación es la condición del corte, y su forma de comprobarse es ese
código de salida.

### 4.3 La evidencia

La salida `--json` es la evidencia que se archiva con el acta: es **un JSON y
nada más** (ni una línea de texto alrededor). Esta es la **salida real** del
comando, con un saldo por familia, tal y como sale:

```json
{
    "generated_at": "2026-12-01T06:17:48+00:00",
    "stores": [
        {
            "id": 117,
            "name": "Sucursal Centro",
            "families": [
                {
                    "kind": "stock",
                    "label": "saldo de stock",
                    "entity_type": "product",
                    "entity_label": "Producto",
                    "count": 1,
                    "certified": 1,
                    "pending": 0,
                    "missing": 0,
                    "balances": [
                        {
                            "entity_type": "product",
                            "entity_id": 92,
                            "entity_name": "Café molido",
                            "amount": "30.0000",
                            "quantity": "12.0000",
                            "as_of": "2026-12-01",
                            "certified_at": "2026-12-01T06:17:48+00:00",
                            "certified_by": "Rosa Medina",
                            "certified_by_id": 73,
                            "status": "certified"
                        }
                    ]
                },
                {
                    "kind": "customer_balance",
                    "label": "saldo de cliente",
                    "entity_type": "customer",
                    "entity_label": "Cliente",
                    "count": 1,
                    "certified": 1,
                    "pending": 0,
                    "missing": 0,
                    "balances": [
                        {
                            "entity_type": "customer",
                            "entity_id": 6,
                            "entity_name": "Ana Pérez",
                            "amount": "-150.0000",
                            "as_of": "2026-12-01",
                            "certified_at": "2026-12-01T06:17:48+00:00",
                            "certified_by": "Rosa Medina",
                            "certified_by_id": 73,
                            "status": "certified"
                        }
                    ]
                },
                {
                    "kind": "supplier_balance",
                    "label": "saldo de proveedor",
                    "entity_type": "supplier",
                    "entity_label": "Proveedor",
                    "count": 1,
                    "certified": 1,
                    "pending": 0,
                    "missing": 0,
                    "balances": [
                        {
                            "entity_type": "supplier",
                            "entity_id": 4,
                            "entity_name": "Distribuidora del Centro",
                            "amount": "40.0000",
                            "as_of": "2026-12-01",
                            "certified_at": "2026-12-01T06:17:48+00:00",
                            "certified_by": "Rosa Medina",
                            "certified_by_id": 73,
                            "status": "certified"
                        }
                    ]
                },
                {
                    "kind": "cash",
                    "label": "saldo de caja",
                    "entity_type": "bank_account",
                    "entity_label": "Cuenta bancaria",
                    "count": 1,
                    "certified": 1,
                    "pending": 0,
                    "missing": 0,
                    "balances": [
                        {
                            "entity_type": "bank_account",
                            "entity_id": 151,
                            "entity_name": "Cuenta corriente principal",
                            "amount": "2500.0000",
                            "as_of": "2026-12-01",
                            "certified_at": "2026-12-01T06:17:48+00:00",
                            "certified_by": "Rosa Medina",
                            "certified_by_id": 73,
                            "status": "certified"
                        }
                    ]
                }
            ]
        }
    ],
    "summary": {
        "stores": 1,
        "balances": 4,
        "certified": 4,
        "pending": 0,
        "missing": 0
    },
    "certified": true
}
```

### 4.4 De dónde sale la cifra de cada familia

**ESTA TABLA ES LA QUE HACE QUE EL DÍA DEL CORTE NO SEA UNA ADIVINANZA.** Cada
familia tiene su cifra en el legacy, y **el signo no siempre es el mismo**: el
legacy guarda el crédito del cliente y su deuda en **dos columnas sin signo**, y
el v2 guarda **una sola cantidad con signo y de sentido contrario**.

| Familia | De dónde sale la cifra en el legacy | Con qué signo se carga en el v2 |
|---|---|---|
| `stock` | `product_to_store.quantity_in_stock` (`BASE DE DATOS/pos_moderno.sql:4285`). Es un **CONTADOR**, no un saldo: lo suma la compra (`_inc/purchase.php:255`), lo resta la venta (`_inc/model/invoice.php:294`), lo suma la devolución (`_inc/sell_return.php:207`) y lo mueven las transferencias (`_inc/transfer.php:66` y `_inc/transfer.php:119`). | **La CANTIDAD, el mismo**: la de existencias, positiva. **Y EL VALOR NO LO TIENE EL LEGACY**: el legacy no guarda el valor del inventario (no hay precio del stock guardado en ningun sitio), asi que el valor lo **certifica la dirección financiera del cliente**, con la cifra que le da el negocio. En el v2 la cifra del stock son **DOS números**: la cantidad (columna `quantity`) y el valor (columna `amount`). |
| `customer_balance` | `customer_to_store.balance` (`pos_moderno.sql:543`) **y** `customer_to_store.due` (`pos_moderno.sql:544`), las dos **`UNSIGNED`**. `balance` es el **crédito que el cliente tiene con la tienda**: la venta a crédito lo **descuenta** (`_inc/model/invoice.php:322`) y el cobro lo **suma** (`_inc/customer.php:110`). `due` es **lo que debe** (`_inc/model/invoice.php:180`). Se leen en `_inc/model/customer.php:325` y `:334`. | **El signo se INVIERTE**: **`v2 = due - balance`**. El legacy con `balance = 50, due = 0` (el cliente debe 50) se carga como **−50** en el v2 (crédito a favor); con `balance = 0, due = 30` (debe 30) se carga como **+30**. El v2 tiene **una** cantidad con signo: positivo = el cliente debe (`due() = max(0, saldo)`, `app/Domain/Credit/CustomerBalanceService.php:73`). |
| `supplier_balance` | `supplier_to_store.balance` (`pos_moderno.sql:5252`), **con signo** (no lleva `UNSIGNED`, a diferencia de las dos del cliente): lo **suma** la compra (`_inc/purchase.php:313`), lo **resta** el pago al proveedor (`_inc/purchase_payment.php:90`) y lo **resta** la devolución (`_inc/purchase_return.php:234`). Positivo = lo que la **tienda** debe al proveedor. | **El mismo sentido** (positivo = deuda con el proveedor), pero **acotado a cero**: **`v2 = max(0, balance)`**. El v2 no representa el anticipo (un proveedor al que se le pagó de más): su saldo es una deuda, y una deuda no es negativa (`app/Domain/Purchasing/SupplierService.php:130`). Lo que el legacy haya pagado de más de la deuda **no se traslada**: hay que decirlo en voz alta el día del corte. |
| `cash` | `bank_account_to_store` **NO tiene columna de saldo**: son contadores `deposit`, `withdraw`, `transfer_from_other` y `transfer_to_other` (`pos_moderno.sql:66-69`). El legacy deriva el saldo en `_inc/model/bankaccount.php:139`: **`balance = (deposit + transfer_from_other) − (withdraw + transfer_to_other)`**. | **El mismo**: **`v2 = (deposit + transfer_from_other) − (withdraw + transfer_to_other)`**, positivo = la cuenta tiene dinero. |

**Y EL CÓDIGO QUE VIAJA CON LA CIFRA** es el que el v2 entiende (la columna
`entity_code` del CSV): el **código del producto** (`products.p_code`), el
**identificativo del cliente** (`customers.customer_id`) y del **proveedor**
(`suppliers.sup_id`, **no** su `code_name`, que es un código y no el
identificador), y el **nombre de la cuenta bancaria** (`bank_accounts.account_name`).
**NO es el id de la fila del legacy** (`c2s_id`, `s2s_id`, `ba2s`, el `id` de
`product_to_store`): esos son del legacy y el v2 no los entiende.

**Y UNA DEUDA CON NOMBRE**: el legacy **no tiene documento fiscal** ni de sus
clientes ni de sus proveedores (su formulario no tiene ese campo), así que el
identificativo que viaja es el del legacy (un número). El v2 lo guarda en
`customers.tax_id` y `suppliers.tax_id`, y **esa correspondencia es del
mantenedor**: el catálogo del v2 tiene que llevar el identificativo del legacy
para que las cifras se resuelvan (§7).

**DOS TRAMPAS DEL LEGACY, POR QUÉ LAS CIFRAS SE SACAN CON UNA CONSULTA Y NO A
OJO**:

- **El `due` del cliente puede quedar NEGATIVO**: una devolución de venta resta
  al `due` sin piso (`_inc/sell_return.php:284`), y la columna es `UNSIGNED`. La
  cifra del cliente se saca con una consulta (`due - balance`), no copiándola de
  una pantalla.
- **El stock del legacy es un CONTADOR que puede descuadrar**: al borrar una
  factura el stock se devuelve a mano y **sin transacción** (`_inc/invoice.php:79`).
  Por eso la cifra que se certifica es la que ve el cliente, y el v2 vuelve a
  contarla desde **sus** lotes.
- **Y UNA TERCERA, QUE NO ESTA EN EL LISTADO: LA RESTA DEL CLIENTE, EN EL SQL,
  DA CERO**. Las columnas `balance` y `due` son `DECIMAL(25,4) UNSIGNED`, y en
  el motor del legacy (MariaDB 10.4, comprobado contra el legacy de
  demostración) **la resta de dos decimales sin signo que sale negativa se
  recorta a CERO**: `due - balance` escrito en el SQL devuelve `0.0000` para un
  cliente con 697 de crédito. O sea: la regla "el valor del cliente es
  `due - balance`" es cierta, pero SOLO si la resta se hace sobre valores **con
  signo**. Por eso el script de extracción (§4.4.1) trae las columnas **crudas**
  y la aritmética la hace el v2, con `BigDecimal`: el signo del v2 no puede
  depender de cómo el motor del legacy trate un `UNSIGNED`.

### 4.4.1 Las cifras se SACAN con un script: `ops:extract-legacy-balances`

**LA GUÍA DICE DE DÓNDE SALE CADA CIFRA, PERO NO HABÍA CON QUE SACARLAS**: cada
quien las sacaba a mano, de una pantalla del legacy o de un `tinker`, y el día
del corte las teclea. Una cifra copiada a mano es una cifra que nadie ha
contrastado, y un día que depende de teclear cifras no es un día **mecánico**.

```bash
# Las CUATRO familias del legacy, al CSV que el import del v2 espera:
php artisan ops:extract-legacy-balances \
    --store=1 \
    --out=cifras.csv \
    --as-of=2026-12-01 \
    --stock-values=valores-del-stock.csv
```

| Opción | Qué es |
|---|---|
| `--store=<id>` | **La tienda del LEGACY** (no la del v2: son dos espacios de identificadores) |
| `--out=<csv>` | El fichero de salida. **No pisa** una extracción anterior (hace falta `--force`) |
| `--as-of=<AAAA-MM-DD>` | La fecha del saldo: la del corte. Por defecto, hoy |
| `--stock-values=<csv>` | **Los VALORES del stock, que el legacy NO tiene** (§4.4.2) |

**LO QUE HACE**, con las consultas **exactas** de la tabla de §4.4 (una por
familia, contra el MySQL del legacy):

- **el stock**: `product_to_store.quantity_in_stock` (la CANTIDAD, tal cual: es
  un contador y no se "arregla"), con el código del producto;
- **los clientes**: `customer_to_store.balance` y `customer_to_store.due`, con
  el identificativo del cliente;
- **los proveedores**: `supplier_to_store.balance`, con el identificativo del
  proveedor;
- **las cuentas bancarias**: los cuatro contadores de
  `bank_account_to_store` (`deposit`, `withdraw`, `transfer_from_other`,
  `transfer_to_other`), con el nombre de la cuenta.

**Y LA SALIDA es el CSV que el import espera** (`kind,entity_code,quantity,
amount,as_of`), con las reglas de signo del v2 ya aplicadas: el cliente con
`due - balance` y el signo invertido, el proveedor con `max(0, balance)`, la
cuenta con sus cuatro contadores.

**Y LOS ANTICIPOS SE DICEN EN VOZ ALTA**: un proveedor al que el legacy pagó de
más (su saldo negativo) se carga con **cero** (el v2 no representa un anticipo:
su saldo es una deuda, y una deuda no es negativa), y el comando **lo dice**,
porque lo que el legacy pagó de más no se traslada y eso tiene que saberlo
alguien.

#### 4.4.2 El VALOR del stock: lo que el legacy NO tiene

**EL LEGACY SOLO TIENE EL CONTADOR de existencias**: del valor del inventario no
tiene nada (no hay ningún precio del stock guardado en ningún sitio). Por eso
**el valor lo certifica la dirección financiera del cliente**, y el script lo
recibe de un **fichero** (`--stock-values`), no de una pantalla:

```csv
code,value
84719278,1234.5000
93376297,1500.0000
```

**SIN ESE FICHERO LOS SALDOS DE STOCK NO SALEN**: el importe va **vacío** (un
valor de cero sería **certificar un cero**, que es justo las dos verdades que
el corte evita) y el comando sale con **código 1** diciendo qué productos
faltan. El fichero de salida se escribe igual, para que las **cantidades** (que
el legacy sí tiene) no se pierdan.

**Y LA CONEXIÓN AL LEGACY** es la suya, con sus propias credenciales
(`LEGACY_DB_HOST`, `LEGACY_DB_PORT`, `LEGACY_DB_DATABASE`, `LEGACY_DB_USERNAME`,
`LEGACY_DB_PASSWORD`). El v2 **nunca escribe** en el legacy: es de solo
lectura, y el legacy nunca habla con el v2.

**Y EL ENSAYO PUEDE HACER ESTA EXTRACCIÓN**: con `--legacy`, el
`ops:cutover-dry-run` extrae las cifras del legacy y ensaya el día con esa
extracción (§Anexo.1). La extracción es uno de los dos pasos del corte que
**no se ensayan**, y así sí se ensayan.

### 4.5 Cómo se CARGAN los saldos: `ops:import-opening-balances`

Los saldos **se cargan de un fichero**, no a mano: la familia de stock escala con
el catalogo (cientos de productos), y el día del corte no puede depender de que
alguien escriba un `tinker` por producto.

```bash
php artisan ops:import-opening-balances --store=<id> --file=<csv>
```

**Y ESE FICHERO LO PRODUCE EL SCRIPT DE EXTRACCIÓN** (§4.4.1): el fichero que
sale de `ops:extract-legacy-balances` es **exactamente** el que este comando
se come. No hay que "adaptar" uno al otro: la prueba de ida y vuelta es el
ensayo del día (§Anexo).

El fichero es un CSV con **`kind,entity_code,quantity,amount,as_of`**:


```csv
kind,entity_code,quantity,amount,as_of
stock,CAFE-001,12.0000,30.0000,2026-12-01
customer_balance,VEN-001,,-150.0000,2026-12-01
supplier_balance,SUP-001,,40.0000,2026-12-01
cash,Cuenta corriente principal,,2500.0000,2026-12-01
```

| Columna | Qué es |
|---|---|
| `kind` | La familia: `stock`, `customer_balance`, `supplier_balance` o `cash` |
| `entity_code` | El **código de la entidad**: el del producto (`products.code`), el **identificativo fiscal** del cliente o del proveedor (`customers.tax_id`, `suppliers.tax_id`) y el **nombre** de la cuenta bancaria (`bank_accounts.name`, que es como se nombra en el legacy y la única columna que está siempre: el número de cuenta suele estar vacío) |
| `quantity` | La **cantidad**, y **solo del stock**: la del contador del legacy. En las otras tres familias va **vacía** (su `amount` es dinero, y una cantidad no es dinero) |
| `amount` | El importe, **como texto decimal y CON su signo** (ver §4.4). En el stock es el **valor** certificado |
| `as_of` | La fecha del saldo (`AAAA-MM-DD`), la del corte |

**LA CIFRA DEL STOCK SON DOS NÚMEROS, Y POR QUÉ**: el legacy solo tiene el
CONTADOR de existencias (`quantity_in_stock`); del valor del inventario no
tiene nada. El `amount` de las otras tres familias es dinero, y el del stock
también: el **valor** que certifica la dirección financiera del cliente. Por
eso el stock tiene su propia columna de cantidad, y el esquema lo vigila: el
stock **exige** su cantidad y las otras tres familias la **prohíben** (como
los CHECK de `kind`, que ya exigían su FK y prohibían las otras tres).

**LO QUE VALIDA**:

- que la **entidad existe** en el catálogo, y que el `kind` corresponde a esa
  entidad (un código de producto no se busca entre clientes);
- que la entidad **tiene ficha en la tienda**: el saldo es por (tienda,
  entidad), y una entidad que no está en la tienda no tiene un saldo en esa
  tienda;
- que el **importe es un decimal válido** y la **fecha es una fecha válida**;
- que el **stock trae su cantidad** (y que las otras familias **no** la
  traigan);
- que el saldo **no duplica** uno ya cargado (el índice único parcial lo
  prohibe).

**LA IMPORTACIÓN ES ATÓMICA**: un error en una línea **aborta el fichero
entero** (o entra todo el fichero o no entra nada). Un saldo que **ya está
cargado** se **salta** y se dice, en vez de pisarlo: una cifra (o una firma)
ajena no se pisa.

**LO QUE NO HACE**: la importación **no borra** y **no sobrescribe**. Para
corregir una cifra cargada hay que borrarla (y volver a importarla) o
corregirla a mano: es una decisión, y un comando que la tome por su cuenta
sería una sorpresa.

### 4.6 Cómo se FIRMAN los saldos: `ops:certify-opening-balances`

La **firma** la firma una persona (la dirección financiera del cliente), pero el
**acto de escribir esa firma** es de la aplicación:

```bash
# Primero, lo que va a pasar (no escribe NADA):
php artisan ops:certify-opening-balances --store=<id> --by=<user-id>

# Y luego, la firma:
php artisan ops:certify-opening-balances --store=<id> --by=<user-id> --confirm
```

| Opción | Qué es |
|---|---|
| `--store=<id>` | **Obligatoria**: la tienda |
| `--by=<user-id>` | **Obligatoria**: el usuario del v2 que firma (`certified_by` es una clave foránea a `users`) |
| `--kind=<kind>` | Opcional: la familia a firmar. Por defecto, **las cuatro** |
| `--confirm` | **Obligatoria para escribir**: sin ella el comando dice **QUÉ va a certificar** y no escribe nada. Una firma no se da por accidente |

**LO QUE CERTIFICA**: **solo** los saldos `pending`. **Nunca** uno `missing` (un
saldo que no está cargado no se certifica: certificarlo sería certificar un
cero, que es justo las dos verdades que el corte evita) y **nunca** uno ya
certificado (la firma es de una persona, y otra persona no la pisa).

**EL CÓDIGO DE SALIDA ES EL VEREDICTO DE LA TIENDA**: cero cuando a esa tienda
no le queda ningún saldo pendiente de resolver (ni sin firmar ni sin cargar),
que es el mismo veredicto que da `ops:check-opening-balances`.

### 4.7 La puerta del arranque

`ops:check-opening-balances` es la puerta operativa: **mientras haya un saldo
sin certificar, su código de salida es distinto de cero**, y el comando NOMA lo
que falta. Los dos comandos (la puerta y el checklist) leen **los mismos
requisitos** (la misma verdad, no dos copias): por eso el checklist y la puerta
nunca discrepan.

### 4.8 Lo que la firma NO hace… y lo que el ACTA NO es

**LA FIRMA DEJA LAS CIFRAS EN `opening_balances`, CON SU FECHA Y SU RESPONSABLE:
ESO ES EL ACTA DEL CORTE.** Pero el estado operativo del v2 es **DERIVADO de
hechos** (los lotes, el mini-libro del cliente, el libro contable), y las
cifras del acta **no son hechos**: por eso hay un comando que las convierte.

```bash
php artisan ops:apply-opening-balances --store=<id> --confirm
```

| Qué | Cómo llega al estado operativo del v2 |
|---|---|
| La **caja** | La **partida** se teclea al abrir el cajón (`cash_registers.opening_balance`) y el motor escribe el asiento de apertura. **El camino existe** |
| El **stock** | El **LOTE DE APERTURA** (`inventory_lots` con `origin = 'opening'`): la cantidad certificada es la que entra, el coste unitario sale del **valor** certificado (valor ÷ cantidad) y la fecha del lote es la de la cifra certificada. **El camino existe**: `ops:apply-opening-balances` |
| El **crédito y la deuda del cliente** | El **MOVIMIENTO DE APERTURA** del mini-libro (`customer_ledger_entries` con `type = 'opening'`), con el importe **CON SU SIGNO** (positivo = el cliente debe, negativo = la tienda le debe). El `adjustment` no servía: suma el valor **absoluto**, y un ajuste no es un saldo de partida. **El camino existe**: `ops:apply-opening-balances` |
| El **asiento contable** | **Uno por tienda y familia**, con la **línea neta** y del tipo `opening_balance` que ya existía en el catálogo: el stock **DEBE** las existencias y **ABONA** el capital; los clientes van a la **cartera** (DEBE o HABER, según el signo) contra el capital. El detalle por producto y por cliente vive en los lotes y en el mini-libro. **El camino existe**: `ops:apply-opening-balances` |
| El **saldo del proveedor** | El **MOVIMIENTO DE APERTURA** del libro del proveedor (`supplier_ledger_entries`, con `type = 'opening'`), con el importe **CON SU SIGNO** (positivo = la tienda debe). La derivación del saldo del proveedor lo **suma**: la cifra certificada sobrevive a la compra siguiente. **El camino existe**: `ops:apply-opening-balances` |
| El **saldo de la cuenta bancaria** | Su **asiento** en la cuenta donde vive ese dinero: la que declara la cuenta bancaria (`bank_account_stores.account_code`), y la de la caja del plan si no declara ninguna. **El camino existe**: `ops:apply-opening-balances` |

**EL COMANDO ES IDEMPOTENTE**: el día del corte se puede correr dos veces, y
aplicarlos dos veces sería cargar el stock dos veces. Un lote de apertura y un
movimiento de apertura son **uno** por par (tienda, entidad), y el asiento es
**uno** por tienda y familia (un índice único parcial de la base lo
prohíbe). La segunda vez, el comando **lo dice** ("la tienda ya está
aplicada") y no duplica nada.

**Y EL ASIENTO YA ESCRITO NO SE REESCRIBE, PERO SU DESFASE SE DICE Y SE
CORRIGE**: un asiento es un **hecho**, y un hecho no se reescribe. Pero si
**después** de la primera aplicación se certifica un saldo más, la línea neta
de la familia deja de cuadrar con los asientos de la familia, mientras que el
estado operativo (los lotes y el mini-libro) **ya tiene la cifra nueva**: eso
son dos verdades. El comando las **dice** (imprime las dos cifras) y sale con
**código distinto de cero**.

**LO QUE EL COMANDO NO HACE**: aplica **solo** los saldos **certificados**
(con `certified_at` **y** `certified_by`). Un saldo sin firma es un saldo que
la dirección financiera todavía no ha firmado, y el comando lo dice en vez de
aplicarlo.

### 4.9 Cómo se CORRIGE el desfase: `ops:correct-opening-balances`

La corrección es un **asiento nuevo**, no una reescritura: el asiento de
apertura sigue en el libro, con su importe y sus líneas intactos, y al lado
aparece **otro** asiento con la diferencia.

```bash
# Primero, lo que va a pasar (no escribe NADA):
php artisan ops:correct-opening-balances --store=<id> --reason="<motivo>"

# Y luego, la corrección:
php artisan ops:correct-opening-balances --store=<id> --reason="<motivo>" --confirm
```

| Opción | Qué es |
|---|---|
| `--store=<id>` | **Obligatoria**: la tienda |
| `--reason="..."` | **Obligatoria**: el motivo de la corrección. Una corrección sin motivo es un cambio de hecho sin explicación, y el motivo queda escrito en la descripción del asiento **y** en la auditoría de negocio |
| `--by=<user-id>` | Opcional: el usuario del v2 que corrige |
| `--confirm` | **Obligatoria para escribir**: sin ella el comando dice **QUÉ va a corregir** y no escribe nada |

**LO QUE HACE**:

- **un asiento NUEVO**, del tipo `opening_balance_correction` del catálogo, con su fecha de negocio de **hoy** (es un hecho nuevo, no el de la apertura que corrige) y con el motivo en su descripción;
- **las MISMAS cuentas** del asiento que corrige, con el **delta**: si el delta es positivo, es un DEBE de la cuenta de la familia, y si es **negativo invierte el debe y el haber**;
- **referencia al asiento que corrige**, y por eso se puede saber de quién es: la familia se mide por la **suma** de sus asientos (el de apertura y sus correcciones).

**Y ES IDEMPOTENTE**: si los asientos de la familia ya cuadran con la línea
neta, el comando dice que **no hay nada que corregir** y no escribe nada. Y
**solo se corrige lo certificado**: un saldo pendiente no entra en la línea
neta, porque una certificación es un acto humano de una persona.

**Y EL COMANDO DE COMPROBACIÓN** (`ops:apply-opening-balances`) compara la
**suma** de los asientos de la familia con la línea neta de ahora: después de
corregir, el desfase es **cero** y el comando sale con **código 0**.

En el guion del día del corte esto no aparece: ahí se cargan, firman y aplican
**todos** los saldos de una vez, y el desfase no llega a existir.

### 4.10 El CATÁLOGO: cómo se saca y cómo se carga

**El catálogo del legacy también se saca con un script y se carga con un
comando**: `ops:extract-legacy-catalogue` y `ops:import-legacy-catalogue`. Y
**va antes que los saldos**: el día del corte el POS tiene que vender, y para
vender hacen falta los productos; el stock lo traen los saldos, y una cantidad
de stock sin el producto al que pertenece no es nada.

#### 4.10.1 Lo que trae el catálogo, y lo que NO trae

| Qué | De dónde sale en el legacy | Dónde vive en el v2 |
|---|---|---|
| Las **categorías** | `categorys.category_slug` (el código) y `categorys.category_name` (el nombre, del cliente) | `categories` (con su jerarquía: el padre viaja como código) |
| Las **marcas** | `brands.code_name` y `brands.brand_name` | `brands` |
| Las **unidades** | `units.code_name` y `units.unit_name` | `units` |
| Los **productos** | `products.p_code`, `products.p_name` y `products.p_type` | `products` |
| El **precio** y el **coste** | `product_to_store.sell_price` y `product_to_store.purchase_price`, **POR TIENDA** | `product_stores.sell_price` y `product_stores.purchase_price` |
| El **impuesto** | `product_to_store.taxrate_id` → `taxrates.code_name`, **POR TIENDA** | `product_stores.tax_category_id` (el override de la tienda) |

**Y LO QUE NO TRAE, Y POR QUÉ**:

- **Las existencias**: el contador de `product_to_store.quantity_in_stock` **no
  se lee**. El stock es cosa de la importación de los saldos (§4.5), y **dos
  fuentes para el stock son dos verdades**: el catálogo trae las DEFINICIONES
  (el producto, su categoría, su marca, su unidad, su impuesto y sus precios) y
  nunca las existencias.
- **La identidad fiscal de la tienda** (el RIF, el régimen, el certificado): el
  legacy trae datos de mentira, y el v2 tiene los suyos. No se tocan.
- **Las series de numeración fiscal**: las tiene el v2, y la numeración es
  atómica: traer las del legacy la rompería.

#### 4.10.2 Los ficheros: uno por familia

```bash
php artisan ops:extract-legacy-catalogue \
    --store=1 \
    --out=catalogo/
```

| Opción | Qué es |
|---|---|
| `--store=<id>` | **La tienda del LEGACY** (no la del v2: son dos espacios de identificadores) |
| `--out=<directorio>` | El directorio de salida. **No pisa** una extracción anterior (hace falta `--force`) |

**LA SALIDA** son **siete CSV, uno por familia**, y cada uno lleva su cabecera,
que es su contrato:

| Fichero | Columnas |
|---|---|
| `categories.csv` | `code,name,parent_code` |
| `brands.csv` | `code,name` |
| `units.csv` | `code,name` |
| `products.csv` | `code,name,type,category_code,brand_code,unit_code,tax_code,price,cost,tax_rate` |
| `expense_categories.csv` | `code,name` |
| `income_sources.csv` | `code,name` |
| `payment_methods.csv` | `code,name` |

**Y LA IDENTIFICACIÓN ES POR CÓDIGO, NO POR ID**: el legacy identifica por id
(el `category_id` de un producto es un id, y el `taxrate_id` también), y el v2
por código. Lo que viaja es el **código de la entidad** (`p_code`,
`category_slug`, `code_name`), nunca el id de la fila del legacy.

**Y LOS PRECIOS**: el legacy los guarda en `float`, y un `float` no es un
dinero. Viajan como **texto decimal con la escala de cuatro decimales** del v2
(`decimal(25,4)`), y el coste es la base del margen.

**Y LO QUE EL LEGACY NO IDENTIFICA, NO SE INVENTA**: un producto **sin código**
no se puede traer (el v2 lo identifica por código), y dos productos con el
**mismo código** no se pueden distinguir. Los dos **se dicen, con su nombre**,
y ninguno se inventa.

#### 4.10.3 Cómo se carga: `ops:import-legacy-catalogue`

```bash
php artisan ops:import-legacy-catalogue --store=1 --dir=catalogo/
```

| Opción | Qué es |
|---|---|
| `--store=<id>` | **La tienda del V2** (obligatoria) |
| `--dir=<directorio>` | El directorio de los CSV (obligatorio): el que produce `ops:extract-legacy-catalogue` |

**LA IMPORTACIÓN RESUELVE O CREA POR CÓDIGO** (la clave natural), de manera que
**el mismo catálogo importado dos veces no duplica nada**: lo actualiza. Y es
**atómica**: un error en una línea aborta el fichero entero (o entra todo el
fichero o no entra nada).

**Y EL CATÁLOGO PROPIO DE LA APLICACIÓN NO SE COPIA: SE TRADUCE.** Las
categorías de gasto, los ingresos y las formas de pago del legacy están en
**INGLÉS**, y el v2 los tiene en **ESPAÑOL**. La importación **no crea** ninguna
fila de esas tres familias: **mapea** cada fila del legacy contra la tabla de
**equivalencias** (`legacy_catalogue_equivalences`, que es **dato sembrado**, no
código), y **lo que no se pudo mapear se dice en voz alta**, porque un nombre
inglés en la interfaz del v2 es un defecto. Los nombres de los productos, de las
categorías, de las marcas y de las unidades son del cliente y **vienen tal
cual**.

| Tabla del legacy | Tabla del v2 | Qué se mapea |
|---|---|---|
| `expense_categorys` | `expense_categories` | La categoría de gasto |
| `income_sources` | `income_sources` | El origen de ingreso |
| `pmethods` | `payment_methods` | El medio de pago (y su **vínculo con la tienda**: sin él, la caja de esa tienda no tiene con qué cobrar) |
| `taxrates` | `tax_categories` | El impuesto: una tasa del legacy es una **categoría** del v2 (el v2 no guarda un porcentaje en el producto) |

**Y EL PORCENTAJE NO SE TRASLADA**: lo declara el perfil fiscal del v2. Si el
legacy cobra un 18% y el v2 un 16%, la importación **lo avisa**: la
equivalencia la declara el mantenedor, y ese desajuste hay que verlo antes del
corte.

#### 4.10.4 Lo que el v2 NO adopta del legacy

| Qué | Por qué no |
|---|---|
| La **identidad fiscal** de la tienda (el RIF, el régimen, el certificado) | El legacy trae datos de mentira, y el v2 tiene los suyos |
| Las **series de numeración fiscal** | Las tiene el v2, y la numeración es **atómica**: traer las del legacy la rompería |
| Las **existencias** | Las traen los saldos, certificados por la dirección financiera (§4.4) |

---

## 5. Quién hace qué

| Quién | Qué hace | Cuándo |
|---|---|---|
| **El mantenedor** | **Extrae el catálogo del legacy** con `ops:extract-legacy-catalogue` (§4.10) y lo **carga** con `ops:import-legacy-catalogue`, y **dice en voz alta** lo que no se pudo mapear | Antes del corte |
| **El mantenedor** | **Extrae las cifras del legacy** con `ops:extract-legacy-balances` (§4.4.1) y las **carga** con `ops:import-opening-balances` | Antes del corte |
| **La dirección financiera del cliente** | **CERTIFICA** los cuatro saldos: revisa el checklist, firma, y su nombre queda en `certified_by` con su fecha. La firma la escribe `ops:certify-opening-balances` | Antes del corte, el mismo día del corte |
| **El mantenedor** | **APLICA** los saldos certificados al estado operativo: `ops:apply-opening-balances --store=<id> --confirm` (el lote de apertura del stock, el movimiento de apertura del cliente y los asientos) | El día del corte, antes de encender el v2 |
| **El cliente** | **ENVÍA el aviso** a su contador y a su personal (`docs/aviso-cliente-contador.md`) | Antes del corte |
| **El mantenedor** | **Enciende el v2**, **apaga el `sync.php` del legacy** y entrega la evidencia | El día del corte |
| **Los terminales legacy** | Dejan de vender; el legacy pasa a archivo | Desde el corte |

**El mantenedor NO certifica**: escribe lo que la dirección financiera firma. Y
**la dirección financiera no enciende nada**: el corte es una operación, y el
mantenedor la ejecuta. Lo que la dirección financiera aporta es la **firma**,
que es lo único que un script no puede dar.

**LA FIRMA NECESITA UN USUARIO EN EL v2**: `certified_by` es una clave foránea a
`users`, así que la persona que firma tiene que tener su usuario creado (y con
acceso) en el v2 antes del corte.

---

## 6. El apagado del `sync.php` del legacy

**Es un paso MANUAL, con evidencia fechada** (D4). Lo hace una persona.

### La regla: el MISMO DÍA que se enciende el v2, NUNCA ANTES

**Y EL MOTIVO, escrito**: si el legacy se apaga **antes**, los terminales siguen
**vendiendo en la base vieja** —el `sync.php` es por donde el maestro legacy
recibe las ventas de los terminales offline— y el v2 queda con **stocks
distintos el primer día**, que es justo lo que el corte quiere evitar. El
corte no es un cambio de sistema: es la **congelación** de la base vieja y la
**partida** de la nueva, y las dos cosas tienen que pasar a la misma hora. Si
se apaga antes, el legacy sigue creciendo y los saldos certificados quedan
viejos; si se apaga después, hay ventas que están en el v2 y no en el legacy.

**El día del corte, en este orden**:

1. Se enciende el v2 con los saldos ya certificados.
2. Se apaga el `sync.php` del legacy **ese mismo día**.
3. Se guarda la evidencia de los dos pasos, junto al checklist.

### Cómo se apaga

En el **servidor maestro del legacy** (la máquina que sirve `sync.php`), en su
`.env`:

```dotenv
# El endpoint de sincronizacion del legacy: apagado el dia del corte.
SYNC_ENABLED=false
```

Con esa variable apagada, `sync.php` responde **403** a cualquier lote
(`Synchronization is disabled on this server`).

En cada **terminal legacy**, para que dejen de registrar el log de SQL que ya
no se va a sincronizar:

```dotenv
SYNCHRONIZATION=false
```

(`ModelCron::PushSqlToRemoteServer()` no hace nada sin `SYNCSERVERURL` o sin
`SYNCHRONIZATION`.)

**Y el v2 no toca el legacy**: es otra máquina y otra base. El adaptador de sync
del v2 (`SYNC_LEGACY_ADAPTER_ENABLED`) es **otra cosa** —el receptor del
protocolo en el v2— y sigue **apagado**, porque los interruptores de módulo no
se encienden hasta que su canal está validado. **El corte no depende de él.**

### La evidencia (obligatoria)

```
APAGADO DEL sync.php DEL LEGACY
- Quién lo apagó:      <nombre, cargo y de qué empresa>
- Cuándo:             <fecha y hora, con zona horaria>
- Qué se cambió:      SYNC_ENABLED=false en el .env del servidor maestro del legacy
- Referencia del cambio de configuración: <referencia del cambio: commit, ticket o versión del .env, con su fecha>
- Cómo se comprobó:   una petición a sync.php responde 403
                         "Synchronization is disabled on this server"
- Firma:              _______________________________
```

**Esta nota se firma junto al checklist de los cuatro saldos.** Los dos
papeles son la evidencia del corte: uno dice **con qué cifras** se arranca, y el
otro dice **cuándo se congeló** la base vieja.

---

## 7. La FECHA, en blanco

**La fecha del corte no está en esta guía, y a propósito.** Se decide **AL
DESPLEGAR**, cuando el cliente **certifique los saldos**.

**POR QUÉ NO SE FIJA AHORA**: la fecha depende de una cosa que no depende de
nosotros: que la dirección financiera del cliente tenga sus saldos conciliados
con el legacy. Una fecha fijada por adelantado se convierte en una fecha que se
cumple **con saldos sin certificar**, que es la forma elegante de hacer el
corte sin hacerlo.

**La ventana de 30 días corre desde esa fecha**: 30 días después del corte, el
legacy sale de la ventana de solo lectura.

**Lo que hay que tener listo antes de fijar la fecha**:

- [ ] El **catálogo del legacy extraído con el script** (`ops:extract-legacy-catalogue`), con sus precios por tienda (§4.10).
- [ ] El **catálogo del legacy cargado** con `ops:import-legacy-catalogue` (código 0), y **sin existencias**: las traen los saldos.
- [ ] Las **equivalencias** del catálogo propio de la aplicación (las categorías de gasto, los ingresos, las formas de pago y el impuesto) sembradas en `legacy_catalogue_equivalences`: lo que no tiene equivalencia **se dice el día del corte**.
- [ ] Las cifras del legacy **extraídas con el script** (`ops:extract-legacy-balances`), en el signo del v2 (§4.4).
- [ ] Los **valores del stock** certificados por la dirección financiera, en su fichero (§4.4.2).
- [ ] El **catálogo del v2 con los códigos del legacy** (los del producto, los identificativos del cliente y del proveedor, y el nombre de la cuenta bancaria): sin él, las cifras no se resuelven.
- [ ] Los saldos **cargados** con `ops:import-opening-balances` (código 0).
- [ ] Los saldos **certificados** con `ops:certify-opening-balances --confirm`.
- [ ] `php artisan ops:opening-balances-checklist` sale con **código 0**.
- [ ] `php artisan ops:check-opening-balances` sale con **código 0**.
- [ ] Los saldos certificados **aplicados** al estado operativo: `php artisan ops:apply-opening-balances --store=<id> --confirm` (código 0). Si sale con **código 1**, hay un **desfase**: se corrige con `php artisan ops:correct-opening-balances --store=<id> --reason="<motivo>" --confirm` y se vuelve a comprobar (§4.9).
- [ ] **El día ENSAYADO entero** con `ops:cutover-dry-run` contra una base de usar y tirar (§Anexo): código 0.
- [ ] El aviso (`docs/aviso-cliente-contador.md`) enviado por el cliente.
- [ ] El `.env` del legacy listo para `SYNC_ENABLED=false`.
- [ ] La nota de evidencia del apagado, preparada para firmarse.

---

## Anexo: el guion del día del corte

> **EL ENSAYO TIENE SU GUIA**: [`guia-del-ensayo.md`](guia-del-ensayo.md) — cómo
> se monta la **base de usar y tirar**, cómo se corre el ensayo entero y **qué
> se archiva** como evidencia (la salida del comando y el checklist en JSON, con
> fecha y operador). Aquí está el **comando** y lo que hace; allí está el
> **guion**, con sus trampas. No se duplica: se enlaza.

**EL GUION ESTÁ ESCRITO Y EJECUTABLE**: `ops:cutover-dry-run` hace el día
**entero y en orden** (cargar → firmar → aplicar → comprobar), avisa de los
**interruptores** que el día exige y da un **veredicto**: *el corte puede
hacerse* o *esto es lo que falta*. Y se puede **ensayar contra una base de usar
y tirar**, sin tocar producción.

**Y EL ENSAYO ALSO ENSAYA LA EXTRACCIÓN** (§Anexo.1): con `--legacy` el comando
**extrae del legacy** las cifras y el catálogo —con los **mismos comandos** que
el día usa— y ensaya el día con esa extracción. Antes el ensayo **nunca** tocaba
la conexión `legacy`, y la extracción (uno de los dos pasos del corte que **no
se ensayan**) se quedaba sin ensayo.

```bash
# El ENSAYO: contra una base DE USAR Y TIRAR, y con el codigo de salida como
# veredicto (0 = el corte puede hacerse).
DB_DATABASE=pos_moderno_v2_ensayo php artisan ops:cutover-dry-run \
    --store=1 \
    --catalogue=catalogo/ \
    --csv=cifras.csv \
    --by=<user-id> \
    --confirm
```

| Opción | Qué es |
|---|---|
| `--store=<id>` | La tienda del V2 (obligatoria) |
| `--catalogue=<directorio>` | El directorio del catálogo: el que produce `ops:extract-legacy-catalogue`. **Opcional**: si no viene, el ensayo no carga el catálogo y se limita a **comprobar** que el que ya esté cargado sirve |
| `--csv=<csv>` | El fichero de cifras: el que produce `ops:extract-legacy-balances` (obligatorio, **salvo con `--legacy`**) |
| `--by=<user-id>` | **Quién firma**: el usuario del v2 que firma los saldos (obligatorio) |
| `--confirm` | **Obligatoria para escribir**: sin ella el comando dice QUÉ va a hacer y **no escribe nada en la base de datos** |
| `--legacy`, `--legacy-store`, `--as-of`, `--stock-values` | Las opciones del **ensayo que se extrae a sí mismo** (§Anexo.1) |

**LO QUE HACE, EN ORDEN**:

1. **Los interruptores**: la emisión fiscal **encendida**, el sync del legacy
   **apagado**, el adaptador del legacy **apagado** (y el agente LAN **se avisa**,
   pero no bloquea: depende de si la tienda imprime por la LAN). Los que no son
   los que el día necesita **bloquean** el veredicto, y se dice **por qué**.
2. **La carga del catálogo**: `ops:import-legacy-catalogue` (si viene el
   directorio). Va **antes** que las cifras: sin productos, el stock no tiene a
   quien colgar.
3. **La comprobación del catálogo**: el ensayo **comprueba que el catálogo está
   cargado** (productos con ficha en la tienda). Si no hay, **el veredicto lo
   dice**: el corte puede hacerse con un POS que no vende.
4. **La carga**: `ops:import-opening-balances`.
5. **La firma**: `ops:certify-opening-balances`.
6. **La aplicación**: `ops:apply-opening-balances`.
7. **La comprobación**: `ops:check-opening-balances`.

**Y EL VEREDICTO es el código de salida**: cero cuando el corte puede hacerse,
distinto de cero cuando falta algo — y el comando **dice qué falta**.

**Y ES IDEMPOTENTE**: el día se puede repetir (el import salta lo ya cargado,
la firma salta lo ya firmado y la aplicación salta lo ya aplicado), y el
segundo ensayo dice lo mismo que el primero **sin duplicar nada**.

### Anexo.1 El ensayo que se extrae a sí mismo: `--legacy`

```bash
# El ENSAYO COMPLETO: el comando extrae del legacy (cifras y catálogo), los
# carga, los firma, los aplica y los comprueba.
DB_DATABASE=pos_moderno_v2_ensayo php artisan ops:cutover-dry-run \
    --store=1 \
    --legacy \
    --legacy-store=1 \
    --as-of=2027-01-29 \
    --stock-values=valores-del-stock.csv \
    --by=<user-id> \
    --confirm
```

| Opción | Qué es |
|---|---|
| `--legacy` | **El ensayo se extrae a sí mismo**: extrae del legacy las cifras (§4.4.1) y el catálogo (§4.10), con los **mismos comandos** que el día usa, y ensaya el día con esa extracción |
| `--legacy-store=<id>` | **La tienda del LEGACY** (obligatoria con `--legacy`). **No es** la del v2: son dos espacios de identificadores (§4.4.1) |
| `--as-of=<AAAA-MM-DD>` | La **fecha de negocio del corte**: la que viajan las cifras extraídas. Por defecto, hoy |
| `--stock-values=<csv>` | El **VALOR del inventario**, certificado por la dirección financiera del cliente (§4.4.2). Sin él, la extracción **no sale** y el veredicto dice qué producto falta |

**Y `--csv` Y `--legacy` NO PUEDEN VENIR LOS DOS**: las cifras las trae el
operador o las extrae el comando, nunca las dos cosas. Lo mismo con
`--catalogue`: con `--legacy`, el catálogo se extrae del legacy.

**Y LA EXTRACCIÓN ESCRIBE FICHEROS, NO DATOS**: por eso el mensaje del ensayo
sin `--confirm` dice que **no se ha escrito nada EN LA BASE DE DATOS** (los
ficheros son la **entrada** del ensayo, no el negocio). Y los ficheros **no
quedan**: el directorio temporal (`storage/app/private/ensayo-del-corte/…`) **se
borra al terminar**; lo que se archiva como evidencia es la **salida** del
comando.

**Y ES IDEMPOTENTE**: cada ensayo extrae en un directorio **nuevo**, así que se
puede repetir sin que una extracción anterior estorbe, y el día entero no
duplica nada.

### Y el guion, escrito (para cuando el día se hace SIN ensayo)

1. **El legacy deja de vender** (los terminales, las cajas). Nadie opera en el legacy.
2. Se **extrae el catálogo del legacy** con `ops:extract-legacy-catalogue` (§4.10) y se **carga** con `ops:import-legacy-catalogue` → **código 0**. El catálogo va **antes** que las cifras: sin productos, el stock no tiene a quien colgar.
3. Se **extraen las cifras del legacy** con `ops:extract-legacy-balances` (§4.4.1) y se arma el **fichero CSV** (con la **cantidad y el valor** del stock).
4. Se **cargan** los saldos: `php artisan ops:import-opening-balances --store=<id> --file=<csv>` → **código 0**.
5. La **dirección financiera del cliente** revisa el checklist (`php artisan ops:opening-balances-checklist`) y lo firma: `php artisan ops:certify-opening-balances --store=<id> --by=<user-id> --confirm` → **código 0**.
6. Se imprime la hoja y se guarda el `--json` como evidencia.
7. `php artisan ops:check-opening-balances` → **código 0**. El corte puede hacerse.
8. Se **aplican** los saldos certificados al estado operativo: `php artisan ops:apply-opening-balances --store=<id> --confirm` → **código 0**. El lote de apertura del stock, el movimiento de apertura del cliente y los asientos. **Es idempotente**: si se corre dos veces, la segunda lo dice y no duplica nada.
9. Se **enciende el v2**.
10. Se **apaga el `sync.php` del legacy** (`SYNC_ENABLED=false`) — **el mismo día**.
11. Se firma la **nota de evidencia del apagado** y se archiva con el checklist.
12. El cliente **envía el aviso** a su contador y a su personal.


---

## Lo que esta guía NO decide

- **Migrar el histórico**: no se migra (decidido el 2026-11-22).
- **La fecha del corte**: se decide al desplegar.
- **El adaptador del Portal del SENIAT**: bloqueado por el Manual Técnico del
  art. 41 y la API; no se escribe ni una línea sin tenerlos en la mano.
- **La remisión mensual** y el **agente LAN en .NET**: fuera de este corte.

---

## Referencias del repositorio

| Qué | Dónde |
|---|---|
| **El comando que extrae las cifras del legacy** | `app/Console/Commands/ExtractLegacyBalancesCommand.php` |
| **El comando que extrae el CATALOGO del legacy** | `app/Console/Commands/ExtractLegacyCatalogueCommand.php` |
| **El comando que carga el CATALOGO del legacy** | `app/Console/Commands/ImportLegacyCatalogueCommand.php` |
| La extracción del catálogo (las consultas y las filas crudas) | `app/Domain/Cutover/LegacyCatalogueExtractor.php` |
| Los CSV del catálogo (una familia por fichero) | `app/Domain/Cutover/LegacyCatalogueCsv.php` |
| La carga del catálogo (resuelve o crea por código, y es atómica) | `app/Domain/Cutover/LegacyCatalogueImporter.php` |
| Las equivalencias del catálogo propio de la aplicación | `legacy_catalogue_equivalences` (`database/seeders/LegacyCatalogueEquivalencesSeeder.php`) |
| **El comando que ENSAYA el día entero** | `app/Console/Commands/CutoverDryRunCommand.php` |
| La extracción (las consultas y las cifras crudas) | `app/Domain/Cutover/LegacyBalanceExtractor.php` |
| El CSV y las reglas de signo del v2 | `app/Domain/Cutover/LegacyOpeningBalancesCsv.php` |
| Los interruptores que el día exige | `app/Domain/Cutover/CutoverSwitches.php` |
| El comando del checklist | `app/Console/Commands/OpeningBalancesChecklistCommand.php` |
| El comando que carga los saldos | `app/Console/Commands/ImportOpeningBalancesCommand.php` |
| El comando que firma los saldos | `app/Console/Commands/CertifyOpeningBalancesCommand.php` |
| **El comando que aplica los saldos al estado operativo** | `app/Console/Commands/ApplyOpeningBalancesCommand.php` |
| **El comando que corrige el desfase** | `app/Console/Commands/CorrectOpeningBalancesCommand.php` |
| La aplicación (el lote, el movimiento y los asientos) | `app/Domain/Accounting/OpeningBalanceApplier.php` |
| **La corrección (el asiento de corrección)** | `app/Domain/Accounting/OpeningBalanceCorrector.php` |
| Las familias de los saldos (la línea neta y sus cuentas) | `app/Domain/Accounting/OpeningBalanceFamilies.php` |
| Los asientos de una familia en el libro (y sus correcciones) | `app/Domain/Accounting/OpeningBalanceEntries.php` |
| El lote de apertura | `app/Domain/Inventory/OpeningLotService.php` |
| El movimiento de apertura del mini-libro | `app/Domain/Credit/CustomerBalanceService.php` (`registerOpening()`) |
| Los requisitos (la verdad única) | `app/Domain/Accounting/OpeningBalanceRequirements.php` |
| El checklist | `app/Domain/Accounting/OpeningBalanceChecklist.php` |
| La entidad y su código de negocio | `app/Domain/Accounting/OpeningBalanceEntityResolver.php` |
| La puerta del arranque | `app/Console/Commands/CheckOpeningBalancesCommand.php` |
| La tabla y la certificación | `opening_balances` (`certified_at`, `certified_by`, `quantity`) |
| El aviso al cliente y al contador | `docs/aviso-cliente-contador.md` |
