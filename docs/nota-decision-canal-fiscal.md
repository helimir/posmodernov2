# Nota de decisión: ¿por qué canal fiscal emite el cliente?

> **Para qué sirve**: para la reunión de decisión con el cliente y su asesoría
> legal. No es un documento técnico: es la pregunta, las opciones, lo que cada una
> cuesta y lo que desbloquea.
> **Quién decide**: el cliente, con su asesoría legal. **El sistema implementa
> los canales como dato** (`fiscal_providers.kind`), de modo que la decisión no
> obliga a tocar el código: obliga a elegir una fila.
> **Estado**: el sistema ya está construido y probado (194 tareas del change
> `fase0-fundaciones`, la Fase 3 completa). Esta nota no pide software: pide una
> decisión con fecha.

---

## 1. Qué se está decidiendo (y qué NO)

**No se decide** cómo se emite un comprobante en el papel, ni el correlativo, ni
la base imponible: eso ya está hecho, con dos series y reserva atómica.

**Se decide una sola cosa**: **quién asigna el número de control** y **a quién
se le remiten los documentos**. Y esa respuesta tiene tres ejes, que suelen
confundirse:

1. **El número de control** (F2 art. 29; F1 art. 42.1): el research lo dice sin
   rodeos — *"el número de control lo asigna la imprenta, no el emisor"* y *"es
   entrada, no salida, del emisor"*.
2. **La estructura técnica** (F2 art. 18.6): la que el emisor remite para su
   validación.
3. **El registro ante el SENIAT** (F1 art. 44): el automatizado **mensual**.

**Y un dato de la propia ley que cambia el panorama**: el emisor **debe
contratar una imprenta digital autorizada** (F2 art. 18.4) — **salvo que él
mismo lo sea** (F1 art. 39: el sistema puede actuar como imprenta, como persona
jurídica domiciliada en el país). Y el **Portal Web y la Aplicación Móvil del
SENIAT son gratuitos y no requieren intermediario** (F1 art. 4.1.1): en ese
canal, el control lo asigna el propio SENIAT.

## 2. Las cuatro opciones, con lo que cuesta cada una

| | **A. Portal/App del SENIAT** | **B. Imprenta digital de terceros** | **C. El sistema del cliente como imprenta** | **D. Máquina fiscal** |
|---|---|---|---|---|
| **Quién pone el control** | El SENIAT | La imprenta | **Nosotros** | El hardware |
| **Qué hay que contratar** | Nada | Una imprenta autorizada | La habilitación del propio sistema | El equipo |
| **Documentación que falta** | La API del Portal (**O4**) | Su API + el Manual Técnico (**O1**) | El procedimiento de habilitación (**O5**) y el criterio (**O6**) | El formato del equipo |
| **Si ese canal se cae** | **No se emite** | **No se emite** | Se sigue emitiendo | Depende del equipo |
| **Lo que queda pendiente** | La remisión (F1 art. 7) | La remisión | **La remisión mensual** (art. 44) y las causales de revocación (art. 34) | La remisión |
| **Plazo cierto** | El de la documentación | El de la documentación | **30 días hábiles** (O5) | El de la documentación |

## 3. La recomendación: **C, el rol dual**

**La razón no es que sea más fácil: es que cambia la naturaleza del bloqueo.**

- Con **B** (una imprenta de terceros), **cada venta** depende de su API: si
  su servidor está caído, el POS **deja de emitir**. Es una dependencia
  **por venta**, y nadie ha visto aún el contrato de ese intercambio.
- Con **C**, el control sale de **nuestra propia serie de control** — que es
  exactamente lo que el sistema **ya hace y ya tiene probado** (la reserva
  atómica `UPDATE … RETURNING`, y la regla de F2-04: *el control lo reserva el
  emisor solo cuando es también la imprenta*). **Cero código nuevo de canal.**
- Y lo que queda pendiente con C es el **registro automatizado mensual** (art.
  44): un trámite **mensual**, que la contabilidad del cliente puede hacer a
  mano mientras tanto. Un trámite mensual se puede hacer a mano; una
  dependencia por venta, no.

**El coste de C**, que hay que decir en voz alta: el cliente asume las
obligaciones de la imprenta (el registro mensual, art. 44, y las causales de
revocación, art. 34), tiene que **habilitarse** (O5: **30 días hábiles**), y
la habilitación **depende de un criterio que hay que confirmar** (O6: qué
requisitos técnicos exige un sistema propio para ser imprenta digital).

**Y la condición**: esto es una decisión **legal y de negocio del cliente**, no
nuestra. El sistema ofrece los canales; el cliente elige con su asesoría.

## 4. Lo que hay que responder en la reunión

1. ¿El cliente **puede y quiere** habilitar su sistema como imprenta digital
   (F1 art. 39)? → **Su asesoría legal** y la **Intendencia** (requisitos y
   plazo, O5).
2. ¿Cuándo **empieza** el reloj de los 30 días hábiles? → **hoy**, si la
   respuesta a la 1 es sí.
3. ¿Quién hace la **remisión mensual** mientras no haya formato (art. 44)?
   → La contabilidad del cliente, con el archivo que el sistema exporta.
4. ¿Se acepta la **ventana de dependencia** de la opción B o de la A (que no se
   emite si el canal se cae)? → Una pregunta de continuidad del negocio: ¿cuánto
   tiempo puede el POS quedarse sin emitir?

## 5. Consecuencia para el repositorio

- Si se elige **C**, el canal que ya está construido y probado
  (`LocalPrinterProvider` + la serie de control) pasa a ser el de producción, y
  **no hay que escribir el adaptador del Portal**. El `deliver()` y la consulta
  pública (F3-12) no cambian: son del emisor, no del canal.
- Si se elige **A** o **B**, el sistema necesita **una clase más** que implemente
  `ElectronicInvoiceProvider`, con su cliente HTTP y su catálogo de errores. El
  contrato, los *value objects*, el *outbox* y el reintento que reutiliza la
  reserva **ya están hechos**: sería una capa de traducción fina.
- **Un detalle a resolver si se elige A o B**: el dominio tiene hoy tres clases
  de canal —`printer` (el rol dual), `pac` (un tercero que asigna el control) y
  `portal` (la autoridad)—. La **imprenta digital de terceros** es el caso
  ordinario del emisor (F2 art. 18.4) y cae semánticamente en `pac`, pero el
  nombre no lo dice. Si el cliente va por ahí, conviene **renombrar o añadir el
  caso** antes de escribir el adaptador, para que el código no diga una cosa y
  el documento otra.

## 6. Lo que se puede pedir mientras tanto

La petición de la documentación que falta (Manual Técnico, contrato del Portal,
procedimiento de habilitación, listado de imprentas) está en
**`docs/peticion-manual-tecnico-y-api-seniat.md`**. Se puede enviar **ya**, con
independencia de la decisión: son cuatro puntos con su artículo, y el que tiene
plazo cierto (O5) no espera a los demás.

---

**Referencias internas**: `research/senat-venezuela.md` (artículos 4.1.1, 18.4,
18.6, 29, 39, 42.1, 44; decisiones D1 y D2; bloqueos O1, O4, O5 y O6),
`app/Domain/Fiscal/Enums/ProviderKind.php` (los canales como dato),
`docs/adr/0002-actor-intermedio-imprenta-digital.md` (por qué existe el actor
intermedio).
