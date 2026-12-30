# ADR-0008 · El préstamo es un crédito de primera clase: el dinero sale, vuelve, y queda en el libro

- **Estado**: Aceptado
- **Fecha**: 2026-12-28
- **Ámbito**: Fase 0 — Fundaciones (`fase0-fundaciones`) · unidad **F3-68** (U-3 de `docs/mapa-funcional-contra-el-v2.md`)
- **Diseño**: `docs/mapa-funcional-contra-el-v2.md` §U-3 · `Documentacion/mapa-funcional.md` (legacy) §3.16 y §9 (decisión 7)

## Contexto

El legacy tenía un módulo de préstamos (`admin/loan.php` y `admin/loan_summary.php`,
`Documentacion/mapa-funcional.md` §3.16): el alta con interés, el pago, los filtros
`paid`/`due`, la ficha y el resumen. Y el mapa **decidió** sobre su modelo de cuotas:

> «¿Se conserva el **modelo de cuotas** tal cual? | **Sí** | Se replica la lógica de interés
> simple (`interest_percentage` sobre el payable), con tests que la fijan.» —
> `mapa-funcional.md` §9, decisión 7.

El v2 no tenía **nada**: las tablas `loans` y `loan_payments` las crea
`database/migrations/2026_11_01_000016_create_loans_table.php` y **nadie las lee**. Es el
esquema sin la función, y la auditoría `docs/mapa-funcional-contra-el-v2.md` (U-3,
**GRAVEDAD MEDIA-ALTA**) lo deja escrito: «no hay forma de prestar ni de cobrar un préstamo».

Ahora bien, el módulo del legacy **no era el que la auditoría cuenta**, y esa diferencia
decide el diseño del v2:

- El legacy prestaba **a la tienda**: su tabla `loans` no tiene cliente, y su alta es un
  **depósito** en la caja (el dinero entra) y su pago un **retirada** (el dinero sale).
  `loan_from` era el nombre de quien concede el préstamo, en texto libre.
- El v2 lo planta del revés: `loans.customer_id` es una FK a `customers`, y el negocio
  al que sirve es **prestar a un cliente y cobrarlo en cuotas**.

El módulo del v2 es, por tanto, un **crédito de primera clase**, y no una simple
transposición del legacy.

## Decisión

1. **El préstamo es una entidad con SU PROPIA estructura y SU PROPIA máquina de estados**:
   las tablas `loans` (la cabecera) y `loan_schedules` (el calendario de cuotas), con sus
   cuatro estados: `draft`, `active`, `paid` y `cancelled`. No es el plan de cuotas de
   una venta a crédito (`installment_plans`) con una bandera: son dos hechos distintos.

2. **El interés es SIMPLE y va sobre el principal**: `total = principal + principal x
   porcentaje / 100`, y el total **no es una columna**: se calcula. El reparto en cuotas
   declara su redondeo (`total / n` a escala 4 con `HALF_UP`, y la última cuota absorbe la
   diferencia), y **esa aritmética vive en una sola clase** (`QuotaSchedule`), que
   comparten el plan de cuotas de una venta y el préstamo.

3. **`installment_count` es el número de cuotas PACTADAS**, y por eso el préstamo tiene
   calendario: `loan_schedules` es el repayment de las cuotas (número, vencimiento,
   importe, cobrado), con la cadencia **mensual** que ya declara el plan de cuotas.

4. **El dinero se mueve en el libro, y en los dos libros**: un préstamo es dinero que
   **sale** de la caja y un pago es dinero que **entra**.
   - Al **activar** el préstamo (el dinero sale): la **cartera** debita el total, la
     **caja** acredita el principal y los **ingresos** acreditan el interés; y el **libro
     del cliente** (`customer_ledger_entries`) suma el total con su propio tipo (`loan`),
     porque el cliente ahora debe ese dinero.
   - Al **cobrar** (el dinero entra): el camino de siempre (`CustomerPaymentService`),
     que mueve el libro del cliente y escribe el asiento `sale_payment`; y el cobro exige
     la caja del día **abierta**, como el cobro de una cuota.
   - El préstamo que no queda en el libro es un préstamo que nadie puede defender después.

5. **Cada escritura queda anotada**: la fila guarda quién concedido (`created_by`), quién
   dio el dinero (`activated_by`), quién lo cobró (`collected_by`… el cobro va en
   `loan_payments`) y quién lo canceló (`cancelled_by`), con el motivo de la cancelación.
   Y la **auditoría de negocio** (`AuditWriter`) escribe lo que pasó, cuándo y desde dónde.

6. **NO SE BORRA NADA**: un préstamo se **cancela**, con su motivo. Y solo se cancela el
   **borrador**: un préstamo **activo** ya tiene el dinero fuera de la caja, y ese hecho no
   se cierra, se **cobra** (si el cliente devuelve el dinero, eso es un pago).

7. **Los permisos van con la ruta**, y cada uno es un **acto** distinto: `loan.read` (ver),
   `loan.create` (acordar el préstamo), `loan.activate` (dar el dinero), `loan.collect`
   (cobrar) y `loan.cancel` (cerrar el papel antes de que el dinero salga). Quien concede
   el préstamo no es quien lo cobra, ni quien lo cancela.

8. **El préstamo tiene SU PROPIA puerta**, y no la de la caja (`caja/cobrar`): un cobro de
   préstamo **no es una venta** (no hay factura, ni documento fiscal, ni stock, ni
   asiento). Lo que comparte con la caja es el **efectivo**: el dinero entra en el cajón
   del día, y por eso el cobro exige la caja abierta.

9. **El filtro `due` del legacy es el estado `active` del v2**, y el `paid` del legacy es
   el estado `paid`: la lista del v2 filtra por los **estados** del préstamo, que son el
   conjunto cerrado que declara el esquema.

### Qué es un préstamo

- **Un crédito que la tienda concede a un cliente**: el cliente recibe dinero hoy y lo
  devuelve en cuotas, con un interés simple pactado.
- **Una cosa con ciclo de vida propio**: se acuerda (`draft`), se da el dinero (`active`),
  se cobra (`paid`) o se cierra el papel (`cancelled`).
- **Un hecho en el libro del cliente**: el préstamo sube la deuda del cliente, y cada
  pago la baja.

### Qué NO es un préstamo

- **NO es el plan de cuotas de una venta a crédito** (`installment_plans`): aquel
  calendariza una deuda que **ya existe** (una venta que no se cobró); el préstamo
  **crea** la deuda (el dinero sale de la caja). Por eso tienen tablas distintas.
- **NO es una venta**: no factura, no consume stock, no quema un correlativo fiscal.
- **NO se borra**: se cancela, y solo antes de que el dinero salga.

## Consecuencias

**Positivas**

- El módulo que la propia auditoría marcaba como hueco (§U-3) deja de
  existir: las tablas `loans` y `loan_payments` **se leen**, y con ellas su calendario.
- El negocio puede **defender** un préstamo: su cliente, su principal, su interés, su
  número de cuotas, su calendario, quién lo concedió, quién lo dio, quién lo cobró y
  cuánto queda.
- El interés simple del legacy queda **fijado por tests**, que es lo que pedía la
  decisión 7 del mapa.
- Los P0 del legacy que este módulo arrastraba quedan cerrados por construcción: el
  importe pendiente se **deriva** (no se guarda un `payable` que se desincroniza) y el
  cobro **valida contra el saldo pendiente dentro de la misma transacción**.

**Costes**

- **Una tabla más**: `loan_schedules`, el calendario de las cuotas.
- **Un tipo más en el libro del cliente** (`loan`) y **uno más en el catálogo de tipos de
  asiento** (`loan`), porque el préstamo es un hecho que ninguno de los otros once
  describe.
- **Un módulo más que mantener**: el préstamo tiene su lista, su ficha, sus estados y sus
  cinco permisos.

**Riesgo residual**

- La condonación de una deuda (la tienda perdona lo que el cliente debe) **no existe**:
  un préstamo activo no se cancela. Es un hecho distinto, y por ahora no está escrito.
- El **vencimiento** de una cuota se deriva al leerla (como la del plan de cuotas), y no
  se escribe: una cuota vencida es un hecho de la fecha, no un estado del préstamo.

## Alternativas descartadas

| Alternativa | Por qué se descartó |
|---|---|
| Reutilizar `installment_plans` con `sale_id` nulo (el plan sin venta) | Un plan sin venta ya es posible (`InstallmentService::schedule()` lo admite), y entonces "prestamo" y "plan huerfano de una venta borrada" son la misma fila: dos formas de la misma cosa, y el dominio no podria distinguirlas. Ademas, el plan financia una deuda que ya existe y el prestamo **crea** la deuda: son dos caminos de dinero distintos. |
| Borrar las tablas `loans` y `loan_payments` | Es la otra salida de la regla "no hay codigo huerfano", pero el esquema del v2 ya las creo con la forma correcta (los cuatro estados, el cliente, el numero de cuotas) y el negocio las necesita: el prestamo del v2 es a un cliente, y el legacy no tenia cliente. |
| Un prestamo SIN calendario (solo `loan_payments`) | `installment_count` seria un divisor sin cuotas que repartir, y "cobrar en cuotas" (el negocio del legacy, segun la auditoria) no tendria calendario que mostrar. |
| Cancelar tambien el prestamo ACTIVO (y devolver el dinero) | Seria OTRO hecho (la devolucion del prestamo) con su propio camino de dinero; meterlo en la cancelacion daria dos hechos en un estado. |
| Cobrar el prestamo por la puerta de la caja (`caja/cobrar`) | `caja/cobrar` **crea una VENTA**: un cobro de prestamo no factura, no consume stock y no quema un correlativo fiscal. |
