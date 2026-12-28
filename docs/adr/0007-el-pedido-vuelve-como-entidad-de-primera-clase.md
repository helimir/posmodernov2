# ADR-0007 · El pedido vuelve: es una entidad de primera clase, y no una cotización con una bandera

- **Estado**: Aceptado
- **Fecha**: 2026-12-27
- **Ámbito**: Fase 0 — Fundaciones (`fase0-fundaciones`) · unidad **F3-67** (U-4 de `docs/mapa-funcional-contra-el-v2.md`)
- **Diseño**: `docs/mapa-funcional-contra-el-v2.md` §U-4 · `Documentacion/mapa-funcional.md` (legacy) §3.6 y §9

## Contexto

El legacy metía **dos cosas distintas en la misma tabla**: `quotation_info` con
una bandera `is_order`. Con `is_order = 0` era la **cotización** (el documento
que se le entrega al cliente); con `is_order = 1` era el **pedido** (el
compromiso comercial del cliente).

El mapa del legacy (§3.6) lo dice sin rodeos: el módulo de pedidos estaba
**ROTO** —`_inc/order.php:189` llamaba a `ModelOrder::createOrder()`, que no
existe; el `DELETE` escribía sobre `order_info`/`order_item`, tablas que no
existen; y `ModelQuotation::createQuotation` insertaba `quotation_info` **sin
`is_order`**, así que nunca hubo ni un solo pedido.

Pero el mapa también **decidió** sobre el módulo, y la decisión no era
deshacible:

> «los pedidos **son un módulo real en uso**, así que el módulo **se rehace**
> como entidad de primera clase: estructura propia, máquina de estados propia y
> conversión a factura funcionando» —`mapa-funcional.md` §3.6, remitiendo a la
> decisión tomada el 2026-10-30.

Esa decisión está en la **tabla del §9, decisión 1** («¿Los **pedidos**
(`admin/order.php`) son un módulo real? | **Sí, se usan** | El módulo **se
rehace** como entidad de primera clase»), y el **§9.2** la confirma en la
columna de «Lo que cambia en el alcance»: «Pedidos: descartar → **Se rehacen** |
Entra en la Fase 2 como módulo de primera clase».

El v2 hizo otra cosa. La migración `2026_12_05_000004_drop_dead_quotations_trada.php:28-30`
escribe: «**Y NO SE PORTA EL `is_order` DEL LEGACY**: la cotizacion y el pedido
son **COSAS DISTINTAS** (una es el documento para el cliente y el otro el
carrito del cajero)».

**Las dos autoridades se contradicen, y la del v2 no cita la del mapa.** La
divergencia del v2 es **más reciente** (2026-12-05) que la decisión del mapa
(2026-10-30), y por eso manda —pero no la venció: la ley del cambio es que
**la autoridad más reciente gana**, y la del v2 **no dice la razón por la que
se apartaba**. Borra el `is_order` sin escribir qué pasa con el pedido
comercial, y su justificación («el carrito del cajero») confunde el pedido con
el **pedido en espera** (`pos_holdings`), que es otra cosa y sí está en el v2:
el propio mapa avisa de esa confusión (su §3.5 y su §3.6 son módulos
distintos, con tablas distintas).

La auditoría `docs/mapa-funcional-contra-el-v2.md` (U-4, **GRAVEDAD ALTA**)
dejó constancia del conflicto y lo pasó a decisión de alcance: «Esto no lo
decide esta unidad: es una decisión de alcance».

**El mantenedor ha decidido: SE REHACEN.** El pedido comercial del legacy
vuelve, como entidad de primera clase.

## Decisión

1. **El pedido es un documento COMERCIAL con su PROPIA estructura**: las
   tablas `orders` y `order_items`, con su cabecera, su numero, su cliente, su
   fecha de negocio y sus lineas con el precio congelado. **No** es una
   cotización con una bandera, y **no** comparte tabla con ella.

2. **El pedido tiene su PROPIA máquina de estados**, y son cuatro:
   `placed` (recibido), `confirmed` (confirmado), `converted` (convertido en
   venta) y `cancelled` (cancelado, con su motivo). El estado decide lo que se
   puede hacer: solo el `placed` se confirma, solo el `confirmed` se convierte,
   el `placed` y el `confirmed` se cancelan, y el `converted` y el `cancelled`
   son terminales.

3. **La conversión a factura funciona**: un pedido `confirmed` se convierte en
   una **venta** (que es la factura del v2), con la misma vía que usa la caja
   (`CheckoutService`), y el pedido guarda con qué venta se cobró.

4. **Cada escritura queda anotada**: la fila guarda quién creó el pedido
   (`created_by`), quién lo confirmó (`confirmed_by`), quién lo canceló
   (`cancelled_by`) y quién lo convirtió (`converted_by`), con el motivo de la
   cancelación y el `sale_id` de la conversión.

5. **No se borra un hecho**: un pedido cancelado se **cancela** (con su
   motivo), y un pedido convertido **es** una venta. No hay `DELETE` de pedido.

6. **El numero del pedido sale de SU PROPIA serie** (el papel `order` de
   `fiscal_series`), y **no** de la serie fiscal del documento: un pedido no
   es un documento fiscal, y un pedido que nadie convierte no puede quemar un
   correlativo fiscal (ADR-0001: el numero emitido no vuelve).

### Qué es un pedido

- **El compromiso comercial del cliente**: el cliente pidió esto, esto, a este
  precio, y el negocio lo tiene que cumplir.
- **Un documento con numero** (`PED-000001`), con cliente, con fecha de
  negocio y con lineas cuyo precio queda **congelado** al pedirlo.
- **Una cosa con ciclo de vida propio**: se recibe, se confirma, se convierte
  en factura o se cancela.
- **El origen de una venta**: el `sale_id` del pedido dice qué factura salió
  de él.

### Qué NO es un pedido

- **NO es una cotización.** La cotización es el documento que se le **ofrece**
  al cliente (tiene fecha de validez, caduca, y se puede convertir aunque haya
  caducado). El pedido es el documento que el cliente **aceptó**. Son dos
  documentos comerciales con dos máquinas de estados, no uno con una bandera.
- **NO es el carrito apartado del mostrador.** Eso es el **pedido en espera**
  (`pos_holdings`): el carrito del cajero, sin número, con cliente opcional,
  que caduca y que se recupera. El legacy tenía las dos cosas (el `is_order`
  y `holding_info`), y el v2 solo tenía la segunda. Ahora tiene las tres.
- **NO es una venta.** Un pedido no cobra, no consume stock, no mueve la caja
  y no escribe asiento. Lo que cobra es la venta que sale de él.
- **NO se borra.** Se cancela, con su motivo.

## Consecuencias

**Positivas**
- El conflicto entre las dos autoridades queda **reconciliado y escrito**: la
  decisión del mapa (§9, decisión 1, y §3.6) queda citada, y la divergencia
  del v2 queda corregida con su motivo.
- El módulo que el mapa declaró «real en uso» deja de ser un hueco, y el
  pedido deja de ser un `is_order` que nunca se puso.
- El negocio puede **defender** un pedido: su numero, su cliente, su precio,
  quien lo confirmo, quien lo cancelo y por que, y que factura salio de el.

**Costes**
- **Un papel mas en las series fiscales**: `fiscal_series.series_role` admite
  un papel nuevo (`order`), y su espejo (`App\Fiscal\Enums\SeriesRole`) tiene
  que declararlo. El numero del pedido no sale de la serie fiscal del
  documento.
- **Una tabla mas y una migracion mas**: `orders` + `order_items`, con la
  `order_totals` muerta que M17 creo y que se va (un total guardado aparte
  del motor es una segunda verdad).
- **Un modulo mas que mantener**: el pedido tiene su pantalla, su lista, su
  ficha y sus estados.

**Riesgo residual**
- El precio del pedido queda **congelado** en el momento de pedirlo, y el
  motor de impuestos lo calcula en la lectura (como el de la cotizacion): si
  cambia la tasa vigente, el total que se ve no es el total que se cobro. Es
  el mismo riesgo que la cotizacion, y se acepta con el mismo criterio.

## Alternativas descartadas

| Alternativa | Por qué se descartó |
|---|---|
| Dejar los pedidos fuera de alcance (lo que hizo el v2) | Contradice una decisión **escrita** del mapa (§9, decisión 1) sin citarla ni explicarse. |
| Un pedido con la bandera `is_order` sobre `quotation_info` | Es el defecto del legacy: dos ideas en una tabla, y la que llega después usa la que encuentra. |
| Un pedido SIN numero (un carrito más) | El pedido es un **documento**: el negocio lo cita ("el pedido PED-000001"). |
| Un contador de numero en la propia tabla `orders` | Dos motores de correlativo son dos verdades: el de `NumberSeries` es atómico y un contador en la tabla no (ADR-0001). |
| El pedido como estado de la **cotizacion** | La cotizacion es una OFERTA con caducidad; el pedido es un COMPROMISO con su propio ciclo. Un estado no puede ser dos documentos. |
| Un estado `dispatched`, como el `sent` del legacy | El `sent` del legacy era un estado de **cotizacion** reutilizado, y el v2 no tiene modulo de despacho: un estado sin funcion es un estado que nadie sabe mover. |
| Borrar el pedido al convertirlo | Un hecho no se borra: el pedido se convierte, y el `sale_id` dice qué factura salio de el. |
