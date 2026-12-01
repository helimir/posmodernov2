# La ventana de solo lectura del legacy: cómo se hace el corte

- **Ámbito**: Fase 3 — F3-14 (el corte con el legacy, preparado)
- **Estado**: la **FECHA DEL CORTE ESTÁ EN BLANCO** (ver §7). Se decide al desplegar.
- **Decisiones del mantenedor que esta guía aplica**: la ventana es de **30 días**
  (D1); **la dirección financiera del cliente** certifica los cuatro saldos (D2);
  el **mantenedor escribe el aviso y el cliente lo envía** (D3); el apagado del
  `sync.php` del legacy es un **paso manual con evidencia fechada** (D4).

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
| `stock` | Las existencias por tienda y producto | `opening_balances` |
| `customer_balance` | El saldo y la deuda de cada cliente, por tienda | `opening_balances` |
| `supplier_balance` | El saldo y la deuda de cada proveedor, por tienda | `opening_balances` |
| `cash` | El saldo de cada cuenta bancaria, por cuenta y tienda | `opening_balances` |

**POR QUÉ NO SE MIGRA**: un histórico migrado a medias es peor que un histórico
que se consulta donde está. En el momento del corte hay dos cosas que no se
pueden tener a la vez: o el v2 tiene las ventas de antes (y entonces el
inventario, la caja y la deuda del cliente son un problema de migración, con
milis de filas que cuadran o no cuadran), o el v2 no las tiene (y entonces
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
que "cuadra" no es la que tiene los datos. Un mingle entre el histórico y lo
nuevo inventa saldos que no existen en ninguna de las dos bases. El v2 es
íntegro desde su fecha de corte y el legacy es íntegro hasta ella; **cada uno
contesta por su periodo**.

---

## 4. El checklist de los cuatro saldos

El checklist es **la hoja que se firma**: dice, por tienda y por familia, cuántos
saldos hay, cómo se llama cada entidad, con qué importe y con qué fecha, y
**quién lo certificó y cuándo**.

### El comando

```bash
php artisan ops:opening-balances-checklist          # la hoja que se imprime y se firma
php artisan ops:opening-balances-checklist --json   # la evidencia que se adjunta al acta
```

**Lo que imprime**, por tienda y por familia:

```
Tienda #1: Sucursal Centro
  SALDO DE STOCK: 1 saldo (certificados: 0, pendientes: 1, sin cargar: 0)
    Producto: Café molido | Importe: 12.0000 | Fecha del saldo: 2026-12-01 | PENDIENTE DE CERTIFICAR
  SALDO DE CLIENTE: 1 saldo (certificados: 1, pendientes: 0, sin cargar: 0)
    Cliente: Ana Pérez | Importe: 150.0000 | Fecha del saldo: 2026-12-01 | Certificado por: Rosa Medina el 2026-11-30 12:00
  SALDO DE PROVEEDOR: 0 saldos (certificados: 0, pendientes: 0, sin cargar: 0)
  SALDO DE CAJA: 1 saldo (certificados: 1, pendientes: 0, sin cargar: 0)
    Cuenta bancaria: Cuenta corriente principal | Importe: 0.0000 | Fecha del saldo: 2026-12-01 | Certificado por: Rosa Medina el 2026-11-30 12:00
Saldos: 3 | Certificados: 2 | Pendientes: 1 | Sin cargar: 0
```

**Los TRES estados de un saldo**, porque son tres hechos distintos:

| Estado | Qué significa | En el texto |
|---|---|---|
| `certified` | Hay saldo, con `certified_at` **y** `certified_by` | `Certificado por: <nombre> el <fecha y hora>` |
| `pending` | Hay saldo, pero sin certificar | `PENDIENTE DE CERTIFICAR` |
| `missing` | **No hay saldo**: todavía no se ha cargado en el v2 | `SIN SALDO CARGADO` |

**El tercero es el que hace que el checklist sirva.** Un checklist que mirara
solo las filas de `opening_balances` diría "no hay nada" el día del corte, y el
corte passaría sin que nadie hubiera mirado un solo saldo. El checklist se
apoya en los **requisitos** (lo que el negocio tiene: stock, deuda, cuenta de
caja) y no en las filas (lo que se ha cargado), así que **el saldo que falta
sale nombrado**.

### El código de salida es el veredicto

| Código | Qué dice |
|---|---|
| `0` | Todos los saldos están certificados: **el corte puede hacerse** |
| distinto de `0` | Hay saldos sin certificar: **el corte NO puede hacerse** |

Los comprobantes son el código de salida: el comando no pregunta, verifica.

### La evidencia

- **La salida de texto** es la hoja que la dirección financiera del cliente
  revisa y firma.
- **La salida `--json`** es la evidencia que se archiva con el acta: es **un
  JSON y nada más** (ni una línea de texto alrededor), y dice lo mismo que la
  salida de texto, con las mismas cifras:

```json
{
    "generated_at": "2026-11-30T12:00:00+00:00",
    "certified": false,
    "summary": { "stores": 1, "balances": 3, "certified": 2, "pending": 1, "missing": 0 },
    "stores": [
        {
            "id": 1,
            "name": "Sucursal Centro",
            "families": [
                {
                    "kind": "stock",
                    "label": "saldo de stock",
                    "entity_type": "product",
                    "entity_label": "Producto",
                    "count": 1,
                    "certified": 0,
                    "pending": 1,
                    "missing": 0,
                    "balances": [
                        {
                            "entity_type": "product",
                            "entity_id": 12,
                            "entity_name": "Café molido",
                            "amount": "12.0000",
                            "as_of": "2026-12-01",
                            "certified_at": null,
                            "certified_by": null,
                            "certified_by_id": null,
                            "status": "pending"
                        }
                    ]
                }
            ]
        }
    ]
}
```

### La puerta del arranque

`ops:check-opening-balances` es la puerta operativa: **mientras haya un saldo
sin certificar, el arranque operativo del v2 queda bloqueado**, y el comando
NOMA lo que falta. Los dos comandos leen **los mismos requisitos** (la misma
verdad, no dos copias): por eso el checklist y la puerta nunca discrepan.

### Cómo se carga y cómo se certifica

**El checklist NO certifica nada**: la certificación es un **acto humano** (D2),
de la dirección financiera del cliente, y un script que se auto-certificara
vaciaría de contenido la única barrera del corte.

**La firma necesita un usuario en el v2**, porque `certified_by` es una clave
foránea a `users`. La persona que firma (la dirección financiera) tiene que
tener su usuario creado y con acceso.

Cargar un saldo (con las cifras que entrega el cliente, tomadas del legacy):

```bash
php artisan tinker
>>> App\Models\OpeningBalance::create([
...     'store_id' => 1,
...     'kind' => 'stock',            // stock | customer_balance | supplier_balance | cash
...     'product_id' => 12,          // y SOLO su FK: el esquema lo prohibe
...     'amount' => '25.0000',
...     'as_of' => '2026-12-01',
...     'note' => 'Saldos del legacy al corte',
... ]);
```

Certificarlo (con la firma de la dirección financiera encima):

```bash
php artisan tinker
>>> App\Models\OpeningBalance::where('store_id', 1)->where('kind', 'stock')->where('product_id', 12)
...     ->update(['certified_at' => now(), 'certified_by' => 7]);   // 7 = el id del usuario que firma
```

Y después, el checklist dice que el corte puede hacerse.

> **Deuda con nombre**: no hay **pantalla** ni **comando** para certificar. La
> firma se escribe a mano (los comandos de arriba) y el procedimiento está aquí.
> Un `ops:certify-opening-balance` que pida el nombre de quien firma sería la
> mejora pendiente; hasta entonces, el día del corte depende de que alguien
> ejecute estas líneas.

---

## 5. Quién hace qué

| Quién | Qué hace | Cuándo |
|---|---|---|
| **La dirección financiera del cliente** | **CERTIFICA** los cuatro saldos: revisa el checklist, firma y su nombre queda en `certified_by` con su fecha | Antes del corte, el mismo día del corte |
| **El cliente** | **ENVÍA el aviso** a su contador y a su personal (`docs/aviso-cliente-contador.md`) | Antes del corte |
| **El mantenedor** | Carga los saldos en el v2 con las cifras que entrega el cliente, **enciende el v2**, **apaga el `sync.php` del legacy** y entrega la evidencia | El día del corte |
| **Los terminales legacy** | Dejan de vender; el legacy pasa a archivo | Desde el corte |

**El mantenedor NO certifica**: escribe lo que la dirección financiera firma. Y
**la dirección financiera no enciende nada**: el corte es una operación, y el
mantenedor la ejecuta. Lo que la dirección financiera aporta es la **firma**,
que es lo único que un script no puede dar.

---

## 6. El apagado del `sync.php` del legacy

**Es un paso MANUAL, con evidencia fechada** (D4). Lo hace una persona.

### La regla: el MISMO DÍA que se enciende el v2, NUNCA ANTES

**Y EL MOTIVO, escrito**: si el legacy se apaga **antes**, los terminales siguen
**vendiendo en la base vieja** —el `sync.php` es por donde el maestro legacy
recibe las ventas de los terminals offline— y el v2 queda con **stocks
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

- [ ] Los cuatro saldos **cargados** en el v2, con las cifras del legacy.
- [ ] Los cuatro saldos **certificados** (`certified_at` y `certified_by`).
- [ ] `php artisan ops:opening-balances-checklist` sale con **código 0**.
- [ ] `php artisan ops:check-opening-balances` sale con **código 0**.
- [ ] El aviso (`docs/aviso-cliente-contador.md`) enviado por el cliente.
- [ ] El `.env` del legacy listo para `SYNC_ENABLED=false`.
- [ ] La nota de evidencia del apagado, preparada para firmarse.

---

## Anexo: el guion del día del corte

1. **El legacy deja de vender** (los terminales, las cajas). Nadie opera en el legacy.
2. Se **cargan** los cuatro saldos en el v2 con las cifras del legacy, a la fecha del corte.
3. La **dirección financiera del cliente** revisa el checklist y lo firma (queda `certified_by`).
4. `php artisan ops:opening-balances-checklist` → **código 0**. Se imprime la hoja y se guarda el `--json` como evidencia.
5. `php artisan ops:check-opening-balances` → **código 0**. El arranque operativo queda abierto.
6. Se **enciende el v2**.
7. Se **apaga el `sync.php` del legacy** (`SYNC_ENABLED=false`) — **el mismo día**.
8. Se firma la **nota de evidencia del apagado** y se archiva con el checklist.
9. El cliente **envía el aviso** a su contador y a su personal.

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
| El comando del checklist | `app/Console/Commands/OpeningBalancesChecklistCommand.php` |
| Los requisitos (la verdad única) | `app/Domain/Accounting/OpeningBalanceRequirements.php` |
| El checklist | `app/Domain/Accounting/OpeningBalanceChecklist.php` |
| La puerta del arranque | `app/Console/Commands/CheckOpeningBalancesCommand.php` |
| La tabla y la certificación | `opening_balances` (`certified_at`, `certified_by`) |
| El aviso al cliente y al contador | `docs/aviso-cliente-contador.md` |
