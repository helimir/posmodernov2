- [x] **F3-80** **La bitacora y los informes de los pagos.** Dep: la auditoria (U-6)
    - **F3-80-a (PR #418, fusionada)**: la **bitacora de cobros** ✗ (`/cobros` ✗: cada pago con su cliente ✗, su medio ✗ y su importe ✗) ✗ + el permiso `payments.read` ✗ ✗.
    - **F3-80-b (PR #420, fusionada)**: la **bitacora de pagos a proveedor** ✗ (`/pagos-proveedor` ✗), la hermana de la anterior ✗ (comparten el permiso ✗) ✗.
    - **F3-80-c (PR #422, fusionada)**: el **informe de los pagos de venta** ✗ (`/reportes/ventas/pagos` ✗), con su suma en el dominio ✗ (`SalePaymentsReport` ✗) ✗ y su exportacion CSV ✗ ✗.
    - **F3-80-d (PR #424, fusionada)**: el **informe de los pagos a proveedor** ✗ (`/reportes/proveedores/pagos` ✗), la hermana del anterior ✗ ✗.
    - **F3-80-e (PR #426, fusionada)**: el **aging de proveedores** ✗ (`/reportes/proveedores` ✗: quien debe ✗, cuanto ✗ y desde cuando ✗) ✗, armado con las **mismas fuentes que arman el saldo** ✗ ✗.
- [x] **F3-79** **El SMS: un credito de primera clase.** Dep: la auditoria (U-5)
    - **F3-79-a (PR #396, fusionada)**: el **ADR-0009** ✗ (el SMS es un OUTBOX ✗, el transporte es una INTERFAZ ✗, las credenciales nunca en la base ✗, Twilio como primer gateway real ✗) ✗ + el **vocabulario** de los **cinco estados** ✗ (`pending` ✗, `sending` ✗, `sent` ✗, `failed` ✗, `dead` ✗) ✗.
    - **F3-79-b (PR #398, fusionada)**: la **migracion** ✗ (el lease del reclamo ✗, el `CHECK` de los cinco estados con las columnas que van con cada uno ✗, y el prefijo de credenciales NULLABLE ✗) ✗ + el **catalogo de transportes** ✗ (el local sin credenciales ✗ y el Twilio con su prefijo ✗) ✗.
    - **F3-79-c (PR #400, fusionada)**: el **dominio** ✗ (encolar ✗, reclamar con exclusividad ✗, marcar lo enviado y lo fallido ✗, y los pendientes respetando la hora programada ✗) + sus **ocho codigos** ✗.
    - **F3-79-d (PR #402, fusionada)**: el **CONTRATO** del transporte ✗ (`SmsGateway` ✗) con sus dos objetos de valor ✗ + el **transporte local** ✗ (el que no sale a la red ✗) + el **resolvedor** ✗.
    - **F3-79-e (PR #404, fusionada)**: el **trabajo** que envia ✗ (`DispatchSms` ✗) + el **reproductor** ✗ (`ops:deliver-sms` ✗) + el **interruptor del modulo** ✗ (`SMS_ENABLED` ✗, apagado hasta validar el canal ✗) ✗.
    - **F3-79-f (PR #406, fusionada)**: el **transporte de TWILIO** ✗ (el primero real ✗), con las credenciales resueltas en runtime ✗ y sin secreto ausente como error de arranque ✗.
    - **F3-79-g (PR #408, fusionada)**: la **pantalla** del catalogo de transportes ✗ + sus **permisos** ✗ (`sms.read` ✗ y `sms.update` ✗: mirar no es encender ✗) ✗ + el **interruptor** ✗.
    - **F3-79-h (PR #410, fusionada)**: las **plantillas** ✗ (el aviso de la factura ✗, el saludo de cumpleanos ✗ y el mensaje de campana ✗) + la **composicion** ✗ (el texto se compone al encolar ✗, y un marcador sin dato es un fallo ✗) ✗.
    - **F3-79-i (PR #412, fusionada)**: la **puerta del envio** ✗ (`POST /api/sms/envios` ✗, con su permiso `sms.send` ✗) ✗.
    - **F3-79-j (PR #414, fusionada)**: la **pantalla del envio** ✗ (el cliente ✗, la plantilla ✗ con su texto ✗, los datos de sus marcadores ✗, el transporte ✗ y la hora ✗) ✗.
    - **F3-79-k (PR #416, fusionada)**: el **informe** de las entregas ✗ (todos los mensajes ✗, con su estado ✗, sus intentos ✗ y lo que respondio el transporte ✗) ✗ + el **reenvio** ✗ (un acto humano ✗: solo lo que fallo o se agoto ✗, y los intentos no se borran ✗) ✗.

- [x] **F3-68** **El prestamo: un credito de primera clase.** Dep: la auditoria (U-3)
    - **F3-68-a (PR #386, fusionada)**: el **ADR-0008** ✗ (que invierte el prestamo del legacy ✗: el legacy prestaba a la TIENDA ✗ y el v2 presta a un cliente ✗) ✗ + los **estados** del prestamo ✗ (`draft` ✗, `active` ✗, `paid` ✗, `cancelled` ✗) ✗ + el **interes simple** ✗ (`QuotaSchedule` ✗: la misma aritmetica que reparte el plan de cuotas de una venta ✗) ✗.
    - **F3-68-b (PR #387, fusionada)**: las **tablas** del prestamo ✗ (`loan_schedules` ✗ + la traza de las escrituras ✗) ✗ + su **tipo propio** en los dos libros ✗ (`loan` ✗ en el libro del cliente ✗ y `loan` ✗ en el catalogo de asientos ✗) ✗ ✗.
    - **F3-68-c (PR #388, fusionada)**: el **dominio** del prestamo ✗ (se concede ✗ y se lee ✗) con sus **diecinueve codigos** ✗ ✗.
    - **F3-68-d (PR #389, fusionada)**: el **dinero sale de la caja** ✗ (al activar ✗: la cartera debita el total ✗, la caja acredita el principal ✗ y los ingresos acreditan el interes ✗) ✗, en **una transaccion** ✗ ✗.
    - **F3-68-e (PR #390, fusionada)**: el **dinero vuelve** ✗ (al cobrar ✗, por el camino de siempre ✗: `CustomerPaymentService` ✗) ✗ con el prestamo **bloqueado** ✗ (`lockForUpdate` ✗) ✗ ✗.
    - **F3-68-f (PR #391, fusionada)**: la **ficha** del prestamo ✗ (sus cifras ✗, su calendario ✗ y lo que debe ✗) ✗ y su **cancelacion** ✗ (con su motivo ✗) ✗ ✗.
    - **F3-68-g (PR #392, fusionada)**: la **puerta** del prestamo ✗ (cinco permisos ✗, sus seis rutas ✗ y el controlador ✗) ✗ ✗.
    - **F3-68-h (PR #393, fusionada)**: la **lista** del prestamo ✗ en el backoffice ✗ ✗.
    - **F3-68-i (PR #394, fusionada)**: la **pantalla** de la ficha ✗ y su **E2E** ✗ ✗ ✗.

- [x] **F3-67** **Los pedidos: se rehacen como entidad de primera clase.** Dep: la auditoria (U-4) y la decision del
  mantenedor
    - **F3-67-a (PR #364, fusionada)**: el **ADR-0007** ✗ (que cita el §9.1 del mapa ✗ y reconcilia las dos autoridades
      que se contradecian ✗) + las tablas `orders`/`order_items` ✗ + la **serie propia** del pedido ✗ (papel `order` ✗: un
      pedido que nadie convierte no puede quemar un correlativo fiscal ✗) ✗.
    - **F3-67-b (PR #366, fusionada)**: el **dominio** del pedido ✗ (registrar y leer ✗) con sus seis codigos ✗.
    - **F3-67-c (PR #376, fusionada)**: las **transiciones** ✗ (confirmar ✗, cancelar ✗, listar ✗ y facturar ✗) con sus ocho
      codigos ✗ ✗.
    - **F3-67-d (PR #369, fusionada)**: la **puerta** ✗ (cuatro permisos ✗, sus rutas ✗ y el controlador ✗) + la caja cobra
      el pedido ✗ ✗.
    - **F3-67-e (PR #371, fusionada)**: la **lista** del pedido ✗ ✗.
    - **F3-67-f (PR #373, fusionada)**: la **ficha** del pedido ✗ y su **E2E** ✗ ✗.

- [x] **F3-78** **El reproductor del correo de la cotizacion y la pantalla que dice si salio.** Dep: F3-77
    - **F3-78a (PR #358, fusionada)**: el **modelo de la cotizacion lo compone el dominio** ✗ (no el controlador ✗),
      porque un trabajo que lleva el modelo en su carga util **no se puede reencolar** ✗ sin el ✗, y el enlace
      firmado caduca ✗: un enlace congelado en el encolado es un enlace que llega muerto ✗.
    - **F3-78b (PR #361, fusionada)**: el **reproductor** `ops:deliver-quotations` ✗ (cada cinco minutos ✗) re-arma
      los acuses `failed` ✗ y los `sending` con el **lease vencido** ✗ ✗, dentro del tope de intentos ✗ ✗, y **no toca**
      los `sent` ✗ (un hecho ✗) ni los `dead` ✗ ✗.
    - **F3-78c (PR #362, fusionada)**: la **pantalla** de la cotizacion dice **lo que respondio el transporte** ✗ del
      ultimo envio ✗ (aceptado ✗, rechazado con su motivo ✗, intentos agotados ✗) y a quien se le mando ✗.

- [x] **F3-77** **El correo de la cotizacion tambien deja acuse.** Dep: F3-51, F3-53, F3-73, F3-76
    - **F3-77 (PR #356, fusionada)**: el correo de la cotizacion abre su **fila en la tabla general** ✗
      (`document_type='quotation'` ✗, `channel='email'` ✗, `message_type='quotation_email'` ✗) · el acuse se
      escribe **antes** de encolar ✗ · el trabajo **reclama** el acuse en una sola sentencia ✗ y deja `sent` solo
      si el **transporte** lo acepto ✗ · y la cotizacion **no se deshace nunca** ✗.

- [x] **F3-76** **Los dos acuses son uno: el acuse fiscal y el general, en la misma tabla.** Dep: F3-73, F3-75
    - **F3-76-a (PR #353, fusionada)**: la **migracion** que **mueve** las filas del acuse fiscal a la tabla general
      (`document_type='fiscal_document'`, `message_type='receipt'` ✗, sin `ON CONFLICT` ✗: un choque debe fallar la
      migracion y no perder un acuse ✗) y **elimina** `fiscal_document_deliveries` ✗ · y su `down()` **dice que
      no se puede deshacer** ✗ (nombra el documento y el canal ✗).
    - **F3-76-b (PR #354, fusionada)**: el dominio fiscal usa el acuse general ✗ (una sola verdad ✗) · el
      **reenvio** es un **segundo mensaje** ✗ (`receipt_resend_N` ✗: un acuse resuelto es un hecho ✗) · y los
      codigos fiscales del acuse se retiran ✗ (el inventario del dominio baja de 286 a **283** ✗).

- [x] **F3-75** **El aviso de la caducidad: quien pidio el alta se entera de que su solicitud se cerro.** Dep: F3-73, F3-74
    - **F3-75a (PR #346, fusionada)**: la **clave del acuse** pasa a ser **(documento, canal, mensaje)** (columna
      `message_type` sin valor por defecto) · y se **libera el correo** de una solicitud ya decidida (solo bloquean
      las **pendientes** y los usuarios existentes).
    - **F3-75b (PR #349, fusionada)**: el **aviso** de la caducidad (el mismo transporte, otro mensaje) con su
      acuse y su copy en los dos idiomas.
    - **F3-75c (PR #350, fusionada)**: el **cableado** en el planificador (cerrar y avisar son el mismo trabajo) y
      que el aviso salga **una sola vez**.

- [x] **F3-74** **El planificador que cierra las solicitudes de alta vencidas.** Dep: F3-72-a
    - **F3-74 (PR #344, fusionada)**: el plan cierra cada cinco minutos las solicitudes **vencidas**
      (`ops:expire-enrollment-requests`), **sin autor** (la cerro el tiempo) y **dejando constancia**
      (`enrollment.expired`) · y de paso **arregla un defecto del dominio**: `expire()` pasaba por el guard
      que veta las vencidas, asi que **no podia cerrar nunca**.

- [x] **F3-73** **El aviso del alta: el correo a quien la pide y el ACUSE de la entrega.** Dep: F3-72-b, F3-51, F3-53
    - **F3-73a (PR #340, fusionada)**: el **acuse** como tabla GENERAL (`document_deliveries`, con `document_type`,
      `document_id` y `channel`) y su dominio (`App\Domain\Delivery\DocumentDelivery`): **una fila por documento y
      canal** que dice si llego. La fila se puede editar **mientras no esta resuelta**; un `sent` o un `dead` es un
      hecho y **la base de datos** prohibe editarlo o borrarlo (append-only de verdad).
    - **F3-73b (PR #342, fusionada)**: el **aviso**: un correo al correo de quien pidio el alta, en cola (no en la
      peticion), que dice que su solicitud **esta esperando**; con su trabajo (`DeliverEnrollmentNotice`), su
      **reproductor** (`ops:deliver-enrollment-notices`) y su **acuse**.

- [x] **F3-72-c** **El lado del administrador: la cola de las solicitudes de alta y su decision.** Dep: F3-72-a, F3-72-b
    - **F3-72-c1 (PR #336, fusionada)**: el ALTA de una persona se muda al **dominio** (`domain.personas.*`) con los
      mismos textos: el rol tiene que existir, las tiendas son del negocio y estan dentro del ambito del rol.
    - **F3-72-c2 (PR #337, fusionada)**: la **puerta** de la cola (aprobar y rechazar) con el permiso `user.create`
      (aprobar una solicitud ES dar de alta a una persona) y **dos auditorias** al aprobar (`user.created` y
      `enrollment.approved`).
    - **F3-72-c3 (PR #338, fusionada)**: la **pantalla** con la seccion "Solicitudes pendientes" y sus dos acciones
      (aprobar con usuario, contrasena, rol y tiendas; rechazar con su motivo), y su **E2E**.

- [x] **F3-72** **El registro publico: una SOLICITUD con aprobacion, no una persona.** Dep: F3-71-a
    - **F3-72-a (PR #330, fusionada)**: el DOMINIO de las solicitudes (pedir, la cola, aprobar, rechazar y
      caducar) · **once codigos** en el catalogo · la fila es una **FILA y no tres columnas** (se aprueba o se
      rechaza, y las dos son hechos: con columnas solo se guardaria el ultimo y el rechazo se perderia) · el
      **correo es la identidad** (se pide una vez, sin distinguir mayusculas) · **caduca a los 30 dias** y se
      cierra **sin autor** (la cerro el tiempo, no una persona).
    - **F3-72-b (PR #332, fusionada)**: la **PUERTA** publica deja una solicitud y la persona **fuera** (nada de
      `Auth::login`) · la **contrasena no se pide** (la pone el administrador al aprobar) · la puerta esta
      **limitada** (cinco por minuto) · el motivo de un dato mal puesto sale del **catalogo** · y la solicitud
      queda **anotada** (`enrollment.requested`), aunque la pidiera alguien sin sesion.

- [x] **F3-65-f** **La pantalla de la numeracion: las tres listas en una sola pantalla, con sus tres pestanas.**
  Dep: F3-65-e
    - **F3-65-f (PR #327, fusionada)**: UNA pantalla con TRES pestanas (alicuotas, formas de pago y monedas) ·
      cada lista con su estado y su accion · la confirmacion **pide la fuente** (y quien confirma es el usuario de
      la sesion) · el medio de pago se ofrece o deja de ofrecerse **en esta tienda** · y la moneda **no se apaga**
      ni se borra (no tiene estado). Su copy va en el area `numeration` y su entrada en el menu, con su permiso.
    - **F3-65-f2 (PR #328, fusionada)**: el recorrido en el navegador, con sus `data-testid`.

- [x] **F3-65-e** **La puerta de la numeracion: ver las tres listas, confirmar una tasa y administrar las
  formas de pago.** Dep: F3-65-b, F3-65-d, F3-65-d2, F3-65-d3
    - **F3-65-e (PR #324, fusionada)**: siete rutas con su permiso **junto a la ruta** · **cuatro permisos, y uno
      aparte**: `numeration.confirm` (confirmar una tasa es **certificar un hecho contable**: quien, cuando y con
      que fuente; no es instalar ni supervisar) · la **fuente es obligatoria** (sin respaldo, una cifra no se
      defiende) · el **estado de un medio de pago es por tienda** (el que lee la caja) · y cada escritura deja
      **constancia** (`numeration.*`).

- [x] **F3-65-d3** **Las monedas: la del pais se lee, las de mas se anaden, y ninguna se borra.** Dep:
  F3-65-a
    - **F3-65-d3 (PR #321, fusionada)**: la moneda de una tienda **no se elige en un formulario**: sale del pais
      y de su perfil fiscal, y son **datos** (cambiar de pais = insertar filas), asi que la del pais es de
      **lectura** · lo que **si** se anade son **monedas de mas**, con su **codigo como clave natural** (ISO
      4217: tres letras) y su unicidad · una moneda **no se borra ni se desactiva**: no tiene estado (los
      precios ya escritos la usan como un hecho) · y la lista **se pagina**. De paso, el copy del catalogo
      queda **sin duplicados**.

- [x] **F3-65-d** **La numeracion: las alicuotas se confirman y las formas de pago se administran.** Dep:
  F3-65-a
    - **F3-65-d (PRs #317 y #319, fusionadas)**: `TaxRateCatalogue::confirm()` es la **UNICA** via para salir de
      `pending_confirmation`, y guarda **quien** confirmo (el usuario de la sesion), **cuando** y **con que
      fuente** (`source_ref`): sin fuente **se rechaza** (una cifra que nadie respalda no se defiende) · un
      formulario que reescriba la fila **no confirma una tasa** · y el estado nuevo es `confirmed` (no
      `verified`, que significa "cita cotejada") · el maestro del medio de pago es **global** y su **estado es
      por tienda** (`payment_method_stores.status`, el que lee la caja) · y un medio de pago nuevo **no se
      ofrece** en ninguna tienda.

- [x] **F3-65** **Los catalogos maestros se administran: una pantalla de taxonomias.** Dep: F3-64, F3-65-a
    - **F3-65 (PRs #311, #313 y #315, fusionadas)**: el cliente entra en "Maestros del catalogo" (`/catalogos`) y
      tiene **cuatro pestanas** (categorias, marcas, unidades y cajas) · en cada una **da de alta** (codigo y
      nombre; la categoria, su padre), **edita** el nombre (el codigo es clave natural y no se mueve), **apaga** y
      **enciende** · el estado de cada maestro **se ve siempre** (activo/inactivo) · **no hay forma de borrar**
      (apagar es la operacion, ADR-0004) · la puerta es **propia** (permisos `taxonomy.read`, `taxonomy.create`,
      `taxonomy.update`: el catalogo maestro y el de productos son dos puertas) y **anota cada escritura**
      (`taxonomy.created/renamed/deactivated/activated`).

- [x] **F3-65-a** **Los catalogos maestros tienen reglas: se dan de alta, se editan y se apagan.** Dep:
  F3-64
    - **F3-65-a (PR #311, fusionada)**: el dominio `TaxonomyCatalog` da de alta, edita, **apaga** y **enciende** las
      cuatro taxonomias (categorias, marcas, unidades y cajas) · el producto **deja de ofrecer un maestro apagado**
      · **no se borra** (ADR-0004: un maestro que se usa se apaga) · el codigo es **clave natural** y no se
      normaliza a mayusculas (el corte busca `alimentos`, no `ALIMENTOS`), pero su unicidad **no distingue
      mayusculas** · y la columna que faltaba de verdad (`is_active` en los cuatro maestros) entra **sin tablas
      nuevas**.

- [x] **F3-64** **El panel dice como va el negocio.** Dep: F3-11, F3-61, F3-63
    - **F3-64 (PRs #307, #308 y #309, fusionadas)**: la pantalla principal deja de ser el
      `PlaceholderPattern` del starter (37 lineas, cero informacion) y pasa a **decir como va el negocio de la
      tienda activa**: su nombre, su **fecha de negocio** y el estado del dia · **las ventas del dia** (cuantas,
      total e impuesto) · **la caja del dia** (lo que entro, el saldo en curso, el desglose por medio de pago y
      la diferencia) · **lo que se esta acabando** (existencias bajo el umbral, por lotes) · y **lo que espera
      una decision** (las solicitudes de anulacion pendientes, solo para quien puede ejecutarlas) · el panel es de
      **una sola tienda** (la activa: ahi se opera) y **no ofrece acciones**: informa.

- [x] **F3-71-b** **Se da de alta una TIENDA desde la aplicacion.** Dep: F3-61, F3-62, F3-71-a
    - **F3-71-b (PRs #298, #301 y #303, fusionadas)**: el alta escribe sus **cinco piezas en una
      transaccion** (la tienda con su nombre y su codigo natural, su pais, su `store_settings` con la zona
      horaria **del pais**, su inscripcion fiscal, su **plan de cuentas por defecto** —que ahora es del
      DOMINIO, `DefaultChartOfAccounts`, no de la sembradora— y el **medio de pago en efectivo**) · y lo que
      **NO inventa** (ni cuenta de caja, ni serie fiscal, ni saldos) queda escrito en el dominio: un saldo lo
      firma una persona · la puerta del arranque **no bloquea** a una tienda recien creada (no hay nada que
      bloquear) y **en cuanto tiene algo que certificar la nombra** · y la pantalla nueva `/tiendas` lista
      **las tiendas del negocio** (la de demostracion, fuera) · con su permiso propio `store.create` y su
      auditoria `store.created`.

- [x] **F3-71-a** **Se da de alta una PERSONA desde la aplicacion.** Dep: F3-61, F3-62
    - **F3-71-a (PR #296, fusionada)**: la pantalla de `/usuarios` tiene su tarjeta "Nueva persona" (usuario,
      nombre, correo, movil opcional, clave y su repeticion, **rol** y las **tiendas donde opera**) · el alta
      escribe persona, vinculos y nota **juntas** (una transaccion) y queda **auditada** (`user.created`) · el
      permiso es **nuevo** (`user.create`: instalar no es supervisar) · el servidor **comprueba la frontera del
      rol** (una tienda que su rol no alcanza se rechaza) · y las tiendas del alta salen de `BusinessStores`,
      asi que la tienda de demostracion no se ofrece cuando hay tiendas del negocio.

- [x] **F3-63** **El mapa funcional del legacy contra el v2: que funcion falta.** Dep: F3-36, F3-61, F3-62
    - **F3-63 (PR #294, fusionada)**: `docs/mapa-funcional-contra-el-v2.md` audita **funcion por funcion** las 90
      pantallas del legacy contra el v2 (no por nombres: por lo que hacen): 14 cubiertas, 27 cubiertas con
      diferencia y **49 FALTAN** · y de los **94 defectos** del legacy, **74 estan resueltos, 20 arrastrados y
      NINGUNO de los P0 se repite** (los 20 arrastrados son funciones ausentes, no bugs repetidos) · y quedan
      **11 unidades candidatas** con su gravedad (el panel vacio, los catalogos maestros sin administrar, los
      prestamos, los pedidos, el SMS, la bitacora de cobros, 9 informes, el alta de personas y tiendas, las
      cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas).

- [x] **F3-62** **El POS no ofrece la tienda de demostracion, y el despliegue avisa si la encuentra.** Dep:
  F3-11, F3-61
    - **F3-62 (PR #292, fusionada)**: el selector de tienda y la caja leen **la MISMA regla** que la puerta y el
      checklist (`BusinessStores`): el POS ofrece **solo las tiendas del negocio** · si el ambito del usuario solo
      tiene la tienda de demostracion, el selector **no ofrece nada** · **`ops:check-deployment` AVISA** (no
      bloquea) si encuentra una tienda de demostracion activa, y dice que hacer: desactivarla en esa base · y la
      **venta de humo** sigue siendo en la tienda de demostracion, pero la **encuentra por su clave natural**.

- [x] **F3-61** **La puerta del arranque tampoco cuenta la tienda de demostracion.** Dep: F3-58, F3-60
    - **F3-61 (PR #290, fusionada)**: la puerta (`ops:check-opening-balances`) **ya no cuenta** la tienda de
      demostracion (el checklist lo hacia desde la F3-58, pero la puerta **tenia su propia iteracion** y se
      quedo atras) · la regla "que tienda cuenta" vive ahora **en un solo sitio**
      (`app/Domain/Stores/BusinessStores.php`) y el literal `DEMO` **se escribe una vez**, con un guardian que
      barre `app/` y `database/seeders/` · y no se esconde: la puerta dice cuantas tiendas dejo fuera · una
      tienda **real** sin certificar **sigue bloqueando** (codigo 1) · y el rodeo de apagar la tienda demo en
      la base de usar y tirar **desaparece de la guia**.

- [x] **F3-60** **La guia del ensayo: el dia del corte se ensaya de punta a punta.** Dep: F3-35, F3-58, F3-59
    - **F3-60 (PR #288, fusionada)**: `docs/guia-del-ensayo.md` con el guion **verificado** (montar la base de usar
      y tirar, correr el ensayo, archivar la evidencia, que hacer si falla y las trampas) · la **evidencia que se
      archiva** es la SALIDA del comando (el ensayo y el checklist `--json`), no los ficheros de la extraccion
      (que el comando borra) · y el ensayo se puede **repetir** (es idempotente). El ensayo **se corrio de
      verdad** contra el espejo de pruebas y su salida real esta en la guia.

- [x] **F3-59** **El ensayo del corte cubre la EXTRACCION: el legacy se extrae a si mismo.** Dep: F3-35, F3-58
    - **F3-59 (PR #286, fusionada)**: el ensayo gana `--legacy` (+ `--legacy-store`, `--as-of` y
      `--stock-values`) y **extrae del legacy las cifras y el catalogo ANTES de ensayar**, con los MISMOS
      comandos que el dia usa · `--csv` y `--legacy` son **mutuamente excluyentes** (y `--catalogue` con
      `--legacy` tambien) · sin `--legacy` el ensayo es **exactamente** el de antes · la extraccion escribe
      **ficheros, no datos** (el temporal se borra) · y el codigo de salida **sigue siendo el veredicto**. Era
      uno de los dos pasos del corte que **no se ensayaban**.

- [x] **F3-58** **LA SENAL DEL VEREDICTO ES VERDAD: la tienda demo no bloquea, el codigo de salida no miente y
  el despliegue sabe que existe el legacy.** Dep: F3-35, F3-15
    - **F3-58 (PR #284, fusionada)**: la **tienda de demostracion** no cuenta en el checklist (no es una
      tienda del negocio) y **no se esconde** (el resumen dice cuantas quedan fuera) · el **codigo de salida del
      ensayo es el veredicto**, con y sin `--confirm` (y sin `--confirm` no se escribe nada) · y
      **`.env.example` dice las claves `LEGACY_DB_*`** que el despliegue lee. Es el primer bloque de la
      estimacion del corte (`docs/estimacion-del-corte.md`).

- [x] **F3-57** **EL CSS TERMICO VIVE EN UN SOLO SITIO: el Z y el comprobante dejan de copiarlo.** Dep: el papel
  del comprobante (0.8) y el del Z (Fase 1)
    - **F3-57 (PR #280, fusionada)**: el CSS del papel termico estaba **copiado** en el Z y en el comprobante
      (44 reglas de base mas el bloque `@media print`), y una copia se queda vieja · ahora vive en **dos
      partials compartidos** (`thermal-paper` y `thermal-print`) y cada vista conserva **sus reglas propias**
      · el CSS que sale es **exactamente el mismo** (reglas y orden, comprobado contra el original) · y una
      prueba vigila que la copia **no vuelva**.

- [x] **F3-56** **EL REINTENTO Y LA REIMPRESION DEJAN CONSTANCIA EN LA AUDITORIA.** Dep: F2-13
    - **F3-56 (PR #278, fusionada)**: un trabajo **reimpreso** o **reintentado a mano** queda **escrito**, con
      quien lo hizo y desde donde (`print_job.reprinted` y `print_job.retried`) · la reimpresion **dice que
      trabajo se reimprimio** (una reimpresion sin el original no se puede revisar) · y la constancia la
      escribe el **BORDE**, no el dominio: el dominio tambien reencola los trabajos con el lease caducado (el
      bombeo), y eso es una maquina sin actor.

- [x] **F3-55** **LA FICHA DE LA VENTA DICE SI SU DIA ESTA CERRADO, y ofrece el camino para reabrirlo.** Dep:
  F3-03, F3-45
    - **F3-55 (PR #276, fusionada)**: una venta de un dia cerrado no se anula sin reabrir ese dia (el Z
      sellado es el cierre HECHO), y el servidor ya lo decia con un 422 · la ficha **dice si el dia de la
      venta esta cerrado** con el estado que lee el **dominio** (`CashRegisterService::statusFor()`) ·
      **ofrece el enlace al dia de la caja** a quien puede reabrirlo · **sin el permiso el aviso es solo
      texto** (un enlace que no lleva a ningun sitio es una trampa) · y con el dia abierto no hay aviso.

- [x] **F3-54** **LA VUELTA ATRAS DE UN ROL DE ENUM: se niega si tiene asientos, y retira el rol cuando no
  los tiene.** Dep: F3-42, F3-47
    - **F3-54 (PR #274, fusionada)**: las **cinco** migraciones que anaden un valor al enum `account_role`
      tenian un `down()` que **no hacia nada** (PostgreSQL no tiene `DROP VALUE`), y un rollback "exitoso"
      no cambiaba nada · lo que **si** se puede deshacer es el **ROL**: la vuelta atras **se niega** si el
      rol tiene asientos (retirarlo dejaria movimientos huerfanos) y **retira el rol de las tiendas**
      cuando no los tiene · es una **regla de clase** (las cinco comparten el trait `EnumRoleRollback`) ·
      y el valor del enum se queda, dicho por que.

- [x] **F3-53** **EL CORREO DE LA COTIZACION SE ENCOLA: un fallo del correo no pierde la entrega.** Dep:
  F3-51
    - **F3-53 (PR #272, fusionada)**: el correo **se encola** (no se envia en la peticion): un fallo del correo
      **no pierde la entrega** (la cola reintenta y el fallo queda visible) · la respuesta dice lo que paso:
      **202** con `queued: true` · la auditoria registra `quotation.email_queued` · y el copy dice que la
      cotizacion **va camino**, no que se envio. El **acuse** con lease y reintentos sigue siendo de los
      documentos fiscales (F3-12).

- [x] **F3-52** **LA CADENA DE TRANSITO EN LA CONFIGURACION: el plan de cuentas avisa cuando esta partida.** Dep:
  F3-47, F3-48
    - **F3-52 (PR #270, fusionada)**: el plan de cuentas **avisa** cuando dos tiendas no usan la **misma cuenta
      de transito** (el "en camino" de la cadena queda partido y no netea a cero) · la regla vive en el
      **dominio** (`ChartOfAccounts::transitChain()`): la pantalla no deduce nada · el aviso **dice que cuenta
      usa cada tienda** · es un **aviso, no un bloqueo** (es configuracion) · y se **recarga** cuando cambia un
      rol.

- [x] **F3-51** **LA COTIZACION SE ENTREGA POR CORREO: el aviso con el enlace a su papel.** Dep: F3-31,
  F3-37
    - **F3-51 (PR #268, fusionada)**: la cotizacion **se envia por correo** al cliente · el correo lleva el
      **enlace a su papel** (no un adjunto: no hay motor de PDF) y el enlace es una **URL firmada y
      temporal** (la firma es la credencial del cliente, que no tiene sesion, y caduca) · el contenido es
      **el mismo** que el de la puerta de la tienda · las cifras del correo son **las del papel** (el mismo
      `QuotationTemplate`) · **sin correo del cliente no se envia**, y **una cancelada tampoco** · y la
      puerta es `quotation.print`, el permiso que ya saca la cotizacion de la tienda.

- [x] **F3-50** **EL E2E DE LA DEVOLUCION AL ORIGEN: el recorrido que faltaba.** Dep: F3-49
    - **F3-50 (PR #266, fusionada)**: el recorrido en navegador de la devolucion: declarar, despachar y
      devolver con su motivo · el boton de confirmar **no** devuelve sin motivo · la ficha dice que la
      mercaderia **volvio**, el bloque del valor en camino **desaparece** y el motivo **queda escrito** ·
      y ni una clave en crudo. El dominio no se toca: la operacion ya estaba cerrada por la F3-49.

- [x] **F3-49** **LA DEVOLUCION DE LA MERCADERIA EN CAMINO AL ORIGEN: lo que viaja puede volver.** Dep:
  F3-46, F3-47
    - **F3-49 (PR #264, fusionada)**: el estado es **nuevo** (`returned`) y **no** es `cancelled` (anular es
      "nunca salio"; devolver es "salio y volvio") · el stock vuelve al **lote exacto de la traza**
      (`transfer_item_lot_consumptions`) y **no nace ningun lote nuevo** · el **libro no se reescribe**: el
      asiento de la salida se revierte con un **asiento NUEVO** en el origen (DEBE `1300000` / HABER
      `1310000`) y la cuenta en transito del origen vuelve a **cero** (el destino no recibio: no hay
      asiento suyo que revertir) · **una sola transaccion** · **motivo obligatorio** · solo **en transito** ·
      y el permiso es el de la anulacion (`transfer.create`): ninguno nuevo.

- [x] **F3-48** **El VALOR EN CAMINO SE INFORMA: lo que viaja ya no es invisible.** Dep: F3-39,
  F3-46, F3-47
    - **F3-48 (PR #262, fusionada)**: el inventario valorado **declara el valor en camino** como
      **linea propia** (el valor de los lotes **no se infla en silencio**) y el total **dice que lo
      incluye** · la cifra sale del **DOMINIO** (`TransferService::transitOf()`), la misma que lee la
      ficha del traslado (dos pantallas no pueden decir dos cifras) · y hay un **informe de la cuenta en
      transito** con el saldo por tienda y el **neto de la cadena**, que cuando **no netea** explica
      **por que** con motivos **probados** (mercaderia en camino, cuentas distintas, una tienda sin la
      cuenta, un ambito que solo llega a un lado) · y el neto cruza tiendas con el **`ReportScope` que
      ya existe**: ningun permiso nuevo.

- [x] **F3-47** **El STOCK EN TRANSITO CON CUENTA Y ROL: lo que viaja ya vale, y vale en el libro.** Dep: F3-39,
  F3-46
    - **F3-47 (PR #260, fusionada)**: el stock en transito **tiene cuenta** ✅ (`1310000` ✅ ✅, el siguiente
      libre del grupo 13 ✅ ✅) ✅ y rol propio ✅ (`inventory_in_transit` ✅ ✅, enum de Postgres ✅ ✅) ✅ → la
      contabilidad son **dos asientos, uno por tienda** ✅ ✅ ✅ (al confirmar ✅ ✅ el del origen ✅ ✅, al
      recibir ✅ ✅ el del destino ✅ ✅) ✅ → y **la cadena neta a cero** ✅ ✅ (la cuenta se vacia ✅ ✅ ✅ ✅) ✅ →
      y el aviso viejo ("cuentas distintas") ✅ ✅ se **retira** ✅ ✅ ✅ ✅ (el nuevo ✅ ✅ no bloquea el hecho
      ✅ ✅ ✅ ✅) ✅.

- [x] **F3-46** **El BACKOFFICE DE LAS TRANSFERENCIAS: el stock se mueve entre almacenes, y se ve.** Dep: F3-39
    - **F3-46 (PR #258, fusionada)**: la lista **pagina** ✅ y cada fila dice su importe ✅ · la ficha **dice si
      llego** ✅ (el stock **en camino** ✅ y su valor ✅ ✅ — que el inventario valorado **no cuenta** ✅ ✅) · el
      valor del stock en camino es **dominio** ✅ (no una deduccion ✅ ✅) · el **coste** se ve en el selector de
      lote ✅ · y la ficha tiene su **anular** ✅ (solo desde borrador ✅ ✅, con su motivo ✅ ✅, sin borrar ✅ ✅).

- [x] **F3-45** **La CAJA DEL DIA: "no abierta" NO es "cerrada".** Dep: F3-13, F3-18
    - **F3-45 (PR #256, fusionada)**: el aviso **no distinguia** un dia que nunca se abrio ✅ de uno que ya
      se cerro ✅ → ahora **si** ✅ → el estado viaja como un **prop fino** ✅ (`register_state` ✅, con los
      tres valores ✅) → y las dos pantallas lo **leen** de un **contrato compartido** ✅ (la pantalla no lo
      deduce ✅ ✅) → el aviso **cambia segun el caso** ✅ (invita a abrir ✅, o dice que no se puede ✅ y
      quien puede ✅) → y un usuario **sin `cash_day.reopen`** ✅ no ve una accion que no tiene ✅ ✅.

- [x] **F3-43** **Los ENLACES DEL MENU LATERAL: ninguna pantalla es huerfana.** Dep: F3-34, F3-37, F3-38,
  F3-39
    - **F3-43 (PR #252, fusionada)**: las cuatro pantallas que existian ✅ (cotizaciones ✅, campanas ✅,
      transferencias ✅ y tarjetas ✅) **no estaban en el menu** ✅ → ahora si ✅ · el menu **dice lo que puedes
      hacer** ✅ y el **permiso de las campanas se parte** ✅ (leer ✅ / declarar ✅ → el contador las ve ✅ ✅) ·
      los enlaces apuntan **por el nombre de su ruta** ✅ (Ziggy ✅, nunca una URL a mano ✅) · el copy sale
      del **catalogo** ✅ (area `common` ✅) · y el **mostrador no es un enlace** ✅ (tiene su propio layout ✅ ✅).
- [x] **F3-44** **El BACKOFFICE DE LAS TARJETAS SUELTAS: la pantalla que faltaba.** Dep: F3-34, F3-43
    - **F3-44 (PR #254, fusionada)**: una entrada de menu que abre un JSON ✅ **es un defecto** ✅ y se
      arreglo ✅ → ahora hay **pantalla** ✅ (el codigo ✅, el saldo ✅ **sumado de los movimientos** ✅ ✅, la
      caducidad ✅, el estado ✅ y si es anonima ✅) → y la prueba **afirma lo que el usuario ve** ✅ (el
      componente de Inertia ✅, no un 200 ✅ ✅) → y el escaner **prohibe** que una entrada abra un JSON ✅ ✅.

- [x] **F3-42** **El VALOR DEL STOCK Y LOS AJUSTES QUE FALTAN (proveedor y banco).** Dep: F3-15, F3-20,
  F3-41
    - **F3-42 (PR #250, fusionada)**: el enunciado estaba **desfasado** ✅ (el lote ya llevaba el valor ✅, el
      banco ya se corrigia ✅, el anticipo ya no se trasladaba ✅) → lo que faltaba era el **stock** ✅ y el
      **proveedor** ✅ · **corregir el stock es un CONSUMO** ✅ (del FIFO ✅, con su **traza** ✅: sin ella la
      correccion se confunde con una venta ✅) · el proveedor recibe **el mismo tratamiento** que el cliente
      ✅ (delta con su signo ✅, misma transaccion ✅, auditado ✅, idempotente ✅) · y el delta **dice su
      unidad** ✅.

- [x] **F3-41** **El ESTADO OPERATIVO DE LOS SALDOS: la firma es el acta, no la carga.** Dep: F3-15,
  F3-17, F3-20, F3-22
    - **F3-41 (PR #248, fusionada)**: la firma deja el **acta** ✅ y el estado **operativo** se deriva de
      **hechos** ✅ → al **recertificar** ✅, el libro se corregia ✅ y el estado operativo se quedaba con la
      cifra vieja ✅ (**dos verdades** ✅) · el **hecho de una certificacion es la suma de sus hechos** ✅ ·
      el **ajuste llega al mini-libro con su signo** ✅ y **en la misma transaccion** que el asiento ✅ (o
      entra el estado operativo y el libro, o ninguno ✅) · el **delta es la idempotencia** ✅ · y el comando
      **dice el por que** ✅ (una cifra del acta que no esta en el mini-libro **es una deuda que no se puede
      cobrar** ✅).

- [x] **F3-39** **LAS TRANSFERENCIAS ENTRE ALMACENES: el stock se mueve, y se ve.** Dep: F3-34
    - **F3-39 (PR #244, fusionada)**: las tablas estaban ✅ pero **no habia dominio ni pantalla** ✅ · una
      transferencia **mueve stock, no dinero** ✅ (ni ingreso ✅, ni gasto ✅, ni compra ✅: una sola
      cabecera ✅) y **el libro no se toca** ✅ (decidido con cuatro hechos ✅ y sostenido por una prueba ✅;
      si las dos tiendas tienen cuentas distintas, **se avisa** ✅ sin bloquear el hecho ✅) · el stock se
      mueve **en dos tiempos** (en transito ✅: sale y no ha llegado ✅) y el **lote de destino nace con el
      mismo coste** ✅ · el stock sale de un **lote concreto** ✅ (no del mas antiguo ✅) · el **numero es
      del v2** ✅ (`nextval` ✅, atomico ✅) · y la **ficha del producto en el destino nace copiando la del
      origen** ✅ (sin ella el stock que llega seria invisible ✅).

- [x] **F3-37** **El BACKOFFICE DE LAS COTIZACIONES: la cotizacion se ve, se consulta y sale de la tienda.**
  Dep: F3-31
    - **F3-37 (PR #240, fusionada)**: **lista** con filtros ✅ y **ficha** ✅ (lineas, totales, impuestos,
      caducidad y si se vendio ✅) · el **PDF sale** por la misma cola del comprobante ✅ (no un segundo
      sistema ✅) · la **emitida no se cambia** (`PUT`/`PATCH` -> 405 ✅; solo la cancelacion ✅) · **cada
      usuario solo ve su tienda** ✅ (404 ✅) · y el **E2E lo cubre** ✅. Ademas: **el arnés arrastro un
      defecto real** (la caducidad memorizaba el dia de la tienda y el enrutador guarda el controlador: un
      verde que no es verde ✅) y **el E2E arrastro un bug de interfaz** (el `Link` de Inertia intercepta el
      clic del papel ✅).

# Tasks: Fase 0 — Fundaciones

> Contrato: `openspec/config.yaml → rules.tasks` (agrupar por fase · numeración jerárquica · cada tarea en una sesión · el test va junto a la implementación).
> Entrada: `openspec/changes/fase0-fundaciones/proposal.md` (S1–S10) · `specs/*/spec.md` (44 requisitos) · `design.md` (878 líneas) · `research/evidence/` · `docs/adr/0001…0006-*.md`.
> TDD estricto (`strict_tdd: true`): cada `-T` se escribe **primero en rojo**, luego la implementación lo pone en verde. Runner: `./vendor/bin/pest` sobre PostgreSQL 17 (`pos_moderno_v2_test`). Precondición: `npm ci && npm run build` ⇒ `public/build/manifest.json` debe existir.
> Convención de ids: `0.F.N` = implementación · `0.F.N-T` = test gemelo (id propio, con el nombre del test y la regla que fija).
> Rutas marcadas `(read-only)` son referencia: **no** se editan.

## Review Workload Forecast

| Field | Value |
|---|---|
| Estimated changed lines | **~8.735** (rango 7.300–9.200) — **recalculado**; el forecast inicial de ~6.740 estaba descalibrado (§"Por qué cambió el forecast") |
| 400-line budget risk | **High** |
| Chained PRs recommended | **Yes** |
| Suggested split | **16 PRs** encadenados (`stacked-to-main`); el corte fino de las 6 unidades que exceden 800 está en §Cadena de entrega |
| Delivery strategy | `ask-on-risk` → **resuelto: work units encadenadas** |
| Chain strategy | **`stacked-to-main`** (decidido 2026-10-31) |
500 líneas** (preflight del mantenedor; override del default de 400 de la skill `chained-pr`) |
| Unidades que exceden 800 | **6 de 9** — U1 960 · U2 1.061 · U3 845 · U4 1.205 · U8 1.013 · U9 1.330 |

Decision needed before apply: No
Chained PRs recommended: Yes
Chain strategy: stacked-to-main
400-line budget risk: High

> **El cambio es ~11× el presupuesto de revisión.** No es un PR: son work units encadenadas. El mantenedor decidió estrategia **`stacked-to-main`** y un 500 líneas por PR** (override explícito del default de 400 de la skill `chained-pr`). La medición real dean que **6 de las 9 unidades originales excedían 800**, así que la pasada honesta de slicing las parte en **16 PRs** (mínimo 12 si se aceptaran enteras las unidades frágiles U3/U5/U6/U7).

### Desglose de líneas estimadas

| Bloque | Contenido | Líneas |
|---|---|---|
| 27 migraciones | esquema destino: 109 tablas de negocio | ~1.380 |
| 6 seeders | perfil VE + CL/MX/CO/PA, taxonomías, tipos de asiento, mapa sync, saldos | ~405 |
| **66 modelos Eloquent** | casts exactos, relaciones, FKs (`tasks.md` nombra 65 + `User`) | **~2.220** |
| `app/Domain/**` | **~29 clases** · Tax (6) · Fiscal (8) · Inventory (3) · Accounting (1) · Checkout (2) + contratos/VO/enums | **~1.605** |
| Impresión + Sync | renderer ESC/POS, controller, jobs, adaptador v2 | ~700 |
| Config + CI | `config/database.php`, 3 configs, `.env.example`, workflow | ~120 |
| Suite Pest | **73 tareas `-T`** (una por tarea de implementación) + T1–T3 | **~2.875** |
| README + verificación ADR | arranque y trazabilidad | ~90 |
| **Total** | | **~8.735** |

### Por qué cambió el forecast

El forecast inicial de **~6.740** estaba descalibrado en tres bloques. Verificado con grep sobre el propio plan, no a ojo:

| Bloque | Estimado | Real | Causa |
|---|---|---|---|
| Modelos | ~980 | **~2.220** | El plan nombra **65 modelos + `User` = 66**, no "~28" |
| Tests | ~1.900 | **~2.875** | Hay **73 tareas `-T`** (una por tarea de implementación); los "51" de §E.5 son *nombres canónicos*, no ficheros |
| Dominio | ~1.100 | **~1.605** | Son **~29 clases**, no 20 (contratos, value objects y enums incluidos) |
| Modelos implícitos | — | **~390** | Series y documentos fiscales (U3), lotes y transferencias (U5), cuotas y cotizaciones (U6): exigidos por el diseño pero no enumerados en el plan |

Migraciones y seeders cuadraban. El desvío global es de **+30%**, y es la causa directa de que 6 de las 9 unidades originales superen las 800 líneas.

### Work Units medidas y corte final en 16 PRs

**Medición por unidad original** (una sola pasada honesta de slicing, como exige la skill `chained-pr`):

| Unit | Fase | Migr | Modelos | Dominio | Seeds | Tests | Cfg/Docs | TOTAL | Veredicto |
|---|---|---|---|---|---|---|---|---|---|
| 1 | 0.1 | 265 | 400 | 0 | 0 | 215 | 80 | **960** | excede 800 (+160) |
| 2 | 0.2 | 150 | 336 | 355 | 0 | 220 | 0 | **1.061** | excede 800 (+261) |
| 3 | 0.3 | 120 | 140 | 245 | 0 | 340 | 0 | **845** | excede 800 (+45, frágil) |
| 4 | 0.4 | 325 | 700 | 0 | 0 | 180 | 0 | **1.205** | excede 800 (+405) |
| 5 | 0.5 | 220 | 112 | 155 | 0 | 285 | 0 | **772** | dentro (margen 28, frágil) |
| 6 | 0.6 | 0 | 112 | 285 | 0 | 360 | 0 | **757** | dentro (margen 43, frágil) |
| 7 | 0.7 | 145 | 252 | 170 | 0 | 225 | 0 | **792** | dentro (margen 8, frágil) |
| 8 | 0.8 | 100 | 168 | 395 | 0 | 310 | 40 | **1.013** | excede 800 (+213) |
| 9 | 0.9 | 55 | 0 | 0 | 405 | 740 | 130 | **1.330** | excede 800 (+530) |
| | | | | | | | | **Total** | **~8.735** | 6 de 9 exceden 800 |

### Corte final: 18 PRs (`stacked-to-main`)

> **Estado real de la cadena** (actualizado 2026-10-31). La work unit "pais/fiscal a" resultó medir **1.004 líneas**, 204 por encima del techo, así que se **re-sliced** en dos: la work unit "pais/fiscal a" original pasó a ser **PR3 (M01)** y **PR4 (M02 + 7 modelos)**. De ahí 16 PRs pasan a **17**. El re-slice quedó registrado en el ledger con `sdd-attempt reset` y su motivo. La work unit "pais/fiscal c" resultó medir **1.052 líneas** de código y tests (**1.203** con los artefactos SDD), 252 por encima del techo: **no** se concede `size:exception` y se **parte** en dos — **PR5 (0.2.4 + 0.2.5: contrato del actor intermedio + value objects + enums genéricos)** y **PR6 (0.2.3 + 0.2.6 + 0.2.7: M03 + modelos `TaxCategory`/`TaxRate` + `TaxContext`)**. De ahí 17 PRs pasan a **18**. La work unit "numeracion a" resultó medir **874 líneas** (835 adiciones + 39 borrados), **74 por encima** del techo de 800: **tampoco** se concede `size:exception` y se **parte** en dos slices encadenados — **PR7 (3a-i: M21 + `fiscal_series`/`fiscal_document_reservations` + test de esquema + arnés de concurrencia, 362 líneas)** y **PR8 (3a-ii: `NumberSeries` + reserva atómica + T1–T3 + artefactos SDD, 512 líneas)**. **T1–T3 salen del PR9 (numeracion b) y entran en el PR8.** De ahí 18 PRs pasan a **19** y **quedan 11** (PR9–PR19).

| # | Rama | Work unit | Contenido | Líneas est. | GitHub | Estado |
|---|---|---|---|---|---|---|
| 1 | `feat/fase0-01-ciimientos-a` | 1a | M04-M07 + `composer.json` + `pgsql_b` + 3 interruptores + 8 modelos base | **1022** | PR #2 - issue #1 | **fusionado** `65b529d` |
| 2 | `feat/fase0-02-ciimientos-b` | 1b | M25-M26 + 6 modelos (i18n, outbox SMS, auditoria) | **491** | PR #4 - issue #3 | **fusionado** `a5e5100` |
| 3 | `feat/fase0-03-pais-fiscal-a` | 2a | M01 + `Country`/`Currency`/`NumberFormat` | **241** | PR #6 - issue #5 | **fusionado** `8b9c553` |
| 4 | `feat/fase0-04-pais-fiscal-b` | 2b | M02 + `fiscal_providers` + 7 modelos de perfil fiscal | **767** | PR #8 - issue #7 | **fusionado** `ba28322` |
| 5 | `feat/fase0-05-pais-fiscal-c` | 2c-a | contrato `ElectronicInvoiceProvider` + 9 value objects + 5 enums genericos | **773** | PR #10 - issue #9 | **fusionado** `adac1b6` |
| 6 | `feat/fase0-06-pais-fiscal-d` | 2c-b | M03 + `TaxCategory`/`TaxRate` + `TaxContext` + `FiscalProfile::taxContext()` | **559** | PR #12 - issue #11 | **fusionado** `efbf00d` |
| 7 | `feat/fase0-07-numeracion-a` | 3a-i | M21 + `fiscal_series`/`fiscal_document_reservations` + test de esquema + arnes | **362** | PR #14 - issue #13 | **fusionado** `88e912c` |
| 8 | `feat/fase0-08-numeracion-b` | 3a-ii | `NumberSeries` + reserva atomica + **T1-T3** + artefactos SDD | **512** | PR #17 - issue #16 | **fusionado** `89fa520` |
| 9 | `feat/fase0-09-numeracion-b` | 3b-i | M22 + `FiscalIssuanceService` + tests | **619** | PR #19 - issue #18 | **fusionado** `b7f0c56` |
| 10 | `feat/fase0-10-numeracion-c` | 3b-ii | `ControlNumberGenerator` + anulacion que consume el numero | **310** | PR #21 - issue #20 | **fusionado** `abb0b3b` |
| 11 | `feat/fase0-11-numeracion-d` | 3b-iii | notas de credito/debito + comprobante de retencion | **417** | PR #23 - issue #22 | **fusionado** `6baaa3c3` |
| 12 | `feat/fase0-12-numeracion-e` | 3b-iv | contingencia en papel + conciliacion D+1 + fix del escaner | **238** | PR #25 - issue #24 | **fusionado** `97cd355` |
| 13 | `feat/fase0-13-numeracion-f` | 3b-v | modelo de plantilla + render del comprobante | **513** | PR #27 - issue #26 | **fusionado** `9c5a467` |
| 14 | `feat/fase0-09-catalogo-a` | 4a-i | M08 + M09 (los doce bridges) + tests | **299** | PR #29 - issue #28 | **fusionado** `54a3d64` |
| 15 | `feat/fase0-10-catalogo-b` | 4a-ii | M10 (clientes y proveedores) + FKs diferidas | **158** | PR #31 - issue #30 | **fusionado** `69c1b70` |
| 16 | `feat/fase0-10-catalogo-b` | 4a-iii | los 13 modelos del catalogo, bridges y clientes | **737** | PR #33 - issue #32 | **fusionado** `01f115a` |
| 17 | `feat/fase0-11-catalogo-c` | 4a-iv | M11 ventas + M12 extractos + M13 compras | **336** | PR #35 - issue #34 | **fusionado** `8c1fafe` |
| 18 | `feat/fase0-12-catalogo-d` | 4a-v | los 13 modelos de venta, compra y extractos | **669** | PR #37 - issue #36 | **fusionado** `4c2fbd0` |
| 19 | `feat/fase0-13-stock-lotes` | 5-i | M14 + `StockInvariant` + tests | **268** | PR #39 - issue #38 | **fusionado** `908a3b6` |
| 20 | `feat/fase0-14-stock-lotes-b` | 5-ii | `LotConsumer` (FIFO + `SKIP LOCKED`) + `LotReturner` | **409** | PR #41 - issue #40 | **fusionado** `21ac229` |
| 21 | `feat/fase0-15-stock-lotes-c` | 5-iii | test de concurrencia del stock con dos sesiones | **151** | PR #43 - issue #42 | **fusionado** `b43ca60` |
| 22 | `feat/fase0-16-stock-lotes-d` | 5-iv | M15 + M17 + el servicio sin lote (0.5.7) | **331** | PR #45 - issue #44 | **fusionado** `1fd23d0` |
| 23 | `feat/fase0-17-stock-lotes-e` | 5-v | el servicio sin lote + la transferencia con una sola cabecera | **224** | PR #47 - issue #46 | **fusionado** `5e53603` |
| 24 | `feat/fase0-18-impuestos` | 6-i | `TaxCalculator` puro + sus value objects + el test del motor | **360** | PR #49 - issue #48 | **fusionado** `4e773c9` |
| 25 | `feat/fase0-24-contabilidad-i` | 7-i | M18 (el libro contable) + M19 (gastos) + `LedgerWriter` + los 3 modelos del asiento | **896** | PR #51 - issue #50 | **fusionado** `d23afef` |
| 26 | `feat/fase0-25-impuestos-b` | 6-ii | el `CheckoutService`: el checkout de dos transacciones + M30 + el resolutor de tasa | **1470** | PR #53 - issue #52 | **fusionado** `44e4740` |
| 27 | `feat/fase0-26-t2-fiscal` | 6-iii | el T2 fiscal (M31 + `FiscalIssuanceCoordinator`) y el reintento que reutiliza la reserva | **1871** | PR #55 - issue #54 | **fusionado** `23092ff` |
| 28 | `feat/fase0-27-caja` | 7-ii-a | M20 + M28 + M32 (caja e ingresos) + los 7 modelos contables | **1136** | PR #57 - issue #56 | **fusionado** `e25d6a1` |
| 29 | `feat/fase0-27-caja-b` | 7-ii-b | el `CashRegisterService` (caja por fecha de negocio) + el comando `ops:check-opening-balances` | **914** | PR #59 - issue #58 | **fusionado** `7e74686` |
| 30 | `feat/fase0-28-bridges` | 7-iii | los seis bridges y `FiscalDocument` como modelo + los trece nombres canonicos | **1155** | PR #61 - issue #60 | **fusionado** `7e64428` |
| 31 | `feat/fase0-29-impresion` | 8-i | M23 (el esquema de impresion) + los 4 modelos + el `EscposRenderer` + el congelado del payload | **1364** | PR #63 - issue #62 | **fusionado** `70c0ea5` |
| 32 | `feat/fase0-30-impresion-endpoints` | 8-ii | los cinco endpoints del agente LAN + la maquina de estados de `print_jobs` + la reimpresion + el corte de papel | **1652** | PR #65 - issue #64 | **fusionado** `26ee98d` |
| 33 | `feat/fase0-31-secreto-registro` | 8-iii | el secreto de registro por tienda: el registro del agente deja de ser publico | **467** | PR #67 - issue #66 | **fusionado** `530db45` |
| 34 | `feat/fase0-33-sync-verificador` | 8-iv-a | M24 + el verificador del contrato v2 + los tres rechazos de transporte | **1918** | PR #69 - issue #68 | **fusionado** `97fce21` |
| 35 | `feat/fase0-34-sync-traductor` | 8-iv-b | el `LegacyStatementTranslator`: el reescritor ligero de identificadores contra el mapa | **1259** | PR #71 - issue #70 | **fusionado** `20f4915` |
| 36 | `feat/fase0-35-iva-retenido-credito` | 6-iv | el IVA retenido como documento propio + el saldo del cliente derivado + la cuota con interes simple en el servidor | **1185** | PR #73 - issue #72 | **fusionado** `d236777` |
| 37 | `feat/fase0-36-transferencias` | 6-v | la transferencia: el stock sale del lote origen y entra en el destino, con una sola cabecera | **857** | PR #75 - issue #74 | **fusionado** `9b0368a` |
| 38 | `feat/fase0-38-sync-aplicador` | 8-iv-c | el `LegacyBatchApplier` (un lote en una transaccion, idempotente por `sync_batches`) + el job de reintento | **1118** | PR #77 - issue #76 | **fusionado** `3c002de` |
| 39 | `feat/fase0-39-seeders` | 9-i-a | M28 (los indices que faltaban) + el mapa de traduccion sembrado + el catalogo de tipos de asiento | **1163** | PR #79 - issue #78 | **fusionado** `16e3b44` |
| 40 | `feat/fase0-40-perfil-ve` | 9-i-b | el perfil venezolano con evidencia trazable + los cuatro seeders que faltaban | **1876** | PR #81 - issue #80 | **fusionado** `78c6b5a` |
| 41 | `feat/fase0-41-suite-meta` | 9-ii | el test anti-pais + el arnes de concurrencia + el barrido de los 44 nombres canonicos + los meta-tests | **2510** | PR #83 - issue #82 | **fusionado** `96b4789` |
| 42 | `feat/fase0-42-ci-gate` | 9-iii | 0.9.8: el gate de calidad del CI, con la precondicion del manifiesto | **72** | PR #85 - issue #84 | **fusionado** `9003a9d` |
| 43 | `feat/fase0-43-cosatura` | 10 | la costura: el comando `ops:smoke-sale` y las paginas de ventas | **2220** | PR #87 - issue #86 | **fusionado** `bb6e476` |
| 44 | `feat/fase1-01-caja-backend` | 1.1 | el backend de la caja: catalogo, busqueda y el cobro que escribe la venta real | **2416** | PR #92 - issue #91 | **fusionado** `4d9b127` |
| 45 | `feat/fase1-02-caja-ui` | 1.2 | la pantalla touch de la caja: catalogo, carrito, teclado numerico, presupuesto y cobro | **2101** | PR #94 - issue #93 | **fusionado** `c34f5ec` |
| 46 | `feat/fase1-03-catalogo` | 1.3 | el catalogo: productos, precios por tienda, la categoria fiscal que manda y el stock que no se edita | **2876** | PR #96 - issue #95 | **fusionado** `e70433c` |
| 47 | `feat/fase1-04-credito-backend` | 1.4 | el libro del cliente, la ficha con su extracto, los cobros y el cobro a credito en la caja | **4670** | PR #98 - issue #97 | **fusionado** `5746e96` |
| 48 | `feat/fase1-05-caja-dia` | 1.5 | la caja del dia (apertura, cierre y arqueo), el reporte de stock bajo y el reparto contable entre efectivo y clientes | **3962** | PR #100 - issue #99 | **fusionado** `3652467` |
| 49 | `feat/fase1-06-reglas-cobro` | 1.6 | las cuatro reglas del cobro: el estado sobre lo aplicado, el cobro completo sin cliente, el limite que bloquea y el desglose de la caja | **1212** | PR #102 - issue #101 | **fusionado** `c6fef85` |
| 50 | `feat/fase1-07-t2-checkout` | 1.7 | el T2 fiscal conectado al checkout: el proveedor resuelto, el fallo que no pierde la venta y el control unico por venta | **3206** | PR #104 - issue #103 | **fusionado** `c69a05e` |
| 51 | `feat/fase1-08-comprobante-fiscal` | 1.8 | el documento fiscal con sus partes y sus lineas, el comprobante con endpoint y el puente al ticket, y el estado fiscal visible | **3225** | PR #106 - issue #105 | **fusionado** `c174dac` |
| 52 | `feat/fase1-09-catalogo-demo` | 1.9 | el catalogo de demostracion sembrado: categorias, marcas, unidades, cajas, productos, lotes reales y un cliente | **1563** | PR #108 - issue #107 | **fusionado** `db0c746` |
| 53 | `feat/fase1-10-plan-cuentas` | 1.10 | el plan de cuentas por tienda: el catalogo de cuentas, el vinculo con el rol y la invariante del tipo | **2032** | PR #110 - issue #109 | **fusionado** `8eebff2` |
| 54 | `feat/fase1-11-alta-cuentas` | 1.11 | el catalogo de cuentas mantenible desde la aplicacion, y la coherencia de una cuenta apagada con el plan | **1767** | PR #112 - issue #111 | **fusionado** `d9d6047` |
| 55 | `feat/fase1-13-series-tienda` | 1.13 | la tienda resuelve su perfil fiscal (declarado, o vigente de su pais) y no su pais por casualidad | **1084** | PR #114 - issue #113 | **fusionado** `3c0ebad` |
| 56 | `feat/fase1-12-applied-detalle` | 1.12 | el detalle de venta con lo aplicado de cada pago: lo recibido, lo aplicado y el cambio | **1084** | PR #116 - issue #115 | **fusionado** `a0caed2` |
| 57 | `feat/fase2-01-permisos` | F2-01 | los permisos y los roles aplicados: el catalogo cerrado, la matriz de roles y el permiso por ruta | **3931** | PR #118 - issue #117 | **fusionado** `9ee2533` |
| 58 | `feat/fase2-02-tokens-perfil` | F2-02 | los tokens que faltaban del perfil (la providencia y el consumidor final) y la inscripcion fiscal del emisor | **665** | PR #121 - issue #120 | **fusionado** `eaff1c0` |
| 59 | `feat/fase2-03-credenciales` | F2-03 | las credenciales del proveedor fiscal, resueltas del entorno con un prefijo declarado | **567** | PR #123 - issue #122 | **fusionado** `3d58fa1` |
| 60 | `feat/fase2-04-control-canal` | F2-04 | el numero de control se reserva solo cuando el emisor es tambien la imprenta | **587** | PR #125 - issue #124 | **fusionado** `bad7af5` |
| 61 | `feat/fase2-05-ticket-cableado` | F2-05 | el ticket se encola al cobrar, y el comprobante lleva el numero completo | **1137** | PR #127 - issue #126 | **fusionado** `9dd8bd8` |
| 62 | `feat/fase2-06-escritor-impresora` | F2-06 | el escritor directo: el servidor escribe los bytes congelados en la impresora de red o en la cola de Windows | **1751** | PR #129 - issue #128 | **fusionado** `c1d2638` |
| 40 | `feat/fase0-22-suite` | 9b | `NoCountryLiteralsTest` + tests canonicos | **550** | - - - | pendiente |
| 41 | `feat/fase0-23-ci-docs` | 9c | workflow CI + `README.md` + meta-tests | **340** | - - - | pendiente |

> **Solapamiento del 2026-11-02 (PR #14).** El work unit **3a-i** se abrió como PR #14
> (squash `88e912c`, issue #13 cerrado) e incluye además un `NumberSeries` propio. Al
> fusionar `main` sobre la rama de **3a-ii** ese `NumberSeries` **queda sustituido** por
> el de 3a-ii: la conexión se **inyecta** (`ConnectionInterface`), y sólo así T2 y T3
> pueden ejecutar la reserva sobre la **segunda sesión** (`pgsql_b`). La versión de 3a-i
> (método estático sobre `DB::`) no habría podido sostener T2. El diff de 3a-ii contra
> `main` muestra por tanto **sólo** `NumberSeries` + T1–T3 + artefactos SDD.

**Reglas operativas de la cadena** (verificadas en la práctica):

- Cada PR se abre contra `main` **después** de que el anterior esté fusionado; si no, su diff arrastra el anterior (la skill `chained-pr` lo llama *base bug*). La implementación se hace sobre la rama del PR previo y se **rebasa sobre `main` tras la fusión**.
- El ledger de intentos (`gentle-ai sdd-attempt`) exige: *merge before begin or after finish* — nunca rebasar con un intento abierto.
- Cada PR lleva su issue con `status:approved` y `Closes #N`, y **exactamente una** etiqueta `type:*`.
- El nombre de rama casa `^(feat|fix|chore|docs|style|refactor|perf|test|build|ci|revert)\/…`.

| PR | Rama | Unidad | Contenido | Líneas | Test focalizado | Harness | Rollback |
|---|---|---|---|---|---|---|---|
| PR1 | `feature/fase0-01-ciimientos-a` | 1a | M04–M07 + `composer.json`/`composer.lock` + `config/database.php` (`pgsql_b`) + 3 configs + `.env.example` + 8 modelos (tienda/roles/permisos/settings) | 611 | `./vendor/bin/pest --filter="Store\|Role\|Setting"` | `migrate:fresh` sobre PostgreSQL 17 | Revertible; sin datos de producción |
| PR2 | `feature/fase0-02-ciimientos-b` | 1b | M25–M26 + 6 modelos (i18n/outbox/auditoría) | 388 | `./vendor/bin/pest --filter="AuditLog\|SmsMessage"` | `migrate:fresh` | Revertible |
| PR3 | `feature/fase0-03-pais-fiscal-a` | 2a | M01–M02 + 10 modelos país/perfil fiscal | 509 | `./vendor/bin/pest --filter="FiscalProfile\|Country"` | `migrate:fresh --seed` | Revertible |
| PR4 | `feature/fase0-04-pais-fiscal-b` | 2b | M03 + contrato + 8 value objects + 5 enums + `TaxContext` | 562 | `./vendor/bin/pest --filter="TaxContext"` | `tinker` → `TaxRate::where('evidence_status','pending_confirmation')` | Revertible; catálogo sembrado en PR15 |
| PR5 | `feature/fase0-05-numeracion-a` | 3a | M21 + series/reservas + `NumberSeries` + **T1–T3** | 874 | `./vendor/bin/pest tests/Feature/Fiscal` | script de integración con `pgsql` + `pgsql_b` | **NUNCA** borrar `fiscal_document_reservations`; rollback = apagar `fiscal.emission_enabled` |
| PR6 | `feature/fase0-06-numeracion-b` | 3b | M22 + `FiscalIssuanceService` + generator + render | 630 | `./vendor/bin/pest tests/Feature/Fiscal` | `psql -c "select next_number from fiscal_series"` | Ídem PR5; **el número nunca se renumera** |
| PR7 | `feature/fase0-07-catalogo-a` | 4a | M08–M10 + 12 modelos catálogo/bridge/clientes | 587 | `./vendor/bin/pest --filter="Product\|Customer"` | `migrate:fresh --seed` | Revertible |
| PR8 | `feature/fase0-08-catalogo-b` | 4b | M11–M13 + 13 modelos venta/compra | 626 | `./vendor/bin/pest --filter="Sale\|Purchase"` | `migrate:fresh --seed` | Revertible |
| PR9 | `feature/fase0-09-stock-lotes` | 5 | M14–M17 + `LotConsumer`, `LotReturner`, `StockInvariant` | 772 | `./vendor/bin/pest tests/Feature/Inventory` | `tinker` → venta FIFO sobre 2 lotes | Revertible; sin `status` mutable ⇒ nada que desincronizar |
| PR10 | `feature/fase0-10-impuestos-checkout` | 6 | `TaxCalculator` + T1 dominio + reintento T2 | 757 | `./vendor/bin/pest tests/Unit/Tax tests/Feature/Checkout` | `tinker` → `CheckoutService` con perfil VE | Revertible; `sales.status='fiscal_failed'` se reconcilia por reintento |
| PR11 | `feature/fase0-11-contabilidad-caja` | 7 | M18–M20 + `LedgerWriter` + `business_date` + saldos | 792 | `./vendor/bin/pest tests/Feature/Accounting` | `php artisan ops:check-opening-balances` (debe fallar sin saldos certificados) | Revertible |
| PR12 | `feature/fase0-12-impresion-lan` | 8a | M23 + 4 modelos + `EscposRenderer`/controller/job + routes | 565 | `./vendor/bin/pest tests/Feature/Print` | `POST /api/print-agents/register` | Interruptor `print.lan_agent_enabled` en `false` |
| PR13 | `feature/fase0-13-sync-legacy` | 8b | M24 + 2 modelos + 4 clases `Sync/Legacy` | 464 | `./vendor/bin/pest tests/Feature/Sync` | `GET /api/print-agents/jobs` con `curl` | Interruptor `sync.legacy_adapter_enabled` en `false` |
| PR14 | `feature/fase0-14-seed` | 9a | M27 + 6 seeders + `DatabaseSeeder` | 533 | `./vendor/bin/pest --filter="Seed"` | `migrate:fresh --seed` | Revertible; filas sembradas se truncan |
| PR15 | `feature/fase0-15-suite` | 9b | `NoCountryLiteralsTest` + 4 canónicos de 0.9.11 | 550 | `./vendor/bin/pest` | suite completa verde | Sin impacto en runtime |
| PR16 | `feature/fase0-16-ci-docs` | 9c | workflow CI + `README.md` + 7 meta-tests | 340 | `./vendor/bin/pest` | push a `main` con PostgreSQL 17 en CI | Sin impacto en runtime |

**PRs finales = 19** (16 en el corte original + 1 por el re-slice de la work unit "pais/fiscal a", que medía 1.004 líneas, + 1 por el re-slice de la work unit "pais/fiscal c", que medía 1.052 líneas, + 1 por el re-slice de la work unit "numeracion a", que medía 819 líneas). Mínimo **13** si se aceptaran enteras las unidades frágiles (U3 845, U5 772, U6 757, U7 792).

> La tabla anterior es la **medición original por work unit** (9 unidades). El corte en 18 PRs y el estado real de cada uno están en **§Cadena de entrega → Estado real de la cadena**.

### Diagrama de dependencias

```
PR1 ─┬─► PR2
     ├─► PR3 ─► PR4 ─► PR5 ─► PR6
     └─► PR7 ─► PR8 ─► PR9
          📍 = PR en curso
PR10 ─┬─► PR11
      ├─► PR12 ─┬─► PR13 ─► PR14
      │         │
      └─► PR15 ─► PR16
PR17 ─► PR18 ─► PR19
```

### Chain Context por PR

Reglas de la skill `chained-pr`: cada PR declara *inicio*, *fin*, *dependencias previas*, *trabajo posterior* y *fuera de alcance*; el diff debe mostrar **sólo** su unidad (si aparece ruido de la base, es un bug de base: se retargetea o se rebasa).

| PR | Inicio | Fin | Dependencias previas | Trabajo posterior | Fuera de alcance |
|---|---|---|---|---|---|
| PR1 | `composer.json` + `config/database.php` con `pgsql_b` | Tiendas, roles, permisos y settings tipados; sin blobs | — | PR2 (i18n/auditoría), PR3 (perfil fiscal) | Ventas, compras, POS |
| PR2 | M25–M26 aplicadas | i18n, outbox SMS y auditoría de negocio | PR1 | PR15 (suite completa) | Facturación fiscal |
| PR3 | País y perfil fiscal | Perfil, país, moneda y formato como datos | PR1 | PR4 (contratos fiscales) | Adaptadores por país |
| PR4 | Contrato fiscal | `TaxContext`, enums y value objects | PR3 | PR10 (`TaxCalculator` completo) | Cálculo de impuestos |
| PR5 | M21 aplicada | Series con reserva atómica + **T1–T3** | PR1 | PR6 (emisión) | Emisión del documento |
| PR6 | M22 aplicada | `FiscalIssuanceService` + generator + render | PR5, PR1 | PR10 (checkout con reserva) | Adaptador real de SENIAT |
| PR7 | M08–M10 aplicadas | Catálogo y clientes | PR1 | PR8 (ventas/compra) | Stock |
| PR8 | M11–M13 aplicadas | Esquema de ventas y compras | PR7 | PR9 (lotes) | Checkout |
| PR9 | M14–M17 aplicadas | FIFO con `SKIP LOCKED` y reposición al lote exacto | PR8 | PR10 (checkout) | Impresión |
| PR10 | Dominio de impuestos | `TaxCalculator` + checkout de dos transacciones | PR9, PR4, PR6 | PR11 (contabilidad) | Cuotas, tarjetas |
| PR11 | M18–M20 aplicadas | Libro contable y caja por fecha de negocio | PR10 | PR14 (seed de saldos) | Reportes |
| PR12 | M23 aplicada | Renderer ESC/POS y agente LAN | PR9 | PR13 (sync) | Sync legacy |
| PR13 | M24 aplicada | Adaptador del protocolo v2 | PR12 | PR16 (CI) | Emisión fiscal real |
| PR14 | M27 aplicada | Perfil VE + catálogos + saldos | PR11 | PR15 (suite) | Datos reales |
| PR15 | Suite presente | Tests canónicos y test anti-país | PR14 | PR16 | Cobertura E2E |
| PR16 | Todo lo anterior | CI en verde + `README` + meta-tests | PR15 | — | Fase 1 |

### Plan de verificación por PR

Cada PR se verifica **por separado** antes de fusionarse: `npm ci && npm run build` (precondición del manifiesto de Vite) · `vendor/bin/pint --test` · `npm run lint:check` · `npm run typecheck` · `./vendor/bin/pest` (suite focalizada de la tabla y suite completa) · el harness de runtime de la tabla · revisión del diff (sólo su unidad) · comprobación manual de la frontera de la tabla. El **rollback** es por PR según la columna correspondiente; el de la numeración fiscal es **apagar, nunca renumerar**.

**Base de la cadena** (`stacked-to-main`, la única estrategia en uso — no se mezclan): cada PR se abre contra `main` y se fusiona en orden. PR1 → `main`; PR2 → `main` (tras mergear PR1); y así sucesivamente.

---

## Fase 0.1 — Cimientos del proyecto y dominio base

- [x] **0.1.1** Dependencias de dominio: añadir `brick/math` (`BigDecimal`, D10 — decimal exacto en PHP puro, sin `ext-bcmath` ni `float`) y `mike42/escpos-php` (ADR-0005 — bytes ESC/POS en el servidor) a `composer.json`; regenerar `composer.lock`. Dep: —. Aceptación: `composer show brick/math mike42/escpos-php` resuelve y `composer install` no falla.
- [x] **0.1.1-T** Test: `test_las_dependencias_de_decimal_exacto_y_de_impresion_estan_instaladas` — regla que fija: *el importe se calcula con decimal exacto y el ESC/POS se genera en el servidor, no en el agente*.
- [x] **0.1.2** Segunda conexión de pruebas: añadir `pgsql_b` a `config/database.php` con los mismos parámetros que `pgsql` y `DB_DATABASE=pos_moderno_v2_test` (§E.1). Sin esta conexión T2/T3 no reproducen el bloqueo. Dep: 0.1.1. Aceptación: `DB::connection('pgsql_b')` abre contra la misma base que `pgsql`.
- [x] **0.1.2-T** Test: `test_la_segunda_conexion_pgsql_b_apunta_a_la_misma_base_de_pruebas` — regla que fija: *el bloqueo de fila se prueba con dos sesiones PostgreSQL distintas sobre la misma base*.
- [x] **0.1.3** Interruptores de módulo: crear `config/fiscal.php` (`emission_enabled`), `config/sync.php` (`legacy_adapter_enabled`), `config/print.php` (`lan_agent_enabled`), los tres en `false` por defecto, y declararlos en `.env.example`. Dep: —. Aceptación: `config('fiscal.emission_enabled') === false` y los tres son `false` en la config por defecto.
- [x] **0.1.3-T** Test: `test_los_interruptores_de_modulo_estan_apagados_por_defecto` — regla que fija: *ningún módulo emite, sincroniza ni imprime hasta ser validado y activado*.
- [x] **0.1.4** Migraciones **M04** `2026_11_01_000004_create_stores_table.php` (`stores` sin `preference` → `store_settings` tipada, `country_id` FK, `vat_reg_no` → `store_fiscal_registrations`) y **M05** `2026_11_01_000005_create_roles_permissions_tables.php` (`user_group.permission` (blob) → `permissions` + `role_permissions`; `shortcut_links.permission_slug` → FK; scopes por tienda). Dep: 0.1.1. Aceptación: `down()` en ambas; `stores` sin columna blob; `permissions` normalizada.
- [x] **0.1.4-T** Test: `test_las_tablas_de_tienda_y_de_permisos_no_guardan_blobs_php_serializados` — regla que fija: *la configuración por tienda y los permisos son filas, no blobs*.
- [x] **0.1.5** Migraciones **M06** `2026_11_01_000006_edit_users_table_add_user_settings.php` (edita `0001_01_01_000000_create_users_table.php`: `password` argon2id/bcrypt — el legacy guarda MD5—, se elimina `raw_password` y `preference` → `user_settings`, `group_id` → FK `roles.id`, `pass_reset_code`/`reset_code_time` → `password_reset_tokens`) y **M07** `2026_11_01_000007_create_settings_table.php` (ajustes globales tipados `key`/`value`/`type`, sustituyen el KV libre). Dep: 0.1.4. Aceptación: `migrate:fresh` en verde; `users.password` no es MD5; `users.raw_password` no existe.
- [x] **0.1.5-T** Test: `test_las_contrasenas_se_guardan_con_hash_y_las_preferencias_son_tablas_tipadas` — regla que fija: *la contraseña nunca se guarda en claro ni como MD5, y las preferencias no son un blob*.
- [x] **0.1.6** Migraciones **M25** `2026_11_01_000025_create_languages_and_messages_table.php` (`languages`, `language_translations`, `sms_messages` como outbox con `status`/`sent_at`, `message_templates`, `sms_providers` con `credential_env_prefix`) y **M26** `2026_11_01_000026_create_audit_logs_table.php` (auditoría de negocio, distinta de la fiscal append-only). Dep: 0.1.1. Aceptación: `sms_providers` no tiene columna de credencial en claro.
- [x] **0.1.6-T** Test: `test_las_credenciales_de_proveedor_se_guardan_como_referencia_de_entorno_y_no_en_claro` — regla que fija: *ninguna credencial de proveedor vive en la base de datos*.
- [x] **0.1.7** Modelos Eloquent base con casts exactos y relaciones con FK: `app/Models/Store.php`, `StoreSetting.php`, `StoreFiscalRegistration.php`, `Role.php`, `Permission.php`, `Setting.php`, `UserSetting.php`, `AuditLog.php`, `Language.php`, `LanguageTranslation.php`, `SmsMessage.php`, `SmsProvider.php`, `MessageTemplate.php`; modificar `app/Models/User.php` (hash, sin `raw_password`/`preference`, `group_id` → `roles`). Dep: 0.1.4–0.1.6. Aceptación: los importes se castean a `decimal:4`, el JSON a `array`, las fechas a `date`/`datetime`; cada FK declara su relación. · **PR1**: los 8 modelos base + `User`. · **PR2**: los 5 modelos de i18n/outbox (`Language`, `LanguageTranslation`, `SmsMessage`, `SmsProvider`, `MessageTemplate`) + `AuditLog`, cuyas tablas son M25–M26 ⇒ los **13 modelos existen** y la tarea queda cerrada.
- [x] **0.1.7-T** Test: `test_los_modelos_declaran_sus_casts_de_importes_y_de_json` — regla que fija: *un importe se lee como decimal exacto y un JSON como estructura, nunca como texto*.

---

## Fase 0.2 — Capa de país y fiscal

- [x] **0.2.1** Migración **M01** `2026_11_01_000001_create_countries_currencies_number_formats_table.php`: `countries`, `currencies` (`decimals` + separadores), `number_formats` (formato de número, de fecha y **formato del correlativo** `000-00000000`, P6). Dep: 0.1.4. Aceptación: `down()` presente; los formatos son **datos**, no constantes en código.
- [x] **0.2.1-T** Test: `test_el_formato_del_correlativo_es_un_dato_sembrado_y_no_una_constante_de_codigo` — regla que fija: *el formato de la numeración se cambia insertando una fila*.
- [x] **0.2.2** Migración **M02** `2026_11_01_000002_create_fiscal_profiles_table.php`: `fiscal_profiles` (`signer_model` ∈ `authority`/`psp`/`printer`/`legal_signature`, `requires_control_number`, `holes_allowed`, `tax_inclusive_default`, `rounding_rule`, `hash_algorithm`/`signature_scheme` **sin valor por defecto**), `fiscal_profile_document_types` (`tax_treatment`, `exemption_marker`, `requires_parent_reference`), `fiscal_profile_environments` (`role` ∈ `issuer`/`printer`, `provider_id`), `fiscal_profile_fields` (catálogo de claves del `jsonb`, **incluida `series_prefix_required_token` = `serie`** — C4), `fiscal_tax_schemes`, `fiscal_status_vocabularies` (nativo → genérico). Dep: 0.2.1. Aceptación: `fiscal_documents.status` será enum genérico y `native_status_code` guarda el código nativo; **no** hay columna `uuid`. · **PR3**: M02 incluye además `fiscal_providers` (decisión de esta unidad: el plan no le asignaba migración y `fiscal_profile_environments.provider_id` la referencia).
- [x] **0.2.2-T** Test: `test_la_referencia_de_verificacion_se_guarda_como_valor_y_esquema_y_no_como_columna_uuid` — regla que fija: *la referencia de cada país es un par valor + esquema*.
- [x] **0.2.3** Migración **M03** `2026_11_01_000003_create_tax_categories_and_rates_table.php`: `tax_categories` (5 categorías: `gravable`, `exento`, `no_gravado`, `exonerado`, `iva_retenido`, con `is_withholding`) y `tax_rates` (vigencia, `evidence_status`, `source_ref`, `rounding_rule`). Dep: 0.2.1. Aceptación: `products.tax_category_id` referencia la **categoría**, nunca un porcentaje. · **PR6**: `tax_rates` **sin** columna `method` (lo decide `fiscal_profiles.tax_inclusive_default`: una sola fuente de verdad) y los códigos de categoría son los del plan (`gravable`/`exento`/`no_gravado`/`exonerado`/`iva_retenido`), **no** el prefijo `iva_` de exploration §4.2 ⇒ **el seeder de PR16 debe sembrar estos códigos**.
- [x] **0.2.3-T** Test: `test_el_catalogo_de_categorias_distingue_las_cinco_categorias_de_iva` — regla que fija: *el producto apunta a una categoría fiscal, no a un porcentaje*.
- [x] **0.2.4** Contrato del actor intermedio: crear `app/Domain/Fiscal/Contracts/ElectronicInvoiceProvider.php` con `submit()` · `assignControl()` · `issue()` · `cancel()` · `queryStatus()` · `deliver()` y los value objects `FiscalDocumentDraft`, `SubmissionReceipt`, `ControlAssignment`, `FiscalDocumentData`, `CancellationReason`, `CancellationReceipt`, `ProviderStatus`, `DeliveryRecipient`, `DeliveryReceipt`. Dep: 0.2.2. Aceptación: `submit()` → `assignControl()` → `issue()` son **tres** pasos; `assignControl()` devuelve `?ControlAssignment` (canal portal no asigna control). · **PR5**: **nueve** value objects — el diseño §C.1 firma `cancel(): CancellationReceipt` y el plan enumeraba ocho.
- [x] **0.2.4-T** Test: `test_el_contrato_del_proveedor_separa_emitir_asignar_control_y_consolidar` — regla que fija: *el emisor no emite solo; hay un actor intermedio*.
- [x] **0.2.5** Enums genéricos del dominio fiscal en `app/Domain/Fiscal/Enums/`: `ProviderKind` (3), `SignerModel` (4), `EnvironmentRole` (2), `TaxMethod`, `RoundingRule`. **Sin ningún código de país.** Dep: 0.2.4. Aceptación: grep de `app/Domain/` sin `VE`, `USD`, `Bs`, `seniat`, `RIF`. · **PR5**: las constantes `FiscalProfile::SIGNER_MODELS`, `FiscalProfileEnvironment::ROLES` y `FiscalProvider::KINDS` se **sustituyen** por los enums, sin cambio de esquema: los enums aceptan exactamente los mismos valores, de modo que las filas ya sembradas siguen siendo válidas.
- [x] **0.2.5-T** Test: `test_los_enums_del_dominio_fiscal_no_contienen_ningun_codigo_de_pais` — regla que fija: *el dominio ramifica sobre enums genéricos leídos de filas, nunca sobre un país*.
- [x] **0.2.6** Modelos de la capa: `app/Models/Country.php`, `Currency.php`, `NumberFormat.php`, `FiscalProfile.php`, `FiscalProfileDocumentType.php`, `FiscalProfileEnvironment.php`, `FiscalProfileField.php`, `FiscalTaxScheme.php`, `FiscalStatusVocabulary.php`, `TaxCategory.php`, `TaxRate.php`, `FiscalProvider.php`. Dep: 0.2.1–0.2.3. Aceptación: casts de `evidence_status`/`source_ref`/`rounding_rule`; `TaxRate` expone su `evidence_status`. · **PR6**: **tarea COMPLETA** — los **12** modelos existen (`TaxCategory` y `TaxRate` llegan con M03).
- [x] **0.2.6-T** Test: `test_cada_tasa_sembrada_expone_su_estado_de_evidencia_y_su_fuente` — regla que fija: *un dato no verificado se marca como pendiente, no se afirma*. · **PR3 (parcial)**: `tests/Feature/Domain/ModelCastsTest.php` cubría los casts y las relaciones de los **10 modelos** de aquella work unit (`Country`, `Currency`, `NumberFormat`, `FiscalProfile`, `FiscalProfileDocumentType`, `FiscalProfileEnvironment`, `FiscalProfileField`, `FiscalTaxScheme`, `FiscalStatusVocabulary`, `FiscalProvider`). · **PR6**: el test pasa a ser **definitivo** con los **12** modelos (`TaxCategory` y `TaxRate` incluidos).
- [x] **0.2.7** `app/Domain/Tax/TaxContext.php`: contenedor de datos resueltos **antes** de la llamada (`roundingRule`, `taxInclusiveDefault`, `currencyDecimals`, `exemptionMarker`, `formalContributorPhrase`, `seriesPrefixRequiredToken`) — C4: el prefijo "serie" se **compara contra el valor leído**, nunca como literal. Dep: 0.2.5. Aceptación: el contexto se construye desde filas; no hay literales normativos en el dominio. · **PR6**: la construcción desde filas vive en `FiscalProfile::taxContext()` (el modelo lee el catálogo de claves); el `TaxContext` no depende de ningún modelo.
- [x] **0.2.7-T** Test: `test_el_prefijo_de_serie_se_toma_del_perfil_y_no_del_codigo` — regla que fija: *el token normativo obligatorio es un dato, no un literal del dominio*.

---

## Fase 0.3 — Numeración fiscal y documentos fiscales

- [x] **0.3.1** Migración **M21** `2026_11_01_000021_create_fiscal_series_table.php`: `fiscal_series` (`series_role` **canónico** ∈ `document`/`control`/`retention_receipt` — `series_kind` queda como alias documentado, **sin columna**—, `assigned_by` ∈ `issuer`/`authority`/`printer`/`psp`, `prefix`, `next_number`, `from_number`, `to_number`, `valid_from`, `valid_to`, `credential_ref`, `control_identifier`, `sequence_length`) + `fiscal_document_reservations` (`series_id`, `number`, `series_role`, `reserved_by`, `reserved_at`, `voided_at`). Dep: 0.2.2, 0.2.6. Aceptación: **no** existe columna `series_kind`; la serie de control guarda el rango de la imprenta (espejo local, C3). · **PR7**: la migración se **RENOMBRA** — el plan prometía `2026_11_01_000021_create_fiscal_providers_and_series_table.php`, pero `fiscal_providers` **ya existe** (la crea M02, PR4, ya fusionado en `main`): M21 **no la recrea** (sería un error de migración), sólo la referencia (`provider_id` → `fiscal_providers.id`). El nombre nuevo refleja ese alcance real.
- [x] **0.3.1-T** Test: `test_la_serie_se_distingue_por_rol_y_por_autoridad_y_no_por_un_alias_de_columna` — regla que fija: *hay dos numeraciones con autoridades distintas*.
- [x] **0.3.2** Migración **M22** `2026_11_01_000022_create_fiscal_documents_table.php`: `fiscal_documents` (`status` enum genérico, `native_status_code`, `authority_reference` + `authority_reference_scheme`, `qr_content`/`qr_url` **nullable**, `hash_algorithm`/`signature_scheme` parametrizados, `voided_at`), `fiscal_document_taxes` (multinivel: `line_id` **nullable** para el nodo de cabecera), `fiscal_document_parties` (`role`: emisor/receptor/tercero), `fiscal_document_links` (notas, RADIAN, anulación), `fiscal_document_events` (**append-only**: actor, instante, payload), `fiscal_document_control_assignments` (1:1 con el documento: `control_number`, `control_range_from`, `control_range_to`, `printer_id`, `printer_rif`), `fiscal_periodic_reports`, `fiscal_contingency_forms`. Dep: 0.3.1. Aceptación: el control tiene **una única sede** (no se duplica en `fiscal_documents`); `fiscal_document_events` sin `updated_at`/`deleted_at` y con permiso de escritura bloqueado. · **PR9**: la columna del identificativo fiscal de la imprenta se llama **`printer_tax_id`**, no `printer_rif`: el plan metia un literal de pais en el esquema, y el dominio —que escribe esa columna— no puede contenerlo (test anti-pais). El nombre generico lo impone el VO `ControlAssignment.printerTaxId`. La FK de `fiscal_document_events` a `users` y el trigger append-only se crean en la migracion.
- [x] **0.3.2-T** Test: `test_los_eventos_fiscales_son_append_only_y_no_admiten_borrado` — regla que fija: *toda acción de emisión, modificación o anulación queda auditada*. · **PR9**: el bloqueo es del **trigger** de PostgreSQL, no de la aplicacion: un `UPDATE` o un `DELETE` sobre la traza aborta con el mensaje `append-only`. La tabla tiene `created_at` pero ni `updated_at` ni `deleted_at`.
- [x] **0.3.3** `app/Domain/Fiscal/NumberSeries.php`: reserva atómica con `UPDATE fiscal_series SET next_number = next_number + 1 WHERE id = ? AND next_number <= to_number RETURNING next_number - 1` y su escritura en `fiscal_document_reservations` — **nunca** `rowCount()` ni lectura del último registro (el legacy usa `rowCount()` de un `SELECT` en `_inc/helper/invoice.php:95-109`). Dep: 0.3.1. Aceptación: el número reservado se devuelve **en la misma sentencia**; la reserva no usa `SKIP LOCKED` (a diferencia del FIFO) — espera y falla con timeout. · **PR7**: el `UPDATE … RETURNING` es literal; la traza se escribe con un `INSERT … SELECT` que copia el rol de la fila que la sentencia anterior bloqueó (ningún literal de rol en el dominio); la conexión se inyecta, que es lo que permite a T2/T3 usar la segunda sesión.
- [x] **0.3.3-T** Test: `test_la_reserva_devuelve_el_numero_reservado_en_la_misma_sentencia_que_toma_el_bloqueo` — regla que fija: *la reserva es atómica por construcción, no por lectura posterior*.
- [x] **0.3.4** `app/Domain/Fiscal/FiscalIssuanceService.php`: orquesta **T2** (`submit()` → `assignControl()` → `issue()`), persiste `fiscal_documents` + `_events` + `_control_assignments` en **una** transacción, valida la **invariante del control** (exactamente una asignación si `requires_control_number`, cero si no) **antes** de consolidar, y registra la **discrepancia de correspondencia** (C3) como evento. Dep: 0.3.2, 0.3.3. Aceptación: la llamada HTTP al proveedor ocurre **fuera** de la transacción de BD; un fallo deja `sales.status='fiscal_failed'` y **reutiliza** la reserva existente. · **PR9**: las **tres** llamadas al proveedor quedan fuera de la transaccion; la invariante se valida **antes** de pedir la consolidacion al actor (si el perfil exige un control que no llega, no se pide emitir nada), y la persistencia —documento, evento y asignacion— es **una** transaccion. La discrepancia (`control_no_requerido`) queda AUDITADA en el evento de emision y la asignacion NO se crea, de modo que la invariante "cero" se cumple.
- [x] **0.3.4-T** Test: `test_la_consolidacion_se_rechaza_si_el_control_no_corresponde_al_perfil` — regla que fija: *exactamente un número de control si el perfil lo exige*. · **PR9**: tres escenarios — el perfil exige control y no llega (se rechaza y **nada** queda persistido), el perfil no lo exige y llega (la discrepancia queda auditada y la asignacion no se crea) y el perfil lo exige y llega (se consolida con **exactamente una** asignacion, con su rango y su identificativo fiscal).
- [x] **0.3.5** Generador del Nº de Control: primera asignación = `control_identifier='00'` + secuencial `1`, `sequence_length` de hasta 8, y registro del **rango total** `control_range_from`/`control_range_to` en el documento. Dep: 0.3.4. Aceptación: el rango queda persistido y consultable por el documento.
- [x] **0.3.5-T** Test: `test_la_primera_asignacion_de_control_usa_identificador_00_y_secuencial_1` — regla que fija: *la primera asignación de control es `00` + `1`*.
- [x] **0.3.6** Render del comprobante (HTML/PDF) desde el **mismo modelo de plantilla** que el ESC/POS: denominación «Factura», fecha `DDMMAAAA`, hora `HH.MM.SS` con a.m/p.m, RIF y razón social de emisor y receptor (cédula o pasaporte para persona natural), base imponible e IVA **por alícuota**, valor total (en moneda extranjera, ambas cantidades + tipo de cambio), marcador `(E)`, «Contribuyentes Formales del IVA», tipografía ≥ 6 pt y emisor/nº de control ≥ 8 pt, y **mismo nº de documento y de control en todas las páginas**. Dep: 0.3.2. Aceptación: los tokens normativos se leen de `fiscal_profile_fields`, no del código.
- [x] **0.3.6-T** Test: `test_el_comprobante_renderiza_base_e_iva_por_alicuota_con_el_marcador_exento` — regla que fija: *el art. 8 es obligatorio*.
- [x] **0.3.7** Documentos derivados: notas de crédito y débito (mismo medio que el original, enunciado «Nota de Crédito»/«Nota de Débito», referencia a fecha, correlativo, nº de control y monto del original vía `fiscal_document_links`) y **comprobante de retención** como documento propio (`document_type='retention_receipt'`, `series_role='retention_receipt'`, numeración `AAAAMMSSSSSSSS` de 14 caracteres, período de imposición, base imponible, impuesto causado y monto retenido). Dep: 0.3.4. Aceptación: la retención **no** es una categoría de línea de un documento de venta.
- [x] **0.3.7-T** Test: `test_la_nota_referencia_fecha_correlativo_control_y_monto_del_original` — regla que fija: *el IVA retenido es crédito del comprador, con documento propio*.
- [x] **0.3.8** Anulación ynumerala: el documento anulado conserva `status='void'` + `voided_at`, la reserva queda marcada con `voided_at` y **el número NO se libera** (SNAT/2026/00093 arts. 8.2, 21, 27; SNAT/2024/000102 art. 34). El rollback de una transacción fallida **sí** devuelve el número. Dep: 0.3.4. Aceptación: tras anular el correlativo 42, la siguiente reserva devuelve 43.
- [x] **0.3.8-T** Test: `test_la_anulacion_consuma_el_correlativo_y_la_siguiente_reserva_devuelve_el_siguiente` — regla que fija: *el número consumido no se reutiliza jamás*.
- [x] **0.3.9** Contingencia en papel (`fiscal_contingency_forms`): los formatos en papel se usan **sólo** por contingencia, ante causales tasadas, y se mantienen en el establecimiento; al cesar la contingencia los documentos físicos se registran y se remiten **en PDF al día siguiente**. Dep: 0.3.2. Aceptación: existe la conciliación D+1 con la fecha de registro y el PDF remitido.
- [x] **0.3.9-T** Test: `test_el_papel_de_contingencia_se_concilia_en_pdf_al_dia_siguiente` — regla que fija: *el papel sólo es contingencia y se concilia a D+1*.
- [x] **0.3.10** **T1 — secuencia sin huecos**: 50 reservas consecutivas sobre la misma serie devuelven 50 correlativos consecutivos, sin huecos ni repeticiones, y la reserva queda registrada en `fiscal_document_reservations`. `tests/Feature/Fiscal/NumberReservationSequenceTest.php`, con el arnés de 0.9.5 (`DatabaseMigrations`, `TRUNCATE … RESTART IDENTITY CASCADE` en `afterEach`) y **sin `RefreshDatabase`**. Dep: 0.3.3, 0.9.5. Aceptación: los 50 números son consecutivos y ascendentes. · **PR7**: el arnés usa el trait `Tests\Concerns\WithoutWrappingTransaction` en vez de `DatabaseMigrations` — vacía la lista de conexiones que `RefreshDatabase` transacciona, con el **mismo** efecto buscado (filas commiteadas, visibles para `pgsql_b`) sin `migrate:fresh` por test.
- [x] **0.3.10-T** Test: `test_cincuenta_reservas_consecutivas_no_dejan_huecos_ni_repiten_numero` — regla que fija: *el correlativo es consecutivo y único; el número reservado nunca se duplica*.
- [x] **0.3.11** **T2 — bloqueo real**: la conexión A bloquea la serie con `SELECT … FOR UPDATE`; la conexión B intenta reservar con `SET LOCAL lock_timeout = '250ms'` **dentro** de su transacción y falla con `QueryException` cuyo `getCode() === '55P03'` y SQLSTATE `lock_not_available`; `next_number` **no cambia** y la espera está entre 250 ms y 3 s. `tests/Feature/Fiscal/NumberReservationLockTest.php`, con `DB::connection('pgsql_b')` como segunda sesión. Dep: 0.3.10, 0.1.2. Aceptación: la reserva fiscal **no** usa `SKIP LOCKED` — espera y falla con timeout. · **PR7**: PostgreSQL nombra la condición en lenguaje natural ("Lock not available"); el test afirma el SQLSTATE `55P03` y ese texto, no el identificador `lock_not_available`.
- [x] **0.3.11-T** Test: `test_la_reserva_bloqueada_falla_con_sqlstate_55p03_y_el_numero_no_avanza` — regla que fija: *el bloqueo de fila es real, no simulado*.
- [x] **0.3.12** **T3 — el rollback devuelve el número**: una reserva fallida dentro de una transacción que se revierte **devuelve** el número, y la devolución **se verifica desde la conexión B** (que no ve la transacción no commiteada). `tests/Feature/Fiscal/NumberReservationRollbackTest.php`. Dep: 0.3.11. Aceptación: tras el rollback, la siguiente reserva devuelve el mismo número que se había reservado, y la serie queda sin huecos.
- [x] **0.3.12-T** Test: `test_el_rollback_de_la_reserva_devuelve_el_numero_y_se_verifica_desde_la_segunda_conexion` — regla que fija: *una transacción fallida devuelve el número, pero una anulación no lo hace*.

---

## Fase 0.4 — Catálogo, clientes, compras y ventas (esquema)

- [x] **0.4.1** Migración **M08** `2026_11_01_000008_create_catalog_tables.php`: `products` (`tax_category_id` → FK), `product_images`, `categories`, `brands`, `boxes`, `units`, `pos_templates` (`template_content` `ucs2` → `text`/`jsonb`), `payment_methods` (`country_rules` `jsonb`). Dep: 0.2.3. Aceptación: `products` no apunta a un porcentaje de impuesto.
- [x] **0.4.1-T** Test: `test_el_producto_apunta_a_una_categoria_fiscal_y_no_a_un_porcentaje` — regla que fija: *el tratamiento fiscal del producto es una categoría*.
- [x] **0.4.2** Migración **M09** `2026_11_01_000009_create_bridge_tables.php`: los 12 bridges multi-tienda (`product_stores`, `customer_stores`, `supplier_stores`, `brand_stores`, `category_stores`, `box_stores`, `unit_stores`, `currency_stores`, `payment_method_stores`, `pos_template_stores`, `bank_account_stores`, `user_stores`) con FK real a `stores` + `status` + `sort_order`; `product_stores.purchase_price`/`sell_price` `float` → `numeric(25,4)`; `quantity_in_stock` cacheado; `bank_account_stores` **sin** `deposit`/`withdraw`/`transfer_*`; `user_stores` **sin** el `JOIN status=1` que en el legacy bloquea el alta en todas las tiendas. Dep: 0.4.1, 0.1.4. Aceptación: ningún `float`; ningún contador derivado en los bridges.
- [x] **0.4.2-T** Test: `test_los_bridges_de_tienda_no_guardan_contadores_derivados` — regla que fija: *los saldos se derivan, no se cuentan dos veces*.
- [x] **0.4.3** Migración **M10** `2026_11_01_000010_create_customers_suppliers_table.php`: `customers` (**sin** `credit_balance`, que duplica `customer_stores.balance`; `customer_country`/`customer_state` → FK; `gtin` → `tax_id`) y `suppliers`. Dep: 0.4.2. Aceptación: el saldo del cliente vive en un único sitio.
- [x] **0.4.3-T** Test: `test_el_saldo_del_cliente_no_esta_duplicado_en_dos_tablas` — regla que fija: *una sola fuente de verdad por dato*.
- [x] **0.4.4** Migración **M11** `2026_11_01_000011_create_sales_tables.php`: `sales` (renombra `selling_info`, con `status` para `fiscal_failed` y `fiscal_document_id`nullable), `sale_items` (renombra `selling_item`; separa `tax_rate_snapshot` de `tax_amount` — el legacy guardaba el % en `tax` y el importe en `item_tax`), `sale_totals` (renombra `selling_price`, con `rounding_adjustment`), `sale_payments` (`details` blob → `jsonb`), `sale_returns`, `sale_return_items`. Dep: 0.4.2. Aceptación: `sale_totals.rounding_adjustment` es `numeric(25,4)`.
- [x] **0.4.4-T** Test: `test_la_linea_de_venta_separa_el_porcentaje_congelado_del_importe_del_impuesto` — regla que fija: *el impuesto se persiste, no se recalcula*.
- [x] **0.4.5** Migración **M12** `2026_11_01_000012_create_customer_ledger_entries_table.php` (`customer_transactions` renombrado, `type` con valores canónicos, `reference_no`/`ref_invoice_id` → FK) y **M13** `2026_11_01_000013_create_purchases_tables.php` (`purchases`, `purchase_items` — se elimina `tax_method`, lo decide `fiscal_profiles.tax_inclusive_default`—, `purchase_totals`, `purchase_payments` con `invoice_id` → FK, `purchase_returns`, `purchase_return_items`). Dep: 0.4.4. Aceptación: `purchase_items` **no** tiene `tax_method`.
- [x] **0.4.5-T** Test: `test_el_metodo_de_impuesto_de_la_compra_lo_decide_el_perfil_fiscal_y_no_la_linea` — regla que fija: *el motor fiscal es dato*.
- [x] **0.4.6** Modelos del bloque: `app/Models/Product.php`, `ProductStore.php`, `Category.php`, `Brand.php`, `Box.php`, `Unit.php`, `PosTemplate.php`, `PaymentMethod.php`, `Customer.php`, `CustomerStore.php`, `Supplier.php`, `SupplierStore.php`, `Sale.php`, `SaleItem.php`, `SaleTotal.php`, `SalePayment.php`, `SaleReturn.php`, `SaleReturnItem.php`, `CustomerLedgerEntry.php`, `Purchase.php`, `PurchaseItem.php`, `PurchaseTotal.php`, `PurchasePayment.php`, `PurchaseReturn.php`, `PurchaseReturnItem.php`. Dep: 0.4.1–0.4.5. Aceptación: casts `decimal:4` en importes, `array` en JSON, `date` en fechas de negocio; relaciones FK declaradas.
- [x] **0.4.6-T** Test: `test_los_modelos_de_venta_y_compra_no_usan_float_para_importes` — regla que fija: *todo importe es `numeric(25,4)`*.

---

## Fase 0.5 — Stock por lotes y soporte transaccional

- [x] **0.5.1** Migración **M14** `2026_11_01_000014_create_inventory_lots_tables.php`: `inventory_lots` (**sin** columna `status` mutable; `available` como `GENERATED ALWAYS AS (quantity_received - quantity_consumed + quantity_returned) STORED`; `purchase_item_id` 1:1), `sale_item_lot_consumptions` (`sale_item_id`, `lot_id`, `quantity`, `unit_cost`), `transfers` (**1** cabecera por transferencia, no N como en el legacy), `transfer_items` (`unit_cost`, `source_lot_id`). Dep: 0.4.4, 0.4.5. Aceptación: `available` es GENERATED (no se puede desincronizar); no existe `status` en `inventory_lots`.
- [x] **0.5.1-T** Test: `test_la_disponibilidad_del_lote_es_la_aritmetica_recibido_menos_consumido_mas_devuelto` — regla que fija: *el estado del lote se deriva, no se codifica*.
- [x] **0.5.2** Migraciones **M15** `2026_11_01_000015_create_installments_giftcards_held_orders_table.php` (`installment_plans.interest_percentage` `int` → `numeric(25,4)`; `gift_cards.created_by` → FK `users.id`; `holding_*` → `held_orders` + `_items` + `_totals`: el pedido en espera del POS **no** es un pedido comercial) y **M16** `2026_11_01_000016_create_loans_table.php` (`loans.loan_from` → FK; `payable` calculado en servidor; se corrige `lloan_id` → `loan_id`; `loan_payments`). Dep: 0.4.2. Aceptación: `loan_from` es FK, no texto libre; `payable` no se almacena desnormalizado.
- [x] **0.5.2-T** Test: `test_el_payable_del_prestamo_se_calcula_en_el_servidor_y_no_se_guarda_desnormalizado` — regla que fija: *los importes derivados se calculan, no se duplican*.
- [x] **0.5.3** Migración **M17** `2026_11_01_000017_create_quotations_and_orders_table.php`: división de `quotation_*` por `is_order` (0 → `quotations` + `_items` + `_totals`; 1 → `orders` + `_items` + `_totals`). Dep: 0.4.2. Aceptación: cotización y pedido son entidades distintas.
- [x] **0.5.3-T** Test: `test_una_cotizacion_y_un_pedido_son_entidades_distintas` — regla que fija: *el pedido en espera del POS no es un pedido comercial*.
- [x] **0.5.4** `app/Domain/Inventory/LotConsumer.php`: consumo FIFO con `ORDER BY received_at ASC, id ASC` + `FOR UPDATE SKIP LOCKED`, multi-lote, y traza por lote en `sale_item_lot_consumptions`. Cierra el defecto **H1** del legacy: el `UPDATE purchase_item … WHERE store_id AND item_id AND status` **sin `id`** (`_inc/model/invoice.php:262-263`) contabiliza el consumo en **todos** los lotes activos. Dep: 0.5.1. Aceptación: el criterio de selección es determinista; el `SKIP LOCKED` distingue "lote bloqueado" de "no hay stock" en el mensaje de error.
- [x] **0.5.4-T** Test: `test_el_consumo_toma_el_lote_mas_antiguo_y_registra_un_consumo_por_lote` — regla que fija: *el FIFO ordena por antigüedad y por id*.
- [x] **0.5.5** `app/Domain/Inventory/LotReturner.php`: la devolución repone **el lote exacto** del que salió la línea, leyendo `sale_item_lot_consumptions`; **no** repone el lote más antiguo disponible ni crea un lote nuevo. Dep: 0.5.4. Aceptación: la reposición se hace por `lot_id` de la traza.
- [x] **0.5.5-T** Test: `test_la_devolucion_repone_el_lote_exacto_del_que_salio_la_linea` — regla que fija: *la devolución repone el lote exacto*.
- [x] **0.5.6** `app/Domain/Inventory/StockInvariant.php`: comprobación permanente de `product_stores.quantity_in_stock == SUM(inventory_lots.available)` del producto en la tienda, y actualización del caché en la misma transacción del consumo. Dep: 0.5.4. Aceptación: la invariante se puede ejecutar como aserción en cualquier test y en el job de reconciliación.
- [x] **0.5.6-T** Test: `test_el_stock_en_cache_iguala_la_suma_de_lotes_y_no_se_sobrevende_bajo_concurrencia` — regla que fija: *`quantity_in_stock` es igual a la suma de la disponibilidad de los lotes*.
- [x] **0.5.7** Servicio sin lote: un producto de tipo `service` no genera `inventory_lots`, no consume stock y no aparece en la traza de consumos; y la transferencia mueve el stock del lote origen al destino registrando **una sola** cabecera. Dep: 0.5.4, 0.5.3. Aceptación: la transferencia tiene 1 cabecera y `transfer_items.source_lot_id` apunta al lote de salida.
- [x] **0.5.7-T** Test: `test_un_producto_de_servicio_no_genera_lote_ni_consume_stock` — regla que fija: *sólo los productos con existencias consumen stock*.
- [x] **0.5.8** Test de concurrencia de stock: 5 unidades disponibles y dos ventas concurrentes de 4 con `SKIP LOCKED` ⇒ una sola consume y la otra recibe **error de stock insuficiente** (no sobreventa, no espera). Requiere `pgsql_b` (0.1.2). Dep: 0.5.4, 0.5.6. Aceptación: el test usa dos conexiones y `SET LOCAL lock_timeout`; no usa `RefreshDatabase`.
- [x] **0.5.8-T** Test: `test_dos_ventas_concurrentes_sobre_stock_limitado_no_se_sobrevenden` — regla que fija: *el total consumido nunca excede el stock disponible*.

---

## Fase 0.6 — Motor de impuestos, ventas y checkout

- [x] **0.6.1** `app/Domain/Tax/` (puro, sin I/O): `TaxCalculator` (`final readonly`, `Brick\Math\BigDecimal` con escala 6 en el cálculo y 4 en la persistencia), `TaxContext`, `TaxLineInput`, `TaxDocumentInput`, `TaxDocumentResult`. Perfiles, categorías y tasas se resuelven **antes** y se inyectan como datos (D9). Dep: 0.2.7, 0.1.1. Aceptación: sin BD, sin red, sin sistema de ficheros, sin locale y sin `now()` (la fecha va en la entrada).
- [x] **0.6.1-T** Test: `test_el_motor_de_impuestos_no_consulta_la_base_de_datos_ni_la_red` — regla que fija: *un motor que no puede leer el país no puede ramificar por él*.
- [x] **0.6.2** Redondeo por línea con `rounding_rule` **dato** (`line` | `total`, `half-up` por defecto) y `roundingAdjustment` **visible**: `Σ líneas + roundingAdjustment = total redondeado`. La base es el precio **cobrado** (`net = unitPrice × quantity − lineDiscount`), no el de catálogo. Dep: 0.6.1. Aceptación: el ajuste se persiste en `sale_totals.rounding_adjustment`.
- [x] **0.6.2-T** Test: `test_la_suma_de_lineas_mas_el_ajuste_de_redondeo_iguala_el_total_redondeado` — regla que fija: *el ajuste de redondeo es visible en el total*.
- [x] **0.6.3** Snapshots congelados: el documento persiste `tax_rate_snapshot`, `tax_category_id`, `tax_rate_id` y `evidence_status` **por línea y por cabecera**; un cambio posterior de la tasa vigente **no** altera un documento emitido. Dep: 0.6.1, 0.4.4. Aceptación: el estado de evidencia viaja congelado al documento.
- [x] **0.6.3-T** Test: `test_un_documento_emitido_conserva_la_tasa_la_categoria_y_el_estado_de_evidencia_congelados` — regla que fija: *el impuesto se persiste, no se recalcula*.
- [x] **0.6.4** IVA retenido como **documento propio** (`document_type='retention_receipt'`, numeración de 14 caracteres, período de imposición, referencia al documento de origen, base imponible, impuesto causado y monto retenido); el motor lo marca `tax_type='withholding'` y **no** lo mezcla con el impuesto trasladado. Dep: 0.3.7, 0.6.1. Aceptación: `fiscal_document_taxes.line_id` nullable ⇒ cabecera (`line_id IS NULL`) y línea.
- [x] **0.6.4-T** Test: `test_el_iva_retenido_se_emite_como_documento_propio_y_no_como_linea_de_la_venta` — regla que fija: *el IVA retenido es crédito del comprador, con documento propio*.
- [x] **0.6.5** `app/Domain/Checkout/CheckoutService.php` — **T1 dominio**, una única transacción: reserva del nº de documento y del nº de control (`NumberSeries`), consumo FIFO, `TaxCalculator`, `sales`/`sale_items`/`sale_totals`/`sale_payments`, asientos contables y pago. Dep: 0.3.3, 0.5.4, 0.6.2, 0.7.4. Aceptación: si la segunda reserva (control) falla, **el nº de documento también vuelve** (`ROLLBACK`); ningún número se quema.
- [x] **0.6.5-T** Test: `test_un_fallo_intermedio_no_deja_cabecera_ni_cambio_de_stock_persistidos` — regla que fija: *toda escritura es una unidad atómica con bloqueo de fila*.
- [x] **0.6.6** **T2 fiscal** y reintento (C5): la llamada HTTP al proveedor (`submit` → `assignControl`) ocurre **fuera** de la transacción de BD; si falla, la venta queda `sales.status='fiscal_failed'` y el reintento **reutiliza la misma reserva** (`fiscal_document_reservations`), sin quemar números nuevos. Dep: 0.3.4, 0.6.5. Aceptación: ningún número se libera tras un fallo de emisión (el número puede haberse publicado).
- [x] **0.6.6-T** Test: `test_un_reintento_de_emision_reutiliza_la_reserva_y_no_quema_numeros_nuevos` — regla que fija: *el número reservado no se libera ni se duplica por un fallo de emisión*.
- [x] **0.6.7** Dominio de crédito, cuotas y transferencias: saldo del cliente derivado de `customer_ledger_entries` (un cobro reduce deuda), cuota con interés simple sobre el `payable` calculada en servidor y repartida entre `installment_schedules`, y transferencia con 1 cabecera. Dep: 0.5.2, 0.4.5. Aceptación: el saldo nunca se almacena desnormalizado.
- [x] **0.6.7-T** Test: `test_un_cobro_reduce_la_deuda_del_cliente_y_el_saldo_se_deriva_de_sus_movimientos` — regla que fija: *el saldo del cliente se deriva de sus movimientos*.
- [x] **0.6.8** Test de la cuota: interés simple sobre el `payable`, calculado en el servidor y repartido entre las cuotas. Dep: 0.6.7. Aceptación: la suma de las cuotas reproduce el total con el redondeo declarado.
- [x] **0.6.8-T** Test: `test_la_cuota_se_calcula_en_el_servidor_con_interes_simple_sobre_el_payable_y_se_reparte_entre_cuotas` — regla que fija: *el interés se calcula en el servidor, no en la interfaz*.
- [x] **0.6.9** Test de transferencia: el stock sale del **lote origen** y entra en el destino, con **una sola** cabecera. Dep: 0.5.7. Aceptación: `transfer_items.source_lot_id` referencia el lote de salida.
- [x] **0.6.9-T** Test: `test_la_transferencia_mueve_el_stock_desde_el_lote_origen_y_registra_una_sola_cabecera` — regla que fija: *una transferencia es un movimiento, no N cabeceras*.

---

## Fase 0.7 — Contabilidad y caja

- [x] **0.7.1** Migración **M18** `2026_11_01_000018_create_ledger_tables.php`: `ledger_entry_types` (catálogo sembrado que sustituye los **21 flags** de `income_sources`/`expense_categorys`), `ledger_entries` (`entry_type` explícito; absorbe `bank_transaction_info`/`_price`; `bank_transaction_price` 1:1 se disuelve en `ledger_entries.amount`) y `ledger_lines` (asientos por cuenta, permite reparar un movimiento entre varias cuentas). Dep: 0.4.4, 0.4.5. Aceptación: **ninguna** tabla de catálogo expone banderas booleanas contables.
- [x] **0.7.1-T** Test: `test_cada_movimiento_contable_tiene_un_unico_entry_type_y_ninguna_bandera_dispersa` — regla que fija: *un movimiento contable tiene un tipo, no once banderas*.
- [x] **0.7.2** Migración **M19** `2026_11_01_000019_create_expenses_cash_registers_opening_balances_table.php`: `expenses` (**fuente de verdad del gasto**), `expense_categories` (se eliminan los 10 flags contables; `is_hide` → `is_active`, que es UI), `income_sources` (se eliminan los 11 flags contables), `cash_registers` (apertura/cierre por tienda con **`business_date`** — el legacy filtra por `DAY()/MONTH()/YEAR()`, trampa 62) y `opening_balances` (`certified_at` + `certified_by`). Dep: 0.1.4. Aceptación: `cash_registers.business_date` es `date`; `opening_balances` exige `certified_at` y `certified_by` para el arranque.
- [x] **0.7.2-T** Test: `test_el_gasto_nace_en_expenses_y_el_movimiento_bancario_no_lo_inventa` (PENDIENTE: el nombre canonico no esta implementado; el test de 7-i cubre la regla con el nombre de 0.7.4-T) — regla que fija: *el gasto nace en `expenses`, no en el banco*.
- [x] **0.7.3** Migración **M20** `2026_11_01_000020_create_bank_accounts_table.php`: `bank_accounts` **sin** `total_deposit`/`total_withdraw`/`total_transfer_from_other`/`total_transfer_to_other` (derivados) y con `opening_balance` congelado. Dep: 0.7.2. Aceptación: los saldos de cuenta se derivan de `ledger_entries`.
- [x] **0.7.3-T** Test: `test_el_saldo_de_cuenta_se_deriva_de_los_asientos_y_no_de_un_contador_almacenado` — regla que fija: *los saldos de cuenta se derivan, no se cuentan dos veces*.
- [x] **0.7.4** `app/Domain/Accounting/LedgerWriter.php`: escribe `ledger_entries` (`entry_type` del catálogo sembrado) + `ledger_lines` en una sola transacción, y es el único pathway que genera el asiento de un gasto. Dep: 0.7.1. Aceptación: ningún asiento se crea sin `entry_type`.
- [x] **0.7.4-T** Test: `test_el_asiento_de_un_gasto_se_genera_desde_el_gasto_y_no_desde_el_movimiento_bancario` — regla que fija: *un gasto registrado sin movimiento bancario sigue siendo gasto*.
- [x] **0.7.5** Caja por fecha de negocio: `app/Domain/Accounting/CashRegisterService.php` abre/cierra caja por tienda con `business_date` y asocia cada movimiento al registro de caja de **su** fecha de negocio. Dep: 0.7.2. Aceptación: una operación registrada cerca del cambio de día queda en el registro correcto; **no** se filtra por día/mes/año calculados.
- [x] **0.7.5-T** Test: `test_el_movimiento_cerca_del_cambio_de_dia_queda_en_el_registro_de_caja_de_su_fecha_de_negocio` — regla que fija: *la caja se filtra por fecha de negocio, no por día/mes/año*.
- [x] **0.7.6** Comando `php artisan ops:check-opening-balances`: **bloquea el arranque operativo** si no hay saldos de apertura certificados (stock por tienda y producto; saldo y deuda por cliente y proveedor; saldo de caja por cuenta y tienda) con `certified_at` + `certified_by`. Dep: 0.7.2. Aceptación: el comando sale con código ≠ 0 y mensaje explícito mientras falte la certificación.
- [x] **0.7.6-T** Test: `test_el_arranque_operativo_queda_bloqueado_hasta_que_exista_un_saldo_certificado` — regla que fija: *sin saldos de apertura firmados no hay cifras defendibles*.
- [x] **0.7.7** Modelos contables: `app/Models/LedgerEntryType.php`, `LedgerEntry.php`, `LedgerLine.php`, `Expense.php`, `ExpenseCategory.php`, `IncomeSource.php`, `CashRegister.php`, `OpeningBalance.php`, `BankAccount.php`. Dep: 0.7.1–0.7.3. Aceptación: casts exactos; `entry_type` es FK al catálogo sembrado.
- [x] **0.7.7-T** Test: `test_el_tipo_de_asiento_se_toma_del_catalogo_y_no_de_un_literal` (PENDIENTE: el nombre canonico no esta implementado; el `LedgerWriter` ya consulta el catalogo, pero el test con este nombre no existe) — regla que fija: *la clasificación se consulta, no se desparrama en el código*.

---

## Fase 0.8 — Impresión LAN y sincronización legacy

- [x] **0.8.1** Migración **M23** `2026_11_01_000023_create_print_tables.php`: `printers`, `print_targets` (`transport` ∈ `browser`/`lan_agent`/`server_socket`, `printer_profile`, `char_per_line`, `charset`, `max_qr_payload_bytes`), `print_agents` (token **por agente**, sólo `token_hash`; `last_heartbeat_at`; umbral de desconexión **parametrizado**) y `print_jobs` (`payload` jsonb + `payload_bytes` bytea + `payload_sha256`, `reason`, `reprint_of_job_id`, `lease_expires_at`, `attempts`, `last_error`). Dep: 0.1.4, 0.3.2. Aceptación: **no** hay USB directo; el destino exige `tcp://host:9100` o impresora compartida de Windows.
- [x] **0.8.1-T** Test: `test_un_destino_usb_directo_se_rechaza_y_exige_tcp_9100_o_impresora_compartida` — regla que fija: *el USB directo se descarta por requisito de Zadig*.
- [x] **0.8.2** Migración **M24** `2026_11_01_000024_create_sync_tables.php`: `sync_batches` con `UNIQUE (client_id, payload_sha256)` y `legacy_translation_map` (`legacy_table`, `legacy_column`, `new_table`, `new_column`, `transform`), dirección **legacy → destino**, cubriendo las ~18 tablas del terminal. Dep: 0.1.4. Aceptación: el mapa es **dato**, no código; la restricción única de `sync_batches` existe.
- [x] **0.8.2-T** Test: `test_la_traduccion_resuelve_tabla_y_columnas_contra_el_mapa_sembrado` — regla que fija: *el mapa de traducción es dato auditable, no código*.
- [x] **0.8.3** `app/Print/EscposRenderer.php`: generación de los bytes ESC/POS **en el servidor** con `mike42/escpos-php`; `charset` CP850 por defecto (CP858 no es codificable en la librería); el límite de payload del QR lo impone el **servidor**; si el perfil no soporta QR, la generación **falla en el servidor** con error explícito (nunca un ticket mudo). El transporte `browser` renderiza HTML/PDF desde el **mismo modelo de plantilla**. Dep: 0.1.1, 0.8.1. Aceptación: el payload se congela en `print_jobs.payload_bytes` con su `payload_sha256`.
- [x] **0.8.3-T** Test: `test_un_qr_sobre_un_perfil_sin_soporte_falla_en_el_servidor_antes_de_enviarlo` — regla que fija: *el límite de payload del QR lo impone el servidor*.
- [x] **0.8.4** `app/Http/Controllers/PrintAgentController.php`: los 5 endpoints del contrato (§C.3) — `POST /api/print-agents/register`, `POST /api/print-agents/heartbeat`, `GET /api/print-agents/jobs` (long-poll ≤ 30 s), `POST /api/print-jobs/{id}/result`, `POST /api/print-agents/rotate`. Auth: `Authorization: Bearer <token>` + `X-Agent-Id`; el servidor **fuerza** la coincidencia del `agent_id` y **resuelve la tienda desde el `agent_id`**, nunca desde el cuerpo; la respuesta a un `result` repetido es **idempotente**. Dep: 0.8.1. Aceptación: un token de la tienda A no imprime en la tienda B.
- [x] **0.8.4-T** Test: `test_el_agente_trae_trabajos_desde_la_lan_privada_y_la_tienda_se_resuelve_desde_el_agent_id` — regla que fija: *el agente siempre inicia la conexión*.
- [x] **0.8.5** `app/Jobs/DispatchPrintJob.php` + máquina de estados de `print_jobs` (`queued` → `claimed` → `printing` → `printed`; `failed` reintentable desde la UI; `cancelled` terminal; `lease_expires_at` devuelve a `queued` con `attempts++`) y **reimpresión**: un trabajo nuevo con `reason='reprint'` y `reprint_of_job_id`, con **0** reservas nuevas y **0** modificación de `fiscal_documents`. Dep: 0.8.3, 0.8.4, 0.3.2. Aceptación: `fiscal_documents.status='issued'` es **independiente** de `print_jobs.status`.
- [x] **0.8.5-T** Test: `test_reimprimir_crea_un_trabajo_nuevo_sin_consumir_correlativo_ni_alterar_el_documento` — regla que fija: *reimprimir no es reemitir*.
- [x] **0.8.6** `app/Sync/Legacy/LegacySyncVerifier.php`: contrato de wire v2 **intacto** — mismas claves, mismo canonizado (`username \n action \n timestamp \n nonce \n sha256(data)`), misma firma `hash_hmac('sha256', …)`, mismo `SYNC_MAX_AGE`, mismo orden de verificación (cliente conocido → timestamp → `hash_equals` de la firma → **sólo después** consumo del nonce) y misma forma de respuesta; nonces en **Redis** (`SET NX EX`, D17). Dep: 0.8.2. Aceptación: una firma inválida **no** consume el nonce (así una petición no autenticada no quema nonces ajenos).
- [x] **0.8.6-T** Test: `test_un_lote_firmado_con_los_vectores_dorados_se_acepta_con_la_misma_respuesta` — regla que fija: *el contrato de wire no cambia*.
- [x] **0.8.7** `app/Sync/Legacy/LegacyStatementTranslator.php`: reescritor **ligero** de identificadores (sólo tablas y columnas, no un parser SQL completo) contra `legacy_translation_map`; des-escapeo de los valores que el legacy HTML-escapea **una sola vez, en la frontera**. Dep: 0.8.2. Aceptación: una forma no contemplada ⇒ **rechazo del lote entero**, nunca aplicación parcial.
- [x] **0.8.7-T** Test: `test_un_lote_con_una_operacion_no_reconocible_se_rechaza_entero_y_no_se_aplica_parcialmente` — regla que fija: *un lote es todo o nada*.
- [x] **0.8.8** `app/Sync/Legacy/LegacyBatchApplier.php` + `app/Jobs/ApplyLegacySyncBatch.php`: aplica el lote en **una** transacción, sólo `INSERT|UPDATE|DELETE`, **sin sentencias apiladas**; idempotencia por `sync_batches` (`UNIQUE (client_id, payload_sha256)`): un reenvío idéntico responde **éxito** sin reaplicar. Dep: 0.8.6, 0.8.7. Aceptación: el terminal que perdió la respuesta reenvía y **no** queda congelado en la ventana de corte.
- [x] **0.8.8-T** Test: `test_un_reenvio_identico_responde_exito_sin_aplicar_el_lote_dos_veces` — regla que fija: *el reenvío no viola la clave primaria ni duplica efectos*.
- [x] **0.8.9** Modelos de impresión y sync: `app/Models/Printer.php`, `PrintTarget.php`, `PrintAgent.php`, `PrintJob.php`, `SyncBatch.php`, `LegacyTranslationMap.php`. Dep: 0.8.1, 0.8.2. Aceptación: `PrintAgent` no guarda el token en claro, sólo `token_hash`.
- [x] **0.8.9-T** Test: `test_el_token_del_agente_se_guarda_solo_como_hash` — regla que fija: *una fuga de token acota a una sola caja*.

---

## Fase 0.9 — Seed, suite, CI y documentación

- [x] **0.9.1** Migración **M28** `2026_11_01_000028_add_domain_indexes_and_constraints.php`: índice parcial `inventory_lots (product_id, store_id, received_at, id) WHERE available > 0`; `CHECK (quantity_consumed >= 0)`, `CHECK (available >= 0)`; índices en **toda** columna de filtro y en **todo** `store_id`; FKs indexadas; y las **FKs tardías** que cierran el ciclo `sales ↔ fiscal_documents` (`fiscal_documents.sale_id` nullable → `sales.id`, `sales.fiscal_document_id` nullable → `fiscal_documents.id`), para no crear un ciclo de FKs entre M11 y M22. Dep: 0.3.2, 0.4.4. Aceptación: `migrate:fresh` en verde; ninguna FK sin índice.
- [x] **0.9.1-T** Test: `test_toda_llave_foranea_tiene_indice_y_los_lotes_disponibles_estan_indexados_parcialmente` — regla que fija: *toda relación tiene FK real e indexada*.
- [x] **0.9.2** Seeders: `database/seeders/FiscalProfileSeeder.php` (VE + CL/MX/CO/PA), `TaxonomySeeder.php`, `LedgerEntryTypeSeeder.php` (catálogo que sustituye los 21 flags), `LegacyTranslationMapSeeder.php` (~18 tablas del terminal), `OpeningBalancesSeeder.php`, `DemoStoreSeeder.php`; enganchar todos en `DatabaseSeeder.php`. Dep: 0.9.1. Aceptación: `php artisan migrate:fresh --seed` en verde sobre PostgreSQL 17.
- [x] **0.9.2-T** Test: `test_la_semilla_completa_el_esquema_y_los_catalogos_sin_banderas_contables` — regla que fija: *el esquema se entrega por migraciones y datos sembrados, no por scripts*.
- [x] **0.9.3** Semilla del perfil venezolano con evidencia trazable: cada fila declara `evidence_status` y `source_ref`; la tasa de IVA del 16 % queda **`pending_confirmation`** hasta confirmarse contra el Decreto del IVA (G.O. 5.363/1999, O3); tipos de documento, categorías de IVA, vocabulario de estados, series (documento + control con su rango) y `fiscal_profile_fields` (incluido `series_prefix_required_token='serie'`, C4). Dep: 0.9.2. Aceptación: la fila de la tasa se puede localizar por `source_ref`.
- [x] **0.9.3-T** Test: `test_la_tasa_de_iva_sembrada_figura_pendiente_de_confirmacion_con_su_fuente` — regla que fija: *un dato no verificado se marca como pendiente, no se afirma*.
- [x] **0.9.4** `tests/Architecture/NoCountryLiteralsTest.php`: escanea recursivamente `app/Domain/**/*.php` (**no** escanea `tests/`, `config/`, `database/seeders/` ni `app/Providers/Fiscal/`) y falla ante: códigos ISO-3166 alpha-2 en posición de comparación, nombres de país en literales, códigos/símbolos de moneda (`USD`, `VES`, `MXN`, `CLP`, `COP`, `PAB`, `Bs`), autoridades (`seniat`, `sii`, `sat`, `dian`, `dgi`, `RIF`, `RUC`, `NIT`) y tokens normativos locales (`serie`, «Contribuyentes Formales del IVA», `(E)`). Mensaje: `Fallo de arquitectura: app/Domain/ contiene N literales de país.` + una línea por hallazgo `ruta:línea  categoría=…  literal=…` + el cierre de la regla de oro. Categorías: `country-code` · `country-name` · `currency` · `authority` · `locale-token`. Dep: 0.2.5. Aceptación: sin lista blanca; sólo literales de cadena y comparaciones (no nombres de clase ni constantes).
- [x] **0.9.4-T** Test: `test_ningun_literal_de_pais_sobrevive_en_app_domain` — regla que fija: *cambiar de país es insertar filas, no bifurcar código*.
- [x] **0.9.5** Arnés **reutilizable** de concurrencia (§E.1), **sin `RefreshDatabase`**: clase `DatabaseMigrations` con `TRUNCATE … RESTART IDENTITY CASCADE` en `afterEach`; helper de segunda sesión `DB::connection('pgsql_b')`; helper de `SET LOCAL lock_timeout = '250ms'` **dentro** de la transacción de B. Los **tests T1, T2 y T3 viven en la Fase 0.3** (tareas 0.3.4–0.3.6), junto al código que prueban; aquí queda sólo el arnés que reutilizan. Dep: 0.1.2. Aceptación: el arnés deja la base limpia entre pruebas y `pgsql_b` abre contra la misma base que `pgsql`.
- [x] **0.9.5-T** Test: `test_el_arnes_de_concurrencia_deja_la_base_limpia_y_la_segunda_conexion_apunta_a_la_misma_base` — regla que fija: *el bloqueo de fila se prueba con dos sesiones PostgreSQL distintas sobre la misma base, y el arnés no deja residuos entre pruebas*.
- [x] **0.9.6** Barrido de la suite: comprobar que los **44 nombres** de §E.5 existen **exactamente una vez** y que los **6 transversales** de §E.2 existen; escribir los que falten y unificar los nombres divergentes con los canónicos. Distribución: `tests/Unit/{Tax,Fiscal,Accounting,Sync}/`, `tests/Feature/{Fiscal,Inventory,Sync,Print,Accounting,Checkout}/`. Dep: 0.2.1–0.8.9. Aceptación: cada nombre enuncia la regla que fija y es legible sin abrir el cuerpo; **ningún** test queda sin nombre canónico.
- [x] **0.9.6-T** Test: `test_cada_test_de_la_suite_declara_la_regla_de_negocio_que_fija` — regla que fija: *el test es la documentación de la regla*.
- [x] **0.9.7** Meta-tests de la suite: test que comprueba que la suite cubre checkout, FIFO, impuestos, reserva fiscal, cuotas, saldo de caja y devolución que repone stock; y **baseline verde** sin fallos preexistentes sin aislar. Dep: 0.9.6. Aceptación: `./vendor/bin/pest` en verde.
- [x] **0.9.7-T** Test: `test_la_suite_del_dominio_cubre_checkout_fifo_impuestos_reserva_fiscal_cuotas_caja_y_devolucion` — regla que fija: *el dominio se prueba sin interfaz*.
- [x] **0.9.8** CI: `.github/workflows/tests.yml` — orden `npm ci` → `npm run build` → `vendor/bin/pint --test` (**hueco real, C8**) → `npm run lint:check` → `npm run typecheck` (**ya en el gate: no duplicarlo**) → `./vendor/bin/pest`, sobre PostgreSQL 17; y un paso explícito que **verifique `public/build/manifest.json` antes de la suite** y falle con un error de precondición (no con un `ViteManifestNotFoundException`). Dep: 0.9.6. Aceptación: el workflow corre `pint --test` y falla con mensaje de precondición si falta el manifiesto.
- [x] **0.9.8-T** Test: `test_la_puerta_de_calidad_declara_typecheck_y_build_como_etapas_del_gate` — regla que fija: *el typecheck está en el gate, no fuera*.
- [x] **0.9.9** Documentación: crear `README.md` de arranque (precondiciones `npm ci && npm run build` + `php artisan migrate:fresh --seed`, credenciales del seed, PostgreSQL 17 + Redis 7, interruptores de módulo) y **verificar** que los 6 ADR existentes en `docs/adr/0001…0006-*.md` (read-only) exponen decisión, motivo y consecuencias — el test es la existencia de los 6 ficheros + el README, no una reescritura. Dep: 0.9.8. Aceptación: `README.md` existe y los 6 ADR están `Aceptado`.
- [x] **0.9.9-T** Test: `test_el_repositorio_contiene_los_seis_adr_y_el_readme_de_arranque` — regla que fija: *cada decisión estructural queda documentada*.
- [x] **0.9.10** Alineación de artefactos del change (**aplicado en `sdd-tasks`**, verificar que sigue consistente): **O1** `proposal.md` S1 = "54 nuevas → 109 tablas de negocio" (editado); **C10** `design.md` §A.3 = fila de fusión con **22** nuevas y total `55 + 22 + 19 + 13 = 109` (editado); **C9** delta `## MODIFIED Requirements` de `esquema-dominio` §"Atomicidad de toda escritura" registrado en `design.md` §F.2, que acepta `UPDATE … RETURNING` como mecanismo de bloqueo de fila (editado). **Las specs no se reescriben**: el conteo sigue siendo 44 requisitos en 10 capacidades y los deltas se aplican en `sdd-archive`. Dep: —. Aceptación: `proposal.md`, `design.md` y las 10 specs son consistentes entre sí.
- [x] **0.9.10-T** Test: `test_los_artefactos_del_change_declaran_el_mismo_conteo_de_tablas_nuevas` — regla que fija: *el change no se contradice a sí mismo entre propuesta, diseño y specs*.
- [x] **0.9.11** Tests trazables de §E.5 **sin gemela en su fase** (se escriben aquí, en rojo, contra la implementación ya verde): `test_un_pais_nuevo_se_anade_sembrando_filas_sin_tocar_el_motor_de_impuestos` (#5, `capa-pais-fiscal`), `test_el_agente_recibe_bytes_ya_generados_y_no_interpreta_el_ticket` (#26, `impresion-lan`), `test_el_terminal_reenvia_tras_perder_la_respuesta_y_el_maestro_lo_acepta_sin_congelarse` (#34, `adaptador-sync-legacy`), `test_la_suite_no_deja_fallos_preexistentes_sin_aislar` (#44, `calidad-continua`). Dep: 0.9.6. Aceptación: los 4 nombres existen con su regla enunciada; con esto las **44** pruebas de §E.5 tienen nombre canónico en el repositorio.
- [x] **0.9.11-T** Test: `test_la_suite_no_deja_fallos_preexistentes_sin_aislar` — regla que fija: *la suite debe estar en verde sin fallos preexistentes*.

---

## Cobertura de los 44 requisitos

`#` = nº de la tabla §F.1 del diseño. `T` = tarea de test gemela. **Huecos: 0.**

| # | Capacidad · Requisito | Tareas de implementación | Test |
|---|---|---|---|
| 1 | `esquema-dominio` · Esquema destino por migraciones | 0.1.4–0.1.6, 0.4.1–0.4.5, 0.5.1–0.5.3, 0.7.1–0.7.3, 0.8.1–0.8.2, 0.9.1 | 0.9.2-T |
| 2 | `esquema-dominio` · Una sola fuente de verdad por dato | 0.4.2, 0.4.3, 0.5.2, 0.7.1, 0.7.3, 0.9.2 | 0.4.3-T · 0.7.3-T |
| 3 | `esquema-dominio` · Atomicidad de toda escritura | 0.3.3, 0.5.4, 0.6.5, 0.9.5 | 0.6.5-T · 0.9.5-T |
| 4 | `esquema-dominio` · El dominio no contiene literales de país | 0.2.5, 0.9.4 | 0.9.4-T |
| 5 | `capa-pais-fiscal` · El motor fiscal es dato | 0.2.1–0.2.3, 0.2.6, 0.2.7, 0.6.1, 0.9.11 | 0.2.1-T · 0.6.1-T · 0.9.11-T |
| 6 | `capa-pais-fiscal` · Actores y modelo de firma como dato | 0.2.4, 0.3.1, 0.3.4 | 0.2.4-T · 0.3.4-T |
| 7 | `capa-pais-fiscal` · Vocabularios de estado y referencias de autoridad | 0.2.2, 0.3.2 | 0.2.2-T |
| 8 | `capa-pais-fiscal` · Semilla del perfil venezolano con evidencia | 0.2.3, 0.9.3 | 0.9.3-T |
| 9 | `documentos-fiscales` · Contenido y render normados | 0.3.6 | 0.3.6-T |
| 10 | `documentos-fiscales` · Documentos derivados que referencian el original | 0.3.7, 0.6.4 | 0.3.7-T · 0.6.4-T |
| 11 | `documentos-fiscales` · Evidencia e integridad del comprobante | 0.3.2, 0.3.8 | 0.3.2-T · 0.3.8-T |
| 12 | `documentos-fiscales` · Contingencia exclusivamente en papel | 0.3.9 | 0.3.9-T |
| 13 | `numeracion-fiscal` · Dos series con dos reservas atómicas | 0.3.1, 0.3.3 | 0.3.1-T · 0.3.3-T |
| 14 | `numeracion-fiscal` · El número no retrocede | 0.3.8 | 0.3.8-T |
| 15 | `numeracion-fiscal` · Primera asignación de control | 0.3.5 | 0.3.5-T |
| 16 | `numeracion-fiscal` · Invariante del número de control | 0.3.4 | 0.3.4-T |
| 17 | `numeracion-fiscal` · T1–T3 sin `RefreshDatabase` | 0.1.2, 0.3.10–0.3.12, 0.9.5 (arnés) | 0.3.10-T, 0.3.11-T, 0.3.12-T |
| 18 | `motor-impuestos` · `TaxCalculator` puro | 0.6.1, 0.2.7 | 0.6.1-T |
| 19 | `motor-impuestos` · Cinco categorías y snapshots congelados | 0.2.3, 0.6.3, 0.4.4 | 0.6.3-T |
| 20 | `motor-impuestos` · Redondeo por línea con ajuste visible | 0.6.2 | 0.6.2-T |
| 21 | `motor-impuestos` · El IVA retenido es documento propio | 0.6.4, 0.3.7 | 0.6.4-T |
| 22 | `inventario-lotes` · Aritmética sin estado mutable | 0.5.1 | 0.5.1-T |
| 23 | `inventario-lotes` · FIFO determinista con bloqueo por salto | 0.5.4 | 0.5.4-T |
| 24 | `inventario-lotes` · Devolución repone el lote exacto | 0.5.5 | 0.5.5-T |
| 25 | `inventario-lotes` · Invariante de stock y no sobreventa | 0.5.6, 0.5.8 | 0.5.6-T · 0.5.8-T |
| 26 | `impresion-lan` · Un origen de contenido, binario por transporte | 0.8.3, 0.9.11 | 0.8.3-T · 0.9.11-T |
| 27 | `impresion-lan` · Agente en pull con long-poll | 0.8.4 | 0.8.4-T |
| 28 | `impresion-lan` · Destinos de impresión admitidos | 0.8.1 | 0.8.1-T |
| 29 | `impresion-lan` · El perfil de impresora es dato | 0.8.1, 0.8.3 | 0.8.3-T |
| 30 | `impresion-lan` · La emisión fiscal no depende de la impresión | 0.8.5 | 0.8.5-T |
| 31 | `adaptador-sync-legacy` · Contrato de wire v2 intacto | 0.8.6 | 0.8.6-T |
| 32 | `adaptador-sync-legacy` · Traducción por mapa sembrado | 0.8.2, 0.8.7, 0.9.2 | 0.8.2-T · 0.8.7-T |
| 33 | `adaptador-sync-legacy` · Aplicación idempotente del lote | 0.8.8 | 0.8.8-T |
| 34 | `adaptador-sync-legacy` · Truncado del log sólo con respuesta exitosa | 0.8.8, 0.9.11 | 0.8.8-T · 0.9.11-T |
| 35 | `contabilidad-caja` · Asientos con tipo explícito | 0.7.1, 0.7.4, 0.7.7 | 0.7.1-T |
| 36 | `contabilidad-caja` · `expenses` es la fuente de verdad del gasto | 0.7.2, 0.7.4 | 0.7.4-T |
| 37 | `contabilidad-caja` · Caja por fecha de negocio | 0.7.2, 0.7.5 | 0.7.5-T |
| 38 | `contabilidad-caja` · Sin contadores derivados | 0.4.2, 0.7.3 | 0.7.3-T |
| 39 | `contabilidad-caja` · Saldos de apertura congelados | 0.7.2, 0.7.6 | 0.7.6-T |
| 40 | `calidad-continua` · CI con PostgreSQL, lint, typecheck, tests y build | 0.9.8 | 0.9.8-T |
| 41 | `calidad-continua` · Suite Pest del dominio | 0.9.6, 0.9.7 | 0.9.7-T |
| 42 | `calidad-continua` · Cada test nombra la regla de negocio que fija | 0.9.6 | 0.9.6-T |
| 43 | `calidad-continua` · Seis ADRs y README de arranque | 0.9.9 | 0.9.9-T |
| 44 | `calidad-continua` · Baseline verde sin fallos preexistentes | 0.9.7, 0.9.11 | 0.9.7-T · 0.9.11-T |

**Cobertura: 44 / 44 requisitos con tarea de implementación y con test gemelo. 0 huecos.**
**Tests nombrados: 44 trazables (§E.5) + 6 transversales (§E.2) + 1 de pureza (`0.6.1-T`) = 51**, repartidos en 73 tareas de test gemela (`-T`).

---

## Orden de ejecución y puntos de bloqueo

```
0.1 ──► 0.2 ──► 0.3 ──┐
  │        │           ├──► 0.6 ──┐
  └────────┴──► 0.4 ──► 0.5 ────┤         ├──► 0.9
                └──────► 0.7 ────┼──► 0.8 ┘
```

| Hito | Quién desbloquea a quién | Condición |
|---|---|---|
| 0.1 → todo | `pgsql_b` + interruptores + schema base | 0.1.2 es requisito de 0.9.5 (T2/T3) |
| 0.2 → 0.3, 0.6 | contratos, enums y `TaxContext` | 0.3.4 necesita `ElectronicInvoiceProvider`; 0.6.1 necesita `TaxContext` |
| 0.3 → 0.6 | `NumberSeries` y `FiscalIssuanceService` | 0.6.5 reserva números; 0.6.6 reintenta T2 |
| 0.4 → 0.5 | `sale_items`, `purchase_items` | M14 referencia `sale_items` y `purchase_items` |
| 0.5 → 0.6 | FIFO y caché de stock | 0.6.5 consume lotes dentro de T1 |
| 0.7 → 0.6 | `LedgerWriter` | el checkout escribe asientos dentro de T1 |
| 0.8 → 0.9 | suite de impresión y sync | se ejecuta en el gate |
| 0.9 → cierre | las 51 pruebas + CI | `migrate:fresh --seed` + `./vendor/bin/pest` en verde |

### Puntos de bloqueo que necesitan un dato o una decisión externa

| # | Bloqueo | Tipo | Quién lo resuelve | Bloquea |
|---|---|---|---|---|
| **B1** | **Saldos de apertura** (stock por tienda y producto; saldo y deuda por cliente y proveedor; saldo de caja por cuenta y tienda) con `certified_at` + `certified_by` | **Operativo** — lo certifica una **persona** con fecha y responsable nominal | Dirección financiera del cliente | **El arranque operativo**, no el código (tarea 0.7.6 ya lo bloquea con `ops:check-opening-balances`) |
| **B2** | **Tasa de IVA 16 %** (Decreto del IVA, G.O. 5.363/1999) | Dato externo | Área legal/fiscal del cliente | La **confirmación** del documento fiscal; no el esquema (queda `pending_confirmation` con `source_ref`) |
| **B3** | **Transcripción de SNAT/2026/00093** (texto de terceros) validada contra el PDF de la G.O. 43.484 | Dato externo | Legal del cliente | La **evidencia** (`source_ref` → PDF oficial); no el código |
| **B4** | **Listado de imprentas digitales autorizadas** (O6) | Dato externo | Legal del cliente | El **actor del canal** (`fiscal_providers.kind`); no el esquema |
| **B5** | **Manual Técnico del art. 41** | Dato externo | SENIAT | El **adaptador real** de Fase 1; **no** Fase 0 |
| **B6** | ~~Estrategia de cadena de PRs~~ **RESUELTO 2026-10-31**: `stacked-to-main`, 16 PRs, 500 líneas por PR (§Cadena de entrega) | Decisión del equipo | Maintainer | Resuelto: **no bloquea `sdd-apply`** |
| **B7** | **Formato del correlativo** (`000-00000000`, P6) y **serie propia de compras** (P7) | Decisión de producto, ya recomendada | Producto | Nada: son **datos sembrados** (`number_formats`, `fiscal_series`) |
| **B8** | Rol dual **emisor + imprenta** (P32/D1) | Decisión de producto, ya recomendada | Producto | Nada en Fase 0: se siembran ambos roles y se activa sólo `issuer` |

**No bloquea `sdd-apply`**: B1–B5 y B7–B8 son dependencias de datos y decisiones de producto; **B6 quedó resuelto** (estrategia `stacked-to-main`, 16 PRs, 500 líneas por PR), de modo que la implementación puede arrancar.

---

## Plan de rollback por bloque

Fase 0 es **proyecto verde**: no hay datos de producción que migrar ⇒ el rollback es de **código y esquema**, no de datos.

| Bloque | Tareas | Rollback |
|---|---|---|
| Esquema base | 0.1, 0.4, 0.7 | `git revert` + `php artisan migrate:fresh --seed`. Todas las migraciones declaran `down()`. El riesgo real es heredar un esquema erróneo ⇒ el gate (`migrate:fresh` + suite en verde) es la condición de merge. |
| Capa de país/fiscal | 0.2, 0.9.2–0.9.3 | `git revert` de código + **truncar y re-sembrar** las filas de la capa (es dato, no esquema). La semilla VE se puede re-sembrar con `evidence_status` intacto. |
| **Numeración fiscal** | 0.3 | **Apagar, nunca renumerar.** `fiscal.emission_enabled=false`. El rollback **no** borra `fiscal_document_reservations` ni `fiscal_series`: desde el primer documento emitido la numeración es irrecuperable por diseño (SNAT/2026/00093 arts. 8.2, 21, 27; SNAT/2024/000102 art. 34). Los documentos anulados conservan `void` + `voided_at`; el número quemado queda auditable. |
| Impuestos y checkout | 0.6 | `git revert` de código. Las ventas en `sales.status='fiscal_failed'` **se reconcilian** con el reintento (reutiliza la reserva) **o** se anulan; en ningún caso se libera ni se renumera una reserva. Sin datos de producción ⇒ el reset es `migrate:fresh`. |
| Stock / FIFO | 0.5 | Sin `status` mutable ⇒ no hay estado desincronizable que revertir: el consumo es aritmética (`received − consumed + returned`) y `available` es GENERATED. Sin datos de producción, el reset es `migrate:fresh`. |
| Contabilidad y caja | 0.7 | `git revert` + `migrate:fresh`. `opening_balances` conserva `certified_at`/`certified_by` como evidencia; si el rollback borra la certificación, hay que **re-certificar** (B1) antes de arrancar. |
| Impresión LAN | 0.8 | `print.lan_agent_enabled=false`; los `print_jobs` pendientes se cancelan (`cancelled`); `fiscal_documents` **no** se tocan (`issued` es independiente de `printed`). |
| Sincronización legacy | 0.8 | `sync.legacy_adapter_enabled=false` + truncar y re-sembrar `legacy_translation_map` (**dato**, nunca esquema). El maestro deja de aceptar lotes; el terminal legacy **no** queda congelado (queda en pausa, no en error). |
| Seed, suite, CI y docs | 0.9 | Sin impacto en runtime. `git revert` de los ficheros de CI y del README; las filas sembradas se truncan con `migrate:fresh --seed`. |
| Artefactos del change | 0.9.10 | `git revert` de `proposal.md` y `design.md`. Sin efecto en runtime. |

> **Punto de no retorno**: desde el primer documento fiscal emitido, el rollback de la numeración es **"apagar", nunca "renumerar"**.

---

## Fase 1 - La aplicacion del POS

> La Fase 0 (el dominio) esta **completa**: 152/152 tareas. La Fase 1 construye la
> aplicacion sobre ese dominio. Decisiones del mantenedor (2026-11-06): cuatro
> work units, **datos limpios** en la base nueva (el legacy queda en consulta), y la
> caja es **touch**, como el legacy.
>
> **Techo de revision de la Fase 1: 10000 lineas por PR** (decision del mantenedor del
> 2026-11-11; subio de 2500). Es un **presupuesto de atencion, no una meta**: una unidad
> que se parte limpio se parte, y una que no, no. Y el `AGENTS.md` es el sitio vivo de
> ese techo; el forecast de 400/800 lineas de mas arriba es la medida historica de la
> Fase 0.

- [x] **1.1** El backend de la caja: el catalogo con su precio y su stock, la busqueda de productos y el cobro que escribe la venta real (`CheckoutService`), con la reserva de los dos numeros, el FIFO, el asiento contable y la imputacion del credito del cliente. El **cambio** se registra en `details` del pago, porque el dominio exige coincidencia exacta y no modela el sobrepago. Dep: 0.6.5, 0.7.5.
- [x] **1.2** La pantalla de la caja: *touch*. Catalogo a la izquierda, carrito a la derecha, teclado numerico, el cobro, el cambio y el resumen. Dep: 1.1.
- [x] **1.3** El catalogo: productos, precios por tienda, categorias e impuestos. Dep: 1.2. El **precio vive en `product_stores`**, no en `products`; la **categoria fiscal se guarda donde manda** (el override de tienda si existe); el **stock no se edita a mano** (es un cache derivado de los lotes, y su lugar es el stock).
- [x] **1.4** Clientes y credito: alta, saldo derivado, cobros y deuda. Dep: 1.2. El libro del cliente es un **mini-libro**: la **venta suma** (movimiento `sale` por el total, positivo) y el **cobro resta** (movimiento `payment` por lo aplicado, negativo); un pago de tipo `credit` **no** registra movimiento. El saldo **es** la deuda.
- [x] **1.5** La caja del dia: apertura y cierre por fecha de negocio, y los reportes basicos. Dep: 0.7.5. El **saldo en curso es DERIVADO** de los asientos de esa fecha de negocio; el saldo de partida y el contado son **DATOS** (contar una caja es un hecho fisico). El **descuadre** = `contado - esperado`, con su signo. **El cobro exige la caja ABIERTA** (antes se vendia sin caja: un agujero de negocio). Y el asiento de la venta **reparte el total entre efectivo y clientes**: con cliente, el efectivo **si llega a la cuenta de la caja**.
- [x] **1.6** Las reglas del cobro (decisiones del mantenedor del 2026-11-11). Dep: 1.1, 1.4, 1.5. (a) El **estado se calcula sobre lo APLICADO** y un pago de credito **no es dinero cobrado**: el sobrepago queda `paid` y la venta a credito queda `confirmed`, sin anadir valores al enum `sales.status` (compartido con el fiscal). (b) **Sin cliente, la venta se cobra completa**: si los pagos no cubren el total, 422. (c) El **limite de credito BLOQUEA**, pero solo lo que **aumenta** la deuda. (d) El **desglose por medio de pago** de la caja suma lo aplicado. La verdad es la columna **`sale_payments.applied`**.
- [x] **1.7** El T2 fiscal conectado al checkout. Dep: 0.3.x, 1.1. El **proveedor se RESUELVE** (perfil -> entorno -> proveedor -> implementacion, por el `kind`); solo `printer` tiene implementacion (el proveedor local, el **rol dual** que el diseño contempla: el sistema es emisor E imprenta). Un `pac`/`portal` **no se emula**: error con mensaje. **Un fallo fiscal NUNCA pierde una venta**: T1 ya esta confirmada, la caja responde 201 con el aviso, y `ops:emit-fiscal` reintenta sin quemar numeros. El **numero de control se reserva UNA vez por venta** y la reserva queda **enlazada a la venta**, asi que el documento reutiliza el control que la venta ya tomo.
- [x] **1.8** El estado fiscal visible y el comprobante. Dep: 1.7. El documento fiscal ya no es un comprobante con **cuatro huecos**: las **partes** (emisor con la inscripcion fiscal primaria, receptor con el cliente o el consumidor final) se escriben **de forma idempotente**, las **lineas** vienen de la venta, la **denominacion** del perfil y la **hora** de emision. El **comprobante tiene endpoint** (`GET /comprobantes/{documento}`; 404 de otra tienda, 409 de un borrador) y el **puente al ticket ESC/POS** lleva el **mismo numero de control**. El **estado fiscal** (`issued`/`failed`/`not_emitted`) se ve en las ventas y en el **dialogo de la caja**, con reintento sin salir del mostrador.
- [x] **1.9** El catalogo de demostracion sembrado. Dep: 0.9.x, 1.3. Una instalacion nueva **no tenia catalogo** y **no podia vender**. Ahora siembra categorias (3 anidadas), marcas, unidades, cajas, **11 productos** con su ficha y su precio, un **cliente** con su limite, y una **compra de demostracion** cuyos **lotes son el stock** (el cache se refresca desde los lotes). **Sembrar dos veces no duplica nada** (la compra se identifica por su `invoice_no`; las fechas son fijas).
- [x] **1.10** El plan de cuentas por tienda. Dep: 0.7.x, 1.1. Un plan de cuentas es un **DATO del negocio**, no configuracion del despliegue: **`accounts`** es el catalogo y **`store_accounts`** el plan de cada tienda, con el **rol** en el vinculo. **La invariante**: el **tipo** de la cuenta debe ser el que el rol exige (cash/receivable -> activo, tax_payable -> pasivo, revenue -> ingreso), comprobada **al asignar**. **Sin fallback**: si a la tienda le falta un rol, el cobro falla con un mensaje que la nombre. **`config/pos.php` pierde los codigos** (-39 lineas), con un meta-test que lo blinda.
- [x] **1.11** El catalogo de cuentas mantenible desde la aplicacion. Dep: 1.10. **Alta** de cuenta (codigo normalizado, el repetido lo rechaza el dominio), y la regla de la **baja**: una cuenta **con movimientos se apaga, no se borra** (el historico contable la necesita). **La coherencia**: una cuenta apagada **sale del plan** (deja de cumplir ningun rol) y **encenderla no le devuelve el rol**; `assign()` pregunta **como `roles()`** y libera un vinculo residual en vez de quedarse atascado.
- [x] **1.12** El detalle de venta con lo aplicado. Dep: 1.6. Un pago tiene **tres** cifras y la ficha solo ensebaba una: lo **recibido**, lo **APLICADO** y el **cambio**. En un sobrepago decia **100 en una venta de 58** mientras el comprobante fiscal decia 58. La aritmetica vive en el **dominio** (`SalePayments`/`SalePaymentSummary`) y el **fallback** de las filas antiguas esta en **un solo sitio** (`AppliedAmount`).
- [x] **1.13** La tienda resuelve su perfil fiscal. Dep: 0.3.x, 1.1. `resolveSeries()` leia el **`country_id` de la tienda como si fuera el `fiscal_profile_id`** y funcionaba **por casualidad** (en la demostracion ambos son 1). Ahora manda el perfil **declarado** por la tienda, o el **vigente de su pais** (medido con la fecha de negocio); si declara pais **sin perfil vigente, falla** con un mensaje util (una serie de otro pais no es una serie). Y T1 y T2 usan **la misma serie**, con test.

### La leccion de la Fase 0, que la Fase 1 hereda

> El dominio se puede verificar entero con tests y seguir **sin que nadie lo vea**.
> Y un test con `actingAs()` verifica **la pagina**, no **el camino**: los dos fallos
> de produccion que aparecieron al probar el arranque por HTTP (el 419 del CSRF y
> las mayusculas de las rutas de Inertia) **no los veia ni el CI**. La Fase 1 tiene
> que probarse **por HTTP de verdad**, no solo con tests.

---

## Fase 2 - Cerrar el sistema

> La Fase 1 esta **completa**: 13 unidades, 19 reglas de dominio. El **dominio** esta solido
> y bien pensado; lo que falta es **todo el borde**: el cableado del cobro a la impresora,
> el Z de fin de dia, los permisos aplicados, la auditoria y los backups.
>
> **Decisiones del mantenedor (2026-11-12)**: el alcance es **el minimo operable**; el canal
> fiscal es **el Portal del SENIAT** (sin intermediario: el control lo asigna el SENIAT); el Z
> es un **snapshot inmutable** (el dia se sella y una venta de ayer no lo cambia); y el agente
> LAN es un **servicio .NET** (fuera de este corte, pero el canal se endurece antes).
>
> La exploracion completa esta en **`exploration-fase2.md`**. Cada unidad es **un PR**.

### El corte 1 — el minimo operable

- [x] **F2-01** **Los permisos y los roles aplicados.** Hoy **cualquier usuario autenticado hace
  todo**: no hay `Gate`, ni `Policy`, ni middleware, ni permisos sembradas, ni usuarios sembrados
  (el `User::factory(10)` esta comentado). Un cajero puede **cerrar la caja de otro** y editar el
  plan de cuentas. Catalogo de permisos sembrado desde una unica fuente, roles por defecto,
  `->can()` en cada ruta sensible, `Gate::before` para el superusuario, `role_store_scopes`
  aplicado y la UI que oculta por el **mismo** slug (el defecto del legacy era ocultar el boton
  sin comprobar el permiso en el formatter). **Va primero**: sin esto, todo lo demas se puede usar
  mal. Riesgo: rompe pantallas que hoy funcionan -> aplicar por ruta **nuevas primero** y probar
  cada ruta con cada rol. Dep: -
- [x] **F2-02** **Los tres tokens que faltan del perfil, y la inscripcion fiscal del emisor.**
  El codigo **ya leia** tres tokens que **nadie sembraba**, asi que el comprobante **no cumplia la
  providencia**: no decia que se emitia conforme a ella (art. 19) y una venta **sin cliente no
  tenia receptor** (art. 8.6). Y el emisor salia con su **RIF en `null`** (art. 8.4). Ahora el
  perfil **declara su propia providencia** (nomenclatura, fecha y Gaceta Oficial, con la evidencia
  `verified`) y el nombre del consumidor final (con evidencia **`pending_confirmation`**, porque el
  research **no transcribe un literal**: es designacion del perfil, no cita). El `qr_required_tokens`
  **no se siembra** (el QR es un hallazgo negativo verificado: no es requisito legal). Y la
  inscripcion del emisor lleva un `tax_id` **obviamente de demostracion** (`DEMO-J-000000000-0`),
  con `issued_at` en `null`: no hay inscripcion real, y una fecha sembrada seria inventar un acto
  administrativo. Dep: 1.8
- [x] **F2-03** **La resolucion de credenciales fiscales.** `fiscal_providers.credentials_ref` era
  **texto libre que nadie resolvia**: el codigo que necesita una clave, un token o un secreto de firma
  **no tenia de donde sacarlo**. Ahora la fila declara el **prefijo** de sus variables de entorno
  (`credential_env_prefix`, la misma convencion que `sms_providers`) y el codigo resuelve
  `PREFIXO_` + `NOMBRE`. El **nombre de la variable vive en un solo sitio**, para que el mensaje que
  la nombra no pueda mentir. **Tres mensajes distintos** y ninguno dice el valor: el canal local no
  necesita credenciales (su prefijo en `null` es legitimo), una fila sin prefijo usada por un canal
  que las necesita es un error de **configuracion**, y el secreto ausente del entorno es una tercera
  cosa. **El secreto no se escribe en ningun sitio**. Dep: 1.7
- [x] **F2-04** **El modelo del control cuando el canal es externo.** Con el **Portal del SENIAT**, el
  control **lo asigna la autoridad, no el emisor**. Hoy T1 reservaba las dos series y el proveedor local
  reutilizaba la reserva de control: ese modelo **solo vale** si el sistema es tambien la imprenta (el
  rol dual). La pregunta **"¿quien asigna el control?"** es ahora una propiedad del **canal**, y por
  tanto del **dominio**: `ProviderKind::issuerReservesControl()`. **Un metodo, en el enum**: ni un
  literal en el checkout, ni un flag en la base. El checkout **pregunta antes de reservar**, y el canal
  le llega **como dato** en la entrada. **Hoy no cambia nada observable**: la tienda de demostracion usa
  el canal local. Una diferencia observable, y la correcta: una tienda **sin entorno de emision
  configurado ya no puede cobrar** (sin serie no hay venta, y **asumir** el canal local en silencio
  habria roto la regla de "nada se adivina"). Dep: 1.7, 1.13
- [x] **F2-05** **El ticket se encola al cobrar.** `CheckoutService::checkout()` **no tocaba
  `print_jobs`**: el unico productor era `ReceiptController::imprimir()`, que exige que **un humano**
  abra el comprobante, pulse imprimir y elija destino. **Una caja que depende de la pantalla para dar
  el ticket es una caja que se queda sin ticket.** Ahora se encola **despues** de T1, **fuera** de la
  transaccion y **en el mismo sitio** que el disparo del T2 fiscal (los bytes se congelan antes de
  escribir la fila, y congelar bytes es trabajo, no escritura). **Un fallo de la impresora NUNCA pierde
  la venta**: se dice en la respuesta y en el log, y la respuesta sigue siendo 201. El resultado es un
  **vocabulario cerrado de ocho estados**, y **el sistema no adivina** el destino.
  `store_settings.auto_print`, que **nadie leia**, ahora se lee. Y el comprobante lleva el **numero
  completo** del documento (con el prefijo de la serie): un secuencial suelto **no identifica un
  documento** (hay cinco series con prefijos distintos por pais). Dep: 1.8, F2-04
- [x] **F2-06** **El escritor directo a la impresora.** El transporte `server_socket` estaba en el
  esquema y **no habia ni un `stream_socket_client` en `app/`**: un destino de ese tipo era un
  trabajo que se encolaba y **nunca salia**. **Quien escribe lo decide el TRANSPORTE** (dato de la
  fila): `server_socket` -> el servidor; `lan_agent` -> **el agente** (el servidor solo lo deja
  encolado, o el ticket saldria **dos veces**); `browser` -> no hay destino fisico. Los bytes van
  **exactamente** como se congelaron: el escritor comprueba el `sha256` **antes** de escribir, y si
  no coinciden **no escribe nada**. El endpoint es explicito: `tcp://servidor:9100` con
  `stream_socket_client`, `smb://` o un UNC por la **cola de Windows** con `fopen`; cualquier otra
  cosa falla con mensaje util (**nada se escribe a ciegas**). El estado pasa por la **maquina de
  estados que ya existia** (`claimByServer` se **anadio** a ella, con la misma puerta atomica): dos
  bombeos no toman el mismo trabajo. `ops:print-pump` bombea **una vez y sale**. Dep: F2-05
- [x] **F2-07** **Los destinos de impresion administrables.** `printers` y `print_targets` **no los
  administraba nadie**: una tienda **no podia decir** que impresora tiene, ni con que perfil, ni de que
  ancho, ni si admite QR. Y `char_per_line` **no lo leia nadie**: una linea mas larga que la
  impresora salia cortada, o no salia: el **TICKET MUDO**. Ahora la tienda los declara y el sistema
  **no adivina**: el endpoint lo valida el **dominio** (que dice que endpoint es, que transportes
  admiten endpoint y que formas se aceptan, en vez de un "violacion de restriccion" de PostgreSQL),
  `browser` no lleva endpoint, y todo cambio **queda auditado**. Y **el ancho se comprueba ANTES de
  escribir una sola letra**: una linea que no cabe **no se recorta en silencio**, el ticket **falla**
  con un mensaje que la nombra, cuanto mide y cuanto admite. Un comprobante fiscal no puede ir
  recortado ni le puede faltar una linea. Y el destino **tiene que declarar su ancho**: sin ancho
  declarado no se puede componer un ticket, porque un ancho inventado produce un ticket cortado en
  silencio (por eso el **default de 32 caracteres desaparece** de la columna). Dep: F2-06
- [x] **F2-08** **La reimpresion, el reintento y el barrido de leases.** Tres agujeros encadenados:
  `PrintJobReprinter` **no tenia ruta** (un ticket impreso mal no se podia volver a imprimir), el dispatcher
  **no admitia `reason` ni `reprint_of_job_id`** (nadie sabia por que se reimprimia ni cual) y
  `releaseExpiredLeases()` **no tenia consumidor** (un trabajo con el lease caducado quedaba **bloqueado
  para siempre**). **Una reimpresion reimprime los MISMOS bytes**: no vuelve a componer el ticket, porque
  los bytes congelados son la verdad del comprobante y recomponer puede dar un ticket **distinto** del
  emitido (**un comprobante que cambia es un comprobante que miente**). Y **no reserva nada**: reimprimir no
  es emitir otro documento fiscal. El **barrido es del SISTEMA, no de una tienda** (barrer solo la tienda
  del usuario dejaria los trabajos de las demas bloqueados para siempre). La **cola de trabajos** es una
  pantalla, con reintentar y reimprimir. Dep: F2-05, F2-06
- [x] **F2-09** **El canal del agente endurecido.** El token del agente LAN se guardaba en **SHA-256 plano**
  y el middleware **lo buscaba por el hash**: eso no es un hash de contrasena, y el token es la credencial
  de una caja. Seis defectos tenian que irse **antes** de escribir el agente .NET (un cliente que sale con
  el token en SHA-256 obliga a migrar despues a todos los agentes desplegados): (a) el token es un **hash
  de contrasena** (argon2id) verificado con `password_verify`, y como argon2id **no se indexa**, el agente
  ya **no se localiza por su hash** sino por su id, verificando el token contra **esa** fila; (b) el **token
  en claro no se persiste** en ninguna fila, ni en el log, ni en la respuesta; (c) **una instalacion es una
  fila**: registrarse con un `instance_id` que ya existe **reemplaza** la anterior y **mata el token viejo**
  (si no, un terminal reinstalado dejaba vivo el token robado); (d) la **revocacion es definitiva**
  (`revoked_at`); (e) la **rotacion tiene ventana de gracia** (si no, el agente deja de poder hablar en
  el instante en que se acuña el token nuevo); (f) **TLS exigido**, con la peticion rechazada **antes de
  mirar el token**, en un middleware aparte porque el registro es publico y **entrega el token en claro**.
  Ademas, el **latido por fin lee el cuerpo**: el agente declara sus impresoras y sus capacidades, y el
  servidor **avisa** de un destino no cubierto (sin rechazar el trabajo: una impresora puede estar
  apagada en ese momento). Dep: F2-06, F2-08
- [x] **F2-10** **El asiento de apertura y el Z inmutable.** Dos agujeros contables, los dos de verdad.
  (a) **La apertura NO dejaba asiento**: el tipo `opening_balance` estaba en el catalogo desde la Fase 0 y
  **nunca se escribio**, asi que el saldo de partida era un dato suelto y **la cuenta de efectivo del
  libro no cuadraba con la caja**. Ahora al abrir se escribe el asiento, en la **misma transaccion**,
  debitando efectivo y acreditando capital (un asiento que no cuadra no es un asiento), y **el dato
  sigue siendo el dato**: lo que conto el cajero. (b) **Y el esperado cambio de origen**: el saldo en
  curso **ya incluye** la partida, asi que el esperado es **solo el saldo en curso** (sumarla otra vez
  contaria el mismo dinero dos veces: partida 100 y un movimiento de 10 -> esperado **110**, no 210). La
  partida se sigue=enseñando **al lado** del saldo en curso, para que se vea de donde sale el esperado.
  (c) **Y el Z ahora existe**: cerrar **sella** el dia (totales, desglose por medio de pago, numero de
  ventas, correlativos, contado y descuadre) con un **hash** sobre la forma canonica **recalculado desde
  la fila** (un hash sobre el mismo valor nunca detectaria una alteracion), escrito en la **misma
  transaccion** que el cierre: si el snapshot falla, **el cierre falla**. Un dia cerrado **no se recalcula**.
  (d) El Z tiene **historial**: reabrir exige **motivo**, se audita y deja el Z anterior marcado; al
  volver a cerrar se escribe **otra** fila y la anterior **no se borra nunca**. Dep: 1.5, F2-11
- [x] **F2-11** **El arqueo con motivo y por denominaciones.** El arqueo estaba a medias: hay un desglose por
  medio de pago, pero el cajero cuenta **billetes y monedas**, y el sistema no tenia ni el **catalogo de
  denominaciones** ni el conteo: lo unico que podia hacer era **teclear** la cifra. Y un descuadre **no
  exigia justificacion** (`cash_registers.note` existe desde el principio y **nadie lo leia**). Ahora las
  denominaciones son **DATO** (catalogo por tienda, sembrado; si la moneda no tiene conjunto **no se
  siembra nada**), el desglose esperado reparte el importe en piezas **de mayor a menor** (asi cuenta un
  cajero; **no es siempre el minimo numero de piezas**, y el criterio del cajero gana porque el arqueo
  tiene que enseñarle la cuenta que va a hacer), y un importe **no formable** dice **que denominacion
  falta**. **El cajero cuenta y el sistema suma**: esa es la diferencia de fondo con el legacy. Y un
  descuadre por encima del umbral **no se cierra sin MOTIVO**, que queda en la caja **y en el Z sellado**.
  Hay **dos caminos de cierre y solo uno por cierre** (por importe, o por conteo de piezas: el sistema
  **calcula** el importe y **no** lo acepta aparte, porque son dos verdades incompatibles). Dep: F2-10
- [x] **F2-12** **El Z imprimible.** El Z existia y estaba **sellado**, pero **solo se veia en la pantalla**:
  un POS **imprime** su Z, que es el documento que el cajero entrega al turno, al dueño o al contador. El
  papel lleva el contenido **EXACTO** del Z sellado, **nunca un recalculo** (un test **muta** las ventas y los
  asientos despues de sellar y comprueba que el papel sigue diciendo lo que decia) y un Z cuya **firma no
  cuadra no se imprime**. Y **cabe**: como el renderer **falla** si una linea no cabe (un fallo es correcto;
  un Z recortado en silencio es un Z falso), el Z **se adapta al ancho** (dos columnas, las etiquetas que no
  caben **envueltas** y nunca recortadas, las denominaciones en tres formas, y el **hash partido y al
  final**), y por debajo de 20 caracteres **no hay un Z legible** y el sistema lo dice. **Un Z NO es un
  comprobante y el esquema lo dice**: `print_jobs.document_kind` con un CHECK que un trabajo de Z
  **siempre** apunta a su Z y uno de comprobante **nunca**. Y **no se reimprime como un comprobante**: se
  reimprime desde la pantalla del dia **con MOTIVO** (la primera impresion no lo pide; desde la segunda es
  obligatorio). Dep: F2-10, F2-11
- [x] **F2-13b** **Las decisiones de configuracion por tienda.** (a) El **umbral del descuadre** es
  **de la tienda**: dos columnas en `store_settings` (nullable; `null` = se usa el global de
  `config/cash.php`) y **editables** (pantalla de configuracion de la tienda: *una columna que nadie
  puede cambiar son datos que nadie posee*). (b) La **cuenta de capital es OPCIONAL**: el plan completo
  vuelve a ser de **cuatro** roles y el capital solo hace falta al **abrir con partida distinta de
  cero** (una partida cero no se asienta). **Ninguna tienda deja de cobrar.** (c) El **puerto** de la
  impresora de red es **el que tenga** (el CHECK y la regla del dominio admiten de 1 a 65535), y el
  **USB directo y `file://` siguen rechazandose**. (d) El **consumidor final se identifica por encima
  del umbral de la tienda**: una venta sin cliente que lo supera **no se cobra sin el documento**, y el
  documento **declara su propio tipo** (deducirlo del formato seria adivinar). Dep: F2-10, F2-11
  - [x] **F2-13** **La auditoria de negocio.** `audit_logs` existe y **un solo escritor** audita **una
    de 40+ acciones** (con el `ip_address` en `null`), y **no es append-only** (si lo es
    `fiscal_document_events`, con trigger). Un `AuditTrail` en todas las escrituras, **append-only**,
    con pantalla de consulta y retencion. Dep: F2-01
    - El **escritor ya no depende de la peticion**: `record()` recibe DATOS (actor, tienda, IP) y
      `recordFor()` los saca de la peticion. Una venta se audita **desde el dominio**, donde no hay
      HTTP.
    - La auditoria **no se traga el cambio**: si la escritura falla, el cambio esta hecho, la
      peticion **sigue** y el hueco queda en el log. Deshacer un venta porque no se pudo anotar es
      peor que la venta sin anotar.
    - **`audit_logs` es append-only** (trigger): una anotacion no se edita ni se borra. La
      **retencion** tiene su puerta: el comando `ops:audit-purge` pone la marca de sesion
      `app.audit_purge` y solo asi puede purgar.
    - La **retencion no es una sorpresa**: sin `--dias` no borra nada, sin `--force` **simula**, y
      por debajo de **365 dias se niega** (con o sin `--force`): un ano de auditoria tiene que
      poder revisarse.
    - **La pantalla** `/contabilidad/auditoria` filtra por accion, entidad, persona y fecha, y
      **no tiene edicion ni borrado**: solo se consulta.
    - Las escrituras que **mas se disputan** quedan anotadas: la **venta**, la **apertura**, el
      **cierre**, el **cobro a un cliente**, y la administracion (usuarios, roles, impresoras,
      destinos y agentes).
- [x] **F2-14** **Los backups y el scheduler.** **No hay nada**: cero coincidencias de `backup` en
  `app/`, `config/` y `database/`. `ops:backup`, `ops:restore`, **verificacion** de restauracion, y
  el **scheduler que hoy no existe** (`bootstrap/app.php` no declara `withSchedule`), que es donde
  vive el barrido de leases y el reintento de los trabajos. Dep: F2-08
    - **El backup se VERIFICA y se RESTAURA DE VERDAD.** Un fichero que `pg_restore --list` no puede
      leer no es un backup, y **se borra**: un backup roto en la carpeta ocupa el sitio del bueno.
      Y la prueba **restaura de verdad** sobre una base **propia** (restaurar pisa) y comprueba que
      los datos **vuelven**.
    - **El mismo codigo habla los dos idiomas**: `pg_dump` en el PATH (el servidor y la CI) o
      `docker exec` dentro del contenedor (un desarrollo con la base en Docker, donde el host no
      tiene ni `pg_dump`). Un backup que solo funciona en una maquina no existe el dia de la
      recuperacion, que es el unico dia en que importa.
    - **`ops:restore` exige `--force`**: restaurar pisa la base, y sin el flag no se hace NADA.
      Y un backup ilegible **no se restaura**: restaurar uno roto deja la base vacia, que es peor
      que no restaurar.
    - **La retencion tiene un suelo de 7 dias**: por debajo, la purga no borra nada. Un backup es la
      ultima linea de defensa, y si el reloj va mal el primero que se lleva por delante es el
      unico que hay.
    - **El plan esta en una clase** (`PosSchedule`), no en un closure de `bootstrap/app.php`:
      el planificador de Laravel llena los eventos cuando arranca la CONSOLA, asi que un test que
      lo mira en caliente depende del orden de los tests. Con el plan en una clase, el test monta
      **el mismo** plan y, ademas, se comprueba el plan REAL en un proceso aparte (lo que ve el
      cron).
    - **Lo que se programa**: el barrido de leases **cada minuto** (un agente que murio con un
      trabajo en las manos lo bloqueaba para siempre), el **backup cada noche a las 02:00** y la
      **purga de la auditoria cada noche a las 03:00**.
    - **Decision mia**: el **reintento automatico de los trabajos FALLIDOS no se programa**. Un
      fallo de impresion no distingue "no salio" de "salio a medias", y un reintento automatico
      puede **duplicar un ticket**. El reintento lo pide una persona (`DispatchPrintJob`), que es
      quien sabe si el ticket salio.
### Lo que NO entra en este corte (y por que)

- [x] **F3-33** **El AISLAMIENTO de la suite: que la CI este verde por CIERTO, no por el orden
  alfabetico.** Hoy la suite solo es verde por el orden de los directorios, y eso es una **bomba de
  relojería**. Dep: F3-29, F3-31
    - **F3-33 (PR #232, fusionada)**: el ayudante compartido (`token_csrf_de()`) pasa a `tests/Support/`
      (un ayudante que existe solo porque otro fichero estaba antes es un **accidente**, no un contrato) ·
      **ninguna prueba depende del estado que otra dejo** (los tests de saldos de apertura confirmaban filas
      que los del catalogo contaban) · y la suite corre en **DOS ordenes** (`phpunit.xml` y
      `phpunit.inverso.xml`), **los dos en verde** con los mismos 1 238 ficheros, y la CI corre **los dos**.

- [x] **F3-34** **Las TARJETAS DE REGALO: vender, recargar y pagar con ellas.** Las tablas ya estaban
  (la M15) pero no habia modelo, ni dominio, ni caja: existian y el negocio no las podia usar. Dep:
  F3-30, F3-31
    - **F3-34 (PR #234, fusionada)**: la verdad de la tarjeta es **su libro de movimientos** (`balance`
      es la cache ✅) · el **saldo es un PASIVO** de la tienda: vender y recargar son **ventas** y **pagar
      con la tarjeta no mueve el efectivo** (su dinero ya esta en la gaveta) · el pasivo de las tarjetas
      tiene **su propia cuenta** (el rol `liability` es el de los proveedores) · la **promocion** (lo
      concedido por encima de lo pagado) es un **gasto de marketing** y no un descuento, y **cuadra**
      (cobrado + promocion = el pasivo) · una tarjeta **no se borra, se cancela** (el defecto del legacy
      es estructuralmente imposible) · y puede ser **anonima** (su libro es el suyo, no el del cliente).

- [x] **F3-35** **El CORTE, ENSAYABLE: las cifras del legacy se sacan con un script y el dia se ejecuta.**
  Dep: F3-14, F3-15, F3-17, F3-20, F3-22
    - **F3-35 (PR #236, fusionada)**: las **cuatro familias** salen con un script (stock, clientes,
      proveedores, cuentas bancarias) y el **CSV que sale es el que el import acepta** (cinco columnas) ·
      la **aritmetica la hace el v2** (el `UNSIGNED` del legacy devuelve `0.0000` en un cliente con
      credito: un cero silencioso) · **lo que el legacy no tiene no se inventa** (el valor del stock va
      vacio y el comando sale con codigo 1) · el dia da un **veredicto** (se puede hacer / esto es lo que
      falta) y **avisa tambien de los interruptores que el dia no quiere** · el ensayo es
      **idempotente** · y se **arreglo el desfase falso** (el signo del neto estaba invertido: toda
      familia con credito a favor salia DESFIASADO, y en el corte eso es lo normal).

- [x] **F3-36** **El CATALOGO DEL LEGACY: los productos y sus precios pasan al v2.** No habia ningun
  camino: el dia del corte, el POS no tenia que vender. Dep: F3-35
    - **F3-36 (PR #238, fusionada)**: el catalogo trae las **definiciones** y sus **precios** ✅ y
      **nunca** las existencias ✅ (el stock es de los saldos ✅) · la identificacion es **por codigo** ✅
      (importarlo dos veces no duplica nada ✅) · el catalogo propio de la aplicacion **se traduce, no se
      copia** ✅ (las equivalencias son dato sembrado ✅) y lo que no tiene equivalencia **se dice en voz
      alta** ✅ · el **impuesto del legacy (18%) no coincide con el del v2 (16%)** ✅ y se avisa por
      producto ✅ · y el ensayo del corte **comprueba el catalogo** ✅.

- [x] **F3-38** **LAS CAMPAÑAS DE TARJETAS: un lote para una promocion, que se sigue.** Dep: F3-34
    - **F3-38 (PR #242, fusionada)**: una campana es un **lote declarado** ✅ (nombre, cuantas, el saldo que
      concede, la caducidad y **la categoria donde se carga su promocion** ✅) que **emite las tarjetas** ✅ ·
      **emitir no es vender** (no entra dinero ✅, no nace pasivo ✅, el saldo nace en cero ✅ y el estado
      `issued` ✅) · la **promocion se carga en la categoria de la campana** ✅ (no en la global ✅) · el
      **libro se lee con sumas** ✅ (un movimiento o dos ✅: los dos caminos dan las mismas cifras ✅) · se
      **sigue** (vendidas, dinero, promocion, pendientes ✅) y sale la **hoja de codigos** ✅ · y de paso, la
      **clave de cache del catalogo** lleva el nombre de la base ✅ (fin de las claves faltantes falsas ✅).

- [x] **F3-40** **El PAPEL DEL SALDO DE LA TARJETA: el documento que el cliente se lleva.** Dep: F3-34
    - **F3-40 (PR #246, fusionada)**: el papel es una **fotografia** del saldo ✅ (su verdad es el libro ✅:
      la suma de los movimientos ✅) → **no mueve** el saldo ✅ y dice **la fecha del dia de la tienda** ✅ ·
      **no parece un comprobante fiscal** ✅ (con la emision **encendida** ✅, la mercaderia dejo comprobante
      ✅ y la tarjeta **no** ✅: 0 -> 0 ✅) · el **codigo de barras es propio** ✅ (code 39, ANSI MH10.8M ✅,
      **sin dependencia** ✅) y **lo que se imprime se decodifica** ✅ (el oraculo tiene su propia tabla ✅) ·
      el cajero puede **escanearlo** ✅ (pagar con el numero escaneado ✅) · una tarjeta **anonima** ✅ no
      nombra a nadie ✅ y una **caducada** ✅ lo dice y conserva su saldo ✅ · y el papel es una clase **de solo
      lectura** ✅, no un array ✅.

| Fuera | Por que |
|---|---|
| El **adaptador del Portal del SENIAT** (~2 000 l) | **BLOQUEADO** por el **Manual Tecnico del art. 41 (O1)** y la **API del SENIAT (O4)**. El Manual puede cambiar el payload de raiz, asi que **no se escribe ni una linea** del adaptador antes de tenerlo en la mano |
| La **entrega del comprobante al cliente** (~700 l) | depende del adaptador, y del Hosting de los PDF |
| La **remision mensual y la contingencia D+1** (~900 l) | dependen del adaptador; las tablas (`fiscal_periodic_reports`, `fiscal_contingency_forms`) ya estan en el esquema y sin usar |
| El **agente LAN en .NET** (1 500-2 500 l, fuera de PHP) | decision tomada (.NET, servicio nativo), pero es otro lenguaje y otro repositorio. El corte 1 imprime **desde el servidor** (F2-06) |
| El **motor de reportes y los primeros reportes** (~3 300 l) | R7/R8/R9 **exigen el modulo de gastos y de banca**: hoy solo se escriben 2 de los 7 tipos de asiento, asi que "ingresos y gastos" daria ceros |
| El **modulo de gastos, ingresos y banca** (~2 000 l) | es la precondicion de los reportes anteriores |
| La **i18n** (~2 500 l, el 80 % extraccion mecanica) | no bloquea el uso; el texto de la UI esta en ingles y los `errorMsg` en castellano |
| La **configuracion por tienda y el selector de tienda** (~1 200 l) | `store_settings.auto_print` y `remote_printing` no los lee nadie, y un usuario con dos tiendas cobra siempre en la primera |
| El **corte con el legacy** (exportar e importar) | **no esta planificado en ninguna unidad** y es una decision del mantenedor: "sustitucion, no convivencia" |

### Los riesgos que este corte tiene

| # | Riesgo | Como se mitiga |
|---|---|---|
| R1 | El Manual Tecnico llega y cambia el payload | el adaptador se escribe **al final**, y todo lo demas es independiente del formato |
| R2 | Con canal externo hay que **revertir** "la venta reserva el control" | **F2-04 va antes** que el adaptador |
| R3 | El asiento de apertura rompe el saldo en curso | **F2-10**: el asiento antes que el snapshot; `esperado = solo en curso`; test de arqueo |
| R4 | Los permisos rompen pantallas que hoy funcionan | F2-01: por ruta **nuevas primero**; roles **antes** de los middleware; probar cada ruta con cada rol |
| R6 | El "ticket mudo": bytes que la impresora no soporta | F2-07: validar el **ancho** contra el contenido |
| R8 | El Z se sella con una aritmetica que luego cambia | el snapshot **y** una politica de correccion: una venta de un dia cerrado genera **una nota**, no una edicion |
| R10 | `opening_balances` sin certificar | **acto humano** (`certified_at` + `certified_by`): "no code can close that" |
| R12 | El test anti-pais es un proxy debil | crear `app/Providers/Fiscal/` y extender el test a verificar la ruta |
| R13 | El rango de control es de demostracion | `NumberSeries` ya falla con mensaje explicito; falta la **alerta** de rango agotado |
| R15 | `legacy` y `v2` con datos distintos y el mismo cliente | el corte hay que decidirlo **antes** de la Fase 2, no durante |

## Fase 3 - Cerrar el negocio

> La Fase 2 esta **completa**: 14 unidades (F2-01 a F2-14). El **corte 1 esta cerrado**: 179
> tareas cerradas y la suite en verde (719 tests / 10994 assertions). Y lo que queda no es el
> nucleo: es **la puerta de entrada**. Hay dominio bueno, probado y en verde, que el negocio
> **no puede usar**.
>
> **Decisiones del mantenedor**: el corte con el legacy **no migra el historico**
> (2026-11-22), el agente LAN es un **servicio .NET** fuera del corte (2026-11-12), y el
> **adaptador del Portal del SENIAT sigue BLOQUEADO** por el Manual Tecnico del art. 41 y la
> API del Portal.
>
> La exploracion completa esta en **`exploration-fase3.md`**. Cada unidad es **un PR**.

### El corte 2 — cerrar el negocio

- [x] **F3-01** **Las series y los perfiles fiscales en la UI.** Hoy solo hay **seeders**: **no se
  puede crear una serie, un perfil ni un proveedor en produccion**, y `PosContext` resuelve la
  **serie de las filas sembradas**. Sin esto, **instalar un cliente nuevo es una tarea de base de
  datos**: el corte 1 demuestra, no instala. Alta y baja de la serie de documento y de la de
  control, del perfil, del proveedor, de su entorno y de la inscripcion fiscal del emisor.
  Dep: 1.13, F2-02, F2-03
    - **La fila es el unico sitio** donde se cambia un dato fiscal: no hay codigo que tocar, y el
      perfil ya declara los tokens que el comprobante necesita (F2-02).
    - Mismo vocabulario que las demas pantallas: importes como **texto decimal**, fallo **422 con
      `{"errorMsg": ...}`** y permisos **declarados junto a la ruta**.
- [x] **F3-02** **La cola de impresion completa.** Cuatro huecos, y **ninguno es del canal**: (a)
  la **pantalla de agentes**, donde la revocacion y el restore existen **por API** y **la UI no los
  llama nunca** (el agente aparece solo como **lista de lectura** dentro de la pantalla de
  destinos); (b) el **estado del ticket en el POS**, porque el campo `print` viaja en la respuesta
  del cobro y `pos/index.tsx` **no lo consume**: el cajero ve "vendi" pero **no ve si el papel
  salio**; (c) el **Z** que ensena el estado de sus trabajos de impresion; y (d) el **heartbeat
  honesto**, que cuenta los trabajos en cola de **toda la tienda**, incluidos los de `browser` y
  `server_socket` y los que ese agente **no puede tomar**. Dep: F2-05, F2-07, F2-08, F2-09
    - La impresion es la **unica prueba** de que la caja entrego algo: si el papel no salio, el
      cajero tiene que saberlo **antes** de que el cliente se vaya.
    - El canal ya existe (dispatcher, maquina de estados, destinos, agente y sus cinco endpoints):
      lo que falta es **la puerta** (la UI) y la **honestidad** del conteo.
- [x] **F3-03** **La anulacion y la devolucion de ventas.** `FiscalIssuanceService::void()` y
  `DerivedDocumentService` **existen y solo los invocan tests**, y `SalesController` esta
  **declarado de SOLO LECTURA**. Sin esto **no hay devolucion de venta ni nota de credito**.
  Dep: 0.3.8, F2-04, 1.8
    - La anulacion **deja la venta sin efecto**, **repone el lote exacto** y **escribe el asiento**:
      es el P0 #15 del legacy en su forma correcta, no la venta historizada con importes viejos.
    - El numero **anulado no vuelve**: es la regla del correlativo (SNAT/2026/00093 arts. 8.2, 21,
      27).
- [x] **F3-04** **Las compras, los proveedores y las devoluciones de mercaderia.** `TransferService`
  y `LotReturner` son **dominio huerfano con test verde**: existen, funcionan y **el negocio no
  puede usarlos**. El ciclo de compras (alta con sus lotes, que es como entra el stock), los
  proveedores con su deuda y la devolucion de mercaderia son el hueco que queda.
  Dep: 0.4.5, 0.5.5, 0.5.7
    - El P0 #9 del legacy (borrar una compra revierte el stock de **un solo producto**) **se evita
      aqui**: la devolucion repone el **lote exacto** y la compra se revierte **completa**.
    - Sin compras **no hay costo real**: el inventario valorado no tiene contra que valorar.
- [x] **F3-05** **El cobro de cuotas.** `InstallmentService` **ya calcula el plan con el redondeo
  correcto** y **solo lo llama un test**. Los P0 **#2, #3 y #4** del legacy estan aqui, y **son los
  mas graves que quedan**. Dep: 0.6.7, 0.6.8, 1.4
    - El legacy actualizaba `installment_orders` y `selling_price` **sin `WHERE`**, y la cascada de
      cuotas corria sobre **8 tablas sin transaccion**.
    - Aqui el plan **es una fila**, la cascada va **en una transaccion** y cada cobro imputa **en su
      tienda** (el P0 #3 no se repite).
- [x] **F3-06** **La contingencia en papel y el QR como imagen.** `ContingencyService` y la tabla
  `fiscal_contingency_forms` **existen y no tienen puerta**: hoy **no se puede abrir un talonario de
  contingencia**, o sea que **un corte de red no tiene salida**. Y el QR **no se dibuja como
  imagen**: hoy es una cadena (`qr_content`) y no hay libreria de QR en `composer.json`.
  Dep: 0.3.9, 0.8.3
    - La conciliacion a **D+1** (registro de los documentos fisicos y remision de los PDF **al dia
      siguiente**) es la regla que ya esta escrita en 0.3.9.
    - El QR es la forma de **consultar el comprobante**, que hoy no existe (F3-12).
- [x] **F3-07** **Los gastos, los ingresos y la banca.** Escribe los **cuatro tipos de asiento que
  hoy NO se escriben**: `expense`, `bank_movement`, `refund` y `adjustment` (hoy solo se escriben
  `sale`, `sale_payment` y `opening_balance`, tres de los siete del catalogo). `expenses` es la
  **fuente de verdad del gasto** y las tablas **ya estan vacias** (`expenses`,
  `expense_categories`, `income_sources`, `bank_accounts`). Dep: 0.7.2, 0.7.3, 0.7.4
    - **Es la precondicion de los reportes**: sin esto, "ingresos y gastos" daria ceros y el PyG
      seria una mentira.
    - El P0 #8 del legacy (el gasto que suma a `total_deposit` en vez de `total_withdraw`) **esta
      resuelto por el diseno**: los saldos se derivan de los asientos.
- [x] **F3-08** **El motor de reportes.** **Depende de F3-07**: sin gastos, "ingresos y gastos" daria
  ceros. Ventas por periodo, producto y cajero; IVA por alicuota; PyG; libro de caja; aging de
  clientes; inventario valorado; arqueo; Z por periodo; y la **exportacion**, que hoy **no existe**.
  Dep: F3-07, F2-10, F2-11
    - El dato ya esta: `sales`, `sale_totals`, `sale_payments`, `ledger_entries`/`ledger_lines`, el
      snapshot de la alicuota y el Z sellado.
    - Hoy el **unico** reporte es el de stock bajo (1.5): un POS que no ensenia como va el mes no lo usa
      un dueno.
- [x] **F3-09** **El correlativo fiscal atomico y el outbox de la emision.** Dos huecos que el corte 1
  dejo. (a) `NumberSeries::reserve()` hace el `UPDATE ... RETURNING` y el `INSERT` de la traza en
  **dos sentencias** y el llamante decide la transaccion: en el camino fiscal la reserva se hace
  **fuera** de la transaccion, asi que un fallo posterior **quema el numero sin dejar traza**. (b) La
  emision fiscal (T2) ocurre **FUERA** de la transaccion de la venta y **sin outbox**: si el proceso
  muere entre el commit y la emision, la venta queda **sin comprobante y sin trabajo pendiente**, y el
  reintento es **manual**. Dep: 0.3.3, 0.6.6, F2-04
    - El patron de un outbox **ya existe** en este repositorio: `sms_messages` (M25).
    - El correlativo es lo que **no se puede recuperar** (SNAT/2026/00093 arts. 8.2, 21, 27): un hueco
      en la traza es un hueco **definitivo**.
- [x] **F3-10** **El registro del agente que no pisa el token de otro, y la idempotencia del
  resultado.** `PrintAgentController::register()` busca primero por `instance_id` y, si no hay fila,
  **busca por NOMBRE**: cuando la fila encontrada tiene otro `instance_id`, **la reemplaza**, y dos
  agentes con el mismo nombre en la misma tienda **se pisan** (el segundo **invalida el token del
  primero sin auditoria**). Y un `result` reenviado tras un lease vencido **cae en
  `claimed`/`printing`** y **devuelve 422** en vez de ser un no-op: la idempotencia depende del estado,
  y el agente que **si** imprimio el papel se lleva un error. Dep: F2-09, 0.8.4
    - **Ahora** es, porque el cliente .NET viene despues: arreglar el contrato **antes** de que exista
      el cliente es mas barato que hacerlo reimplementando el rodeo en otro lenguaje.
    - El canal endurecido de la Fase 2 (argon2id, revocacion definitiva, rotacion con ventana de
      gracia) ya esta: faltan estas dos cosas.
- [x] **F3-11** **El selector de tienda y la configuracion por tienda completa.**
  `PosContext::resolveStore()` elige **SIEMPRE la primera tienda** del usuario: un usuario con dos
  tiendas **cobra siempre en la primera**. Y de las **17 columnas** de `store_settings` solo **2 tienen
  puerta** en la UI (los dos umbrales de la Fase 2): `auto_print` y `remote_printing` las **lee** el
  sistema, y las demas **no las edita nadie**. Dep: 1.1, F2-13b
    - **Una columna que nadie puede cambiar son datos que nadie posee**, y **una tienda que no se puede
      elegir no es una tienda**.
    - `auto_print` ya decide si el ticket se encola: se lee de una fila que el operador **no puede
      corregir**.
- [x] **F3-12** **La entrega del comprobante al cliente.** El contrato ya tiene `deliver()` y los
  modelos de destino (`DeliveryRecipient`) y de acuse (`DeliveryReceipt`); el proveedor local **lanza**.
  Dep: 1.8, F2-05
    - **Ojo: la entrega por correo o por consulta publica NO depende del adaptador del Portal**:
      depende de **donde se hospeda el PDF**, y eso es **una decision nuestra**. El adaptador del Portal
      sigue **bloqueado**; **la entrega no**.
    - Se dijo que dependia del adaptador cuando **no** es cierto, y esa confusion es hoy **la mas cara
      del plan**: bloquea una unidad que se puede escribir ya.
- [x] **F3-13** **La i18n.** El copy de la UI esta en **ingles hardcodeado** y los `errorMsg` en
  **castellano**, en la misma aplicacion. Las tablas `languages`, `language_translations` (M25) y
  `number_formats` (M01) **existen y no se siembran ni se consultan**. Dep: 0.1.6, F2-01
    - **No bloquea el uso: es calidad**. Entra **al final** porque es **mecanica** (el 80 % es
      extraccion) y porque el esquema **ya esta pagado**: el coste es el trabajo, no las tablas.
    - `number_formats` es el sitio donde deberia vivir el formato de fecha y de numero que el renderer
      hoy escribe a pelo (`d/m/Y`, `h.i.s`).
    - **F3-13a (PR #187, fusionada)**: el motor (el **catalogo es la base** y lo resuelve un
      servicio propio, el idioma activo es el del **usuario**, la prop `i18n` y el `t()`) y las
      pantallas del **MOSTRADOR** (POS, ventas, caja del dia), con el **escaner que ata el
      catalogo y el codigo** en las dos direcciones: cuando el copy pasa de codigo a dato, nada
      lo ata, y una clave sembrada que se pierde se ve en la pantalla sin que la suite se entere.
      **F3-13b queda**: el backoffice, los `errorMsg` de los controladores, los formatos de fecha
      de `number_formats` y el escaner de literales que cierra la red.
    - **F3-13b (PR #189, fusionada)**: los mensajes que el **BORDE** escribe al usuario pasan al
      catalogo (97 claves mas) y el formato de fecha y hora del comprobante sale de la **fila** de
      `number_formats` (del pais de la tienda), no de un literal: el papel sigue imprimiendo
      `04/11/2026` y `03.12.04 p.m`. El escaner ve las **siete** formas de escribir un mensaje (no solo
      `errorMsg`) y por eso encontro lo que la revision no veia: un mensaje en castellano que
      llegaba al usuario por un camino y por otro en el idioma del catalogo. **F3-13c queda**: el
      backoffice y el escaner de literales que cierra la red.

### Lo que NO entra en este corte (y por que)

- [x] **F3-14** **El corte con el legacy, preparado.** El historico **NO se migra** (decidido el
  2026-11-22) y la **fecha se decide AL DESPLEGAR**, cuando el cliente certifique los saldos.
  Lo que esta unidad deja **listo** es lo que hace que ese dia sea **mecanico** y no una
  discusion: el **checklist** de los cuatro saldos que hay que certificar (stock por tienda y
  producto, saldo y deuda por cliente y proveedor, saldo de caja por cuenta y tienda), la
  **guia** de la ventana de solo lectura del legacy, el **material de aviso** al cliente y al
  contador (que a partir del corte el historico esta en el sistema viejo, y que **no se
  mezclan bases**), y el **apagado** del `sync.php` del legacy **el mismo dia** que se enciende
  el nuevo servicio, **nunca antes**. Dep: F3-04, F3-05, F3-07
    - **La unicidad de la serie la comprueba la aplicacion, no la base**: dos POST simultaneos con el
      mismo papel pueden crear dos series, y el resolvedor se queda con la primera. El indice UNIQUE
      sobre `(store_id, fiscal_profile_id, series_role)` es el arreglo, y es un cambio de esquema del
      dominio fiscal.
    - **`fiscal_series.provider_id` se puede editar y NADIE lo lee**: el dominio resuelve la imprenta
      por `fiscal_profile_environments.provider_id`. Un campo editable que no cambia nada es una
      trampa, asi que tiene que dejar de editarse o el dominio tiene que empezar a leerlo.
    - **El cajero ve QUE el papel no salio y POR QUE, pero no ve el estado real de su ticket**
      (`printed`/`failed`): la cola entera es de `printing.read`, que el cajero no tiene. Es una
      **decision de negocio pendiente**: o se le abre la cola, o se le da una pantalla propia con el
      estado de SUS tickets.
    - **`print_jobs` no tiene ninguna FK a la venta**: el unico vinculo es `cash_close_id` (para el Z).
      Por eso el estado *duradero* del ticket de una venta no se puede enseñar en la ficha de la
      venta. Cerrarlo es una **migracion** (FK e indice).
    - **Levantar una revocacion invalida el token anterior**, asi que un agente al que se le levante
      tiene que **volver a registrarse** para volver a imprimir. Quien espere que "levantar" lo
      reponga se queda con un agente mudo: el dialogo de la pantalla lo dice.
    - **El saldo a favor del cliente NO tiene cuenta contable.** El libro del cliente lo soporta
      (`balance()` es la suma con signo y `due()` es `max(0, saldo)`, y el docblock lo dice literal), pero
      el **plan de cuentas solo tiene cinco roles** (`cash`, `receivable`, `revenue`, `tax_payable`,
      `equity`) y **no hay pasivo para el credito a favor**. Por eso la anulacion **no escribe el asiento
      de reversa**: uno que acreditase la caja cambiaria el saldo del dia, y uno que dejase el dinero en el
      cajon necesita una cuenta que no existe. **Mientras tanto el libro del cliente y el libro contable
      DIFIEREN.** El tipo de asiento `refund` ya existe: lo que falta es la cuenta, y anadir un rol al plan
      es una migracion de otra unidad.
    - **El dato NO distingue "no salio" de "salio y el reporte fallo"**: `markFailed()` acepta los dos
      origenes y deja la misma fila (el origen se borra), el controlador del agente **promueve a
      `printing` antes de fallar** (destruye el unico rastro) y `markPrinting` ocurre **ANTES** de
      escribir los bytes. Por eso la pantalla de tickets del cajero **no tiene boton de reimprimir ni de
      reintentar**: un boton que puede duplicar un ticket es peor que un boton que no existe.
    - **La matriz de roles SE APLICA, no se anade**: el seeder **borra** los vinculos que no esten en la
      matriz. Si alguien siembra con una version antigua del seeder, `printing.own` desaparece del cajero y
      su pantalla le da 403. La matriz es un contrato en dos sitios.
    - **`created_by IS NULL` es mas ancho que "mis companeros"**: cualquier trabajo sin actor (un proceso
      de fondo, o el de un cajero borrado, porque el FK es `nullOnDelete`) lo ve **todo** usuario de la
      tienda. Es una decision de visibilidad de datos, no un descuido.
    - **El comprobante imprimible de la nota de credito no se ofrece**: `ReceiptTemplate` lee el token
      `document_denomination`, asi que el papel de la nota diria "Factura". Es un hueco del **dominio
      fiscal**, que esta unidad no toca.
    - **Dos decisiones de negocio sin tomar**: (a) si anular una venta de un dia **cerrado** exige
      reabrirlo (la regla del legacy dice que si; la anulacion no escribe asiento ni toca la caja, y sus
      efectos caen hoy, no el dia de la venta); y (b) si el **cajero** puede anular su propia venta, o solo
      el contador (hoy solo el contador: `sales.void`).
    - ⚠️ **LA LECTURA DE VENTAS NO FILTRA POR TIENDA (preexistente, y es una fuga)**: `/ventas` y
      `/ventas/{id}` devuelven ventas de cualquier tienda, asi que un cajero de la tienda 1 ve las
      ventas de la tienda 2. Las **escrituras** si lo guardan con `StoreAccess`, asi que el problema
      es de solo lectura, y la propiedad `sale.void_request` **hereda ese filtro**. Es una unidad
      propia y **no puede esperar**: es el unico agujero de multitienda que queda abierto.
    - **Una solicitud de anulacion NO se puede rechazar ni cancelar**: no hay endpoint para ninguna de
      las dos cosas y no hay estado "rechazada". Si el contador no esta de acuerdo, la solicitud
      **se queda pendiente para siempre**. Y **una solicitud que nadie atiende tampoco caduca**.
    - **El motivo del cajero no se puede reescribir**: si el contador discrepa, su texto solo queda en
      la auditoria (`voided_by_reason`), no en el motivo de la nota de credito. Es trazabilidad, pero
      conviene saberlo.
    - **Reorden 404/422 en la anulacion**: una venta inexistente **sin motivo** ahora responde 404 y no
      422. Es mas correcto (un 404 no filtra nada), pero es un cambio de contrato observable.
    - ⚠️ **LA BOMBA DE RELOJERIA (ARREGLADA, pero el testigo tiene que quedarse)**: la suite fallaba
      **entre las 00:00 y las 04:00 UTC**, porque los fixtures usaban la fecha de la **aplicacion**
      (UTC) donde debian usar la **fecha de negocio de la tienda** (`America/Caracas`, el dia
      anterior). Produccion lo hacia bien (`PosContext::businessDate()`); los fixtures mentian. Y lo
      peor: la guarda del dia cerrado comparaba el `sale_date` de la venta con el `business_date` de
      la caja, o sea **dos dias distintos**, asi que el test pasaba **por el motivo equivocado**
      cuando las fechas coincidian. **El testigo** es `test_la_fecha_de_negocio_es_la_de_la_tienda_y_
      no_la_del_servidor`: **congela el reloj** y **mueve la zona del servidor a `Pacific/Kiritimati`**
      (UTC+14), porque mover solo la zona NO basta (dos offsets distintos siempre coinciden en la
      fecha durante una parte del dia, y el test seria una loteria). **Quien toque una fecha en un
      fixture, que mire ese test.**
    - **`PosContext::timezoneOf()` y `businessDateOf()` duplican `SaleVoidController::zonaDeLaTienda()`**:
      la resolucion de la zona de la tienda sigue en dos sitios. No se unifico porque es otro fichero
      y otra unidad.
    - **`PosContext::issuedAt()` paso de `DateTimeImmutable` a `Carbon::now($tz)`**: mismo instante y
      zona en produccion y microsegundos conservados, pero es un cambio **en el nucleo** a cambio de
      poder **congelar el reloj** en las pruebas.
    - **`PermissionFixture::documento()` sigue con `issue_date = now()`** (latente): la produccion dice
      `issue_date = sale.sale_date`. No rompe nada hoy.
    - **`PosScreenTest` y `PosProductSearchTest` tienen `America/Caracas` escrito a mano** (latente):
      deberian resolver la zona de la tienda.
    - **El rechazo no se ofrece en la cola**, se rechaza desde la ficha de la venta (donde esta el
      motivo de la peticion). Anadirlo a la cola es una unidad aparte.
    - **La peticion atendida se queda en `pending` en la tabla** y su estado efectivo se deriva de
      `sales.status`: "hecha" no es un estado de la peticion, es un hecho de la venta.
    - ⚠️ **El ambito del rol superusuario se puede acotar, y recorta a TODOS los consumidores**:
      `RoleAdministrationController::updateStores()` **no excluye al rol superusuario** (solo lo hace
      `updatePermissions()`). Un administrador puede dejarle al superusuario un ambito, y `scopeIds()`
      lo recortaria a **todo**: la caja, el POS, las dos colas y la lectura de ventas. Es el mismo
      patron que el del ambito que si se excluye en los permisos. Es una unidad aparte.
    - **La lectura es mas ancha que la escritura**: una tienda dentro del ambito del rol pero **sin**
      vinculo `user_stores` activo es **legible pero no escribible**. Es consecuencia del criterio
      (`scopeIds()` es el ambito del ROL y `StoreAccess` exige ademas el vinculo del usuario), y
      **reduce** la exposicion (antes: todas las tiendas). Documentado, no "arreglado", porque
      inventar otro criterio seria romper la caja.
    - **El scope solo protege `Sale`**: cualquier otra tabla por tienda leida con Eloquent sigue sin
      acotar. `StoreScope` es generico (`store_id`), asi que adoptarlo es **una linea por modelo**.
    - **Sin sesion no hay filtro** (un comando de consola ve todas las ventas): es lo correcto, porque
      la consola no pregunta en nombre de nadie. En web la pantalla exige sesion.
    - ⚠️ **EL INGRESO COMPARTE TIPO CON EL TRASPASO**: se asienta como `bank_movement` porque el catalogo
      de tipos es un conjunto **cerrado de siete** y no hay tipo "ingreso". Se distinguen por su
      **contrapartida de ingreso** y por su `reference_type`. **F3-08 tiene que separar los ingresos por
      cuenta o por `reference_type`, NO por `entry_type`.**
    - ⚠️ **EL ROL `liability` ES OPCIONAL, ASI QUE LA DEUDA DE F3-03 SOLO SE CIERRA SI LA TIENDA LO TIENE
      ASIGNADO**: sin cuenta de pasivo **no se escribe la reversa**, y el libro del cliente y el contable
      **siguen difiriendo**. La anulacion **no falla** (es un hecho fiscal, no una cuenta): responde con
      un `warning` y la auditoria registra `reversal_written: false`. **Decision pendiente del
      mantenedor**: ¿la anulacion **exige** el rol (422) o el rol es **obligatorio** en el plan? (El rol
      `equity` se hizo opcional en la F2-13b, pero su ausencia no dejaba dos libros que se contradicen.)
    - **La reversa presupone que el cliente pago en la misma cuenta `cash` del plan**: si una tienda
      cobrara con tarjeta a otra cuenta, el espejo moveria la linea de esa cuenta al pasivo (mismo
      criterio, distinto saldo).
    - **La ficha de la venta no enseña la reversa**: el asiento original y la reversa (`refund`) solo se
      ven en el libro. Lo enseanan F3-08 (reportes) o una unidad de la ficha.
    - **No hay cuentas de demostracion separadas** para "credito a favor" y "deuda a proveedor": el rol
      `liability` es uno y la demostracion lo apunta a `2100000`. La deuda a proveedor la escribira
      F3-04, que puede apuntar el rol a la cuenta que use.
    - **No hay pantalla de libro mayor ni de saldos de cuentas bancarias**: son reportes de F3-08.
    - ⚠️ **MONEDAS MEZCLADAS SI EL AMBITO CRUZA PAISES**: los totales suman y la moneda que se ensena es
      la de la **tienda activa**. Hoy el v2 es Venezuela-default, asi que no pasa, pero es una
      **suposicion y no una garantia**: una tienda con otra moneda (Bs. y USD) en el mismo ambito
      sumaria monies distintas. Es un agujero de los reportes.
    - **SIN PAGINACION, Y POR ESO EL PAYLOAD PUEDE DISPARARSE**: el inventario valorado manda **una capa
      por lote**, las ventas por producto **todas** las filas y el aging **todos** los movimientos de
      todos los clientes del ambito (un saldo es acumulado: no se puede filtrar por fecha sin mentir).
      Con una cartera grande, el Inertia es pesado. Y el CSV se materializa entero en memoria.
    - **LOS TRAMOS DEL AGING NO EXISTEN** (`0-30`, `31-60`, ...): ni el repo ni el legacy tienen esa
      regla escrita, asi que el reporte da la **antiguedad en dias** y las cargas abiertas una a una
      (con cobertura FIFO). Quien quiera los tramos, los agrupa: es una regla de negocio.
    - **EL INVENTARIO VALORADO ES UNA FOTO**: no hay historico de valoraciones, asi que el reporte no
      tiene periodo.
    - **LAS TRES COLUMNAS COMPARATIVAS DEL LEGACY** (`este mes` / `este ano` / `acumulado`) **no estan**:
      el filtro de periodo cubre cada ventana por separado, pero **no en la misma pantalla**, porque
      reproducirlas tal cual las ancla a "ahora" y no al periodo pedido. Es una pantalla comparativa
      aparte, no el PyG.
    - **El "PDF" es la pagina Inertia imprimida** (boton Print + `@media print`), no una vista blade
      duplicada: duplicar diez tablas en blade es crear una segunda verdad.
    - **La UI no deshabilita el editor de ambito en un rol global**: el boton "Save stores" sigue ahi y
      el servidor responde **422 con el motivo**, que la UI ya muestra. Ocultarlo exigiria un prop
      `has_global_scope` en el show y los tipos TSX: es otra unidad, y lo que pedia el issue es que el
      **422 diga por que**, no que el boton desaparezca.
    - **`RoleAdministrationController` importa `Database\Seeders\PermissionSeeder`** (app → seeders):
      es un acoplamiento raro, pero `Database\Seeders` esta en el autoload de composer (**no** dev), asi
      que en `--no-dev` sigue disponible, y ya existe el mismo acoplamiento en `SmokeSaleCommand`.
    - **La unica escritura de la API que responde con error Y cambia estado**: pedir el ambito de un rol
      global responde 422 y **ademas limpia** las filas que tuviera. Es deliberado (esas filas son un
      ambito invalido) y queda auditado, pero es un patron que hay que conocer.
    - **El sembrador borra las filas de `role_store_scopes` de los roles globales**: repara el recorte
      que dejo el agujero, pero cambia el estado de una base ya sembrada con `db:seed`.
    - ⚠️ **EL CRITERIO DEL "EFECTIVO" USA LA CUENTA `cash` ACTUAL DEL PLAN**: si una tienda cambia su
      cuenta de caja **despues** de la venta, el espejo no sustituye la linea de la caja antigua. Es la
      salvedad preexistente, pero **ahora tambien afecta a cuando se bloquea la anulacion** (una venta
      cobrada con la caja de antes no se detectaria como "necesita pasivo").
    - **DOS CONJUNTOS DE ROLES**: `obligatorios()` es el plan completo (**cinco**) y `delCobro()` es el
      cobro (**cuatro**). ⚠️ **`obligatorio` significa "el plan completo lo declara", NO "sin el rol la
      tienda no cobra"** → el camino del cobro (`ChartOfAccounts::plan()`) sigue exigiendo solo los
      cuatro. Quien añada un rol a `obligatorios()` creyendo que bloquea el cobro se equivoca: por eso
      la pantalla separa los dos huecos (`missing_roles` y `missing_charge_roles`).
    - ⚠️ **PIE DE TIJERA EN EL CATALOGO SEMBRADO**: `2110000` (Impuesto por pagar) tambien es de tipo
      pasivo, y **asignarle el rol `liability` cambia su rol** (un rol por cuenta) y deja el plan sin
      `tax_payable` → **la tienda dejaria de cobrar**. La pantalla lo avisa, pero es real.
    - **NUEVO MODO DE FALLO PARA EL CAJERO**: una tienda sin pasivo no puede anular una venta cobrada
      hasta que alguien asigne el rol. Es la decision pedida, pero es un bloqueo visible para el
      mostrador.
    - ⚠️⚠️ **EL COSTE DE LAS EXISTENCIAS NO ESTA ESCRITO EN NINGUN SITIO (la deuda mas grande del repo)**:
      el asiento de una **venta no tiene linea de coste** y el plan no tenia ningun rol donde la venta
      acreditara el inventario. **La cuenta de inventario solo crece con compras y NO CUADRA con el
      stock**: la devolucion al cliente repone el lote (el stock vuelve) pero **no acredita las
      existencias** (la cuenta no). El **informe de inventario valorado (F3-08) mide el stock, no la
      cuenta**. Cerrarlo necesita una regla: **que cuenta se acredita al vender y cual se debita al
      reponer**.
    - ⚠️ **EL IMPUESTO DE LA COMPRA NO TIENE DONDE IR**: el motor de impuestos es el de los **documentos**
      y una compra todavia no tiene documento fiscal, y el plan no tiene rol para un **IVA descontable**.
      Los campos de impuesto quedan **en cero y declarados**, en vez de calcular una cifra sin destino.
    - ⚠️ **LAS TRANSFERENCIAS ENTRE TIENDAS SIGUEN SIENDO DOMINIO HUERFANO** (`TransferService`, con
      test verde y solo lo invocan los tests): no cabian en la unidad. Falta la pantalla, el **asiento**
      de la transferencia (no hay rol ni regla para el stock en transito) y el wiring.
    - **LOS PAGOS AL PROVEEDOR NO ESTAN ESCRITOS**: el esquema **no tiene libro de proveedores** (el
      mini-libro es de clientes) y no se invento. La **formula del saldo ya resta** `purchase_payments`,
      asi que hoy es un cero: falta el metodo que escribe el pago, su asiento (DEBE pasivo / HABER caja o
      banco) y la **regla de la caja** (pagar en efectivo sale de una caja ABIERTA).
    - ⚠️ **`LotReturner` USA `(float)` PARA LA CANTIDAD** (heredado de la Fase 0.5.5): un `float` en una
      ruta de dinero, con riesgo de redondeo en cantidades fraccionarias.
    - **`quantity_consumed` ES EL UNICO CONTADOR DE SALIDA DE UN LOTE**: la anulacion y la devolucion al
      proveedor lo suben tambien. La aritmetica es correcta, **el nombre del contador miente**.
    - **LA COMPRA NO ACTUALIZA `product_stores.purchase_price`**: si el negocio espera que el ultimo precio
      de compra actualice el catalogo, es un hueco.
    - **SE ACTUALIZARON 6 TESTS DE OTRAS UNIDADES** (4 contaban roles: 6 → 7, y 2 contaban tipos de
      asiento: 7 → 8). **Las reglas de negocio no cambian** (los cinco roles obligatorios y los cuatro del
      cobro son los mismos), pero es el punto del diff mas conviene revisar.
    - ⚠️ **EL PLAN DE CUOTAS NO COMPRUEBA EL LIMITE DE CREDITO (decision a revisar)**: el cobro **no** puede
      bloquearlo (un cobro **baja** la deuda, y el limite bloquea lo que la **aumenta**), pero **el ALTA del
      plan no lo comprueba**, asi que **el interes puede dejar al cliente por encima de su limite** sin que
      nadie lo bloquee. El razon para no bloquearlo es que el plan **no es una venta**: es el calendario de
      una deuda que ya existe, y bloquearlo dejaria a un cliente que ya debe mas de su limite **sin poder
      acordar como pagar**. **Una linea si el negocio lo decide al reves.**
    - **El interes va a la cuenta de INGRESOS** de la tienda: el repositorio **no tiene rol de ingreso
      financiero** y anadirlo tocaria un conjunto cerrado. Si el negocio quiere una cuenta propia para los
      intereses, hace falta un rol nuevo.
    - ⚠️ **EL COBRO DE CUOTA ES EN EFECTIVO**: el tipo `sale_payment` debita la **cuenta de efectivo** y ahi
      no cabe otra cuenta sin cambiar el tipo de asiento (conjunto cerrado). Un cobro por tarjeta o desde el
      banco **no existe**.
    - ⚠️ **LA ASIMETRIA DEL COBRO**: el **cobro suelto** del cliente (`CustomerController::cobro`) **NO exige
      caja abierta**, y el de cuota **si**. Es un hueco del cobro suelto, no de las cuotas.
    - **NO HAY PAGO PARCIAL NI COBRO DE VARIAS CUOTAS A LA VEZ**: no hay regla escrita y no se invento.
      `paid_amount` queda preparado para un futuro pago parcial.
    - ⚠️ **`adjustment` SIGNIFICA AHORA DOS COSAS**: el **espejo** de la anulacion (F3-07) y el **interes** de
      las cuotas (aqui). Los distingue el `reference_type`, pero la regla de F3-07 ("el ajuste es el espejo
      del asiento original") **ya no se cumple en todos los casos**.
    - ⚠️ **`CatalogHttpJourneyTest` USA `token_csrf_de()`, QUE ESTA DEFINIDA EN OTRO FICHERO**
      (`PosHttpJourneyTest`): una dependencia **preexistente** entre ficheros de test que **rompe cualquier
      troceado** que separe esos dos. No se ha tocado (es de otra unidad).
    - **NO HAY ANULACION NI BORRADO DE UN PLAN**: el legacy tenia un DELETE en cascada sobre 8 tablas; un plan
      se marca, no se borra, y **no hay regla escrita** de cancelacion ni de devolucion del interes ya
      reconocido.
    - **La devolucion de la mercaderia de una venta a plazos** y su efecto en el plan: es el modulo de
      devoluciones (F3-04) y las reglas de interaccion no estan escritas.
    - ⚠️ **EL QR SIGUE SIENDO SOLO TEXTO (y el hueco tiene ALARMA)**: el contenido ya existe
      (`LocalPrinterProvider::contenidoQr()` → los tokens que declara el perfil: por defecto el numero de
      documento y el de control) y el comprobante lo imprime como texto; lo unico que "dibuja" un QR es el
      renderer ESC/POS, que lo rasteriza **en la impresora termica**, no como imagen. **`composer.json` no
      declara ninguna libreria de QR**, y anadirla es una **decision del mantenedor** → **no se anadio
      ninguna**. El hueco queda **escrito en codigo**: un test falla el dia que entre una libreria para
      avisar de que hay que dibujar la imagen. ⚠️ **Y el QR NO es requisito legal**: no aparece en
      ninguna de las dos providencias. Y el **papel de contingencia NO lleva QR**, porque no es un
      documento fiscal y no tiene numero que codificar.
    - ⚠️ **LA TRANSMISION DE LOS PDF** a la imprenta digital o a la API del SENIAT (F1 art. 7) y la
      **notificacion escrita a la Gerencia Regional** (F2 art. 16) siguen **dependiendo del adaptador**,
      bloqueado por el Manual Tecnico. La pantalla lo dice.
    - ⚠️ **LA HOJA ES A4 Y NO VA POR LA COLA ESC/POS** (es una hoja de declaracion para el expediente, no
      un ticket): se imprime desde el navegador, asi que **una impresora termica de 80 mm no la puede
      sacar**.
    - **El rango usado ASSUME documentos consecutivos** (la imprenta los numera seguidos): un formulario con
      un documento saltado se reportaria de mas.
    - **`failed_issuances_at_open` ES UNA INSTANTANEA**: una venta reintentada con exito despues no lo
      cambia (deliberado, pero puede leerse como desactualizado).
    - **El boton "Remit" falla el mismo dia** con 422 (la regla es D+1); la pantalla lo dice, pero el
      operador todavia puede pulsarlo.
    - **La alarma del QR da FALSO POSITIVO** si entra un paquete con "qr" en el nombre para otro
      menester (el mensaje dice que hacer).
    - ⚠️⚠️ **LA VENTA QUE MURIO NO TIENE TICKET IMPRESO**: el ticket se encola **despues** de T2
      (`CheckoutPrintQueue`), asi que la venta cobrada sin comprobante se queda **sin papel**. Y el
      reproductor **no lo encola**, porque las ventas en `fiscal_failed` ya lo tienen (encolarlo otra vez
      les daria DOS tickets). ⚠️ **El hueco real es que el reproductor NO SABE si el ticket ya se
      encolo**: hace falta una marca, o mirar si el trabajo existe.
    - **UNA VENTA PENDIENTE SE VE COMO `not_emitted`** (el vocabulario fiscal es cerrado:
      `issued | failed | not_emitted`): el operador **no ve que hay trabajo pendiente**, solo lo ven el
      reproductor y el log.
    - **SI EL INTERRUPTOR SE ENCIENDE TRAS UN MES APAGADO, SE EMITEN TODAS LAS VENTAS PENDIENTES**
      (avalanchas de recibos). ⚠️ **las del interruptor apagado no**, porque no tienen borrador.
    - **El borrador que escribe T1 y el que escribia T2 dependen de los MISMOS datos** (`sale_totals`,
      la serie, el perfil): si alguno cambiara, divergirian (hoy son identicos, verificado).
    - **El coordinator conserva su camino de "crear el borrador"** para las ventas que no vienen del
      checkout (ventas directas de los tests): es un camino de reserva, no el normal.
    - ⚠️ **EL TROCEADO DE LA SUITE ES FRAGIL**: `ChartOfAccountsLifecycleTest` y `ConcurrencyHarnessTest`
      encuentran residuos de `audit_logs` del trozo anterior, y `Audit + Database` se cuelga. Son fallos
      **preexistentes** (reproducidos en `main` con `git stash`), **no de esta unidad**, y **la CI los
      pasa porque corre la suite entera**. ⚠️ **Cualquier troceado futuro los va a golpear.**
    - ⚠️⚠️ **CARRERA EN EL REGISTRO DEL AGENTE (un 500 real)**: dos registros simultaneos de la
      **misma** instalacion chocan con el indice unico `(store_id, instance_id)` → **500**. Hoy se
      autocura con el reintento del cliente, pero **un 500 no lo arregla el backoff: lo hace peor**.
      El arreglo es un `INSERT ... ON CONFLICT DO NOTHING` o un **upsert atomico**, y **⚠️ SI ES
      TESTEABLE**: dos inserts seguidos en un test provocan el choque. ⚠️ **Queda como deuda con la
      via escrita**, no como "imposible de testear".
    - **LA CUSTODIA POR HASH**: una reimpresion tiene los **mismos bytes** → mismo hash → un agente que
      recibio la reimpresion podria cerrar el trabajo original. Impacto bajo (es el mismo documento).
    - **El research dice `409` para el conflicto del registro y la unidad usa `422`** (con
      `status:"conflict"` como discriminador): es una discrepancia deliberada, pero **esta escrita**.
    - **La consola es una SEGUNDA PUERTA** con acceso al servidor: quien tenga shell puede levantar una
      revocacion (mismo nivel de confianza que la base).
    - **Dos agentes con el mismo nombre** en la pantalla: los distingue el `instance_id`, que la UI
      muestra.
    - ⚠️⚠️ **CAMBIAR LA ZONA HORARIA MUEVE EL DIA DE NEGOCIO A MITAD DEL DIA**: las ventas ya escritas
      conservan su fecha, y la guarda del dia cerrado compararia **dos dias distintos**. La pantalla lo
      avisa, pero **el aviso no es una proteccion**: hace falta una regla (⚠️ **prohibir el cambio con
      ventas abiertas**, o **retroceder el dia de negocio** de las ventas afectadas) y esa regla es
      **de negocio**.
    - **`stores.fiscal_profile_id`**: **se lee** (`StoreFiscalProfileResolver`) y **nadie lo edita**
      (hueco declarado). No tiene puerta porque **que pasa con las series y los documentos ya emitidos
      de la tienda al cambiar su perfil fiscal es una regla FISCAL** (el `AGENTS.md` es explicito:
      *"turn it off, never renumber"*).
    - **La sesion se lee dentro del `PosContext`**: hoy solo hay usuario en peticiones web, pero un
      **worker de cola** con `userId` haria una consulta a `sessions`. Mitigado con `$userId !== null`.
    - **El prop compartido cuesta 2 consultas por pagina** (tienda activa + permitidas). Medible; si
      molesta, se cachea por peticion.
    - **SI EN EL FUTURO LAS LISTAS DEBEN SEGUIR A LA TIENDA ACTIVA**, el cambio esta en
      `StoreScope::tiendasDelAlcance()` y `ReportScope::fromContext()`, y **rompe**
      `MultiStoreSalesReadTest` y el docblock de `ROLES_DE_ALCANCE_GLOBAL`. Esta escrito en los dos
      sitios.
    - **La sesion es una**: un usuario con **dos pestanas en tiendas distintas** no puede tener las dos
      a la vez. Es el mismo limite que el legacy.
    - **Las 13 columnas de `store_settings` que NADIE LEE** quedan sin puerta, a proposito (un campo
      editable que no cambia nada es una trampa). Y **la lista de tiendas** (crear, renombrar,
      desactivar) es la administracion de una tienda, no su configuracion: es otra unidad.
    - ⚠️ **EL LEASE CAMBIA LA ENTREGA DE "A LO MAS UNA VEZ" A "AL MENOS UNA VEZ"**: si el `markSent()` falla **despues** de que el correo salio, el acuse queda en `failed` y el reproductor lo reintenta → el cliente puede recibir el mismo comprobante dos veces. Y un trabajo que tarde mas de 5 minutos en enviar puede re-armarse mientras sigue vivo. El codigo lo asume, pero **nadie escribio el riesgo de duplicado**.
    - **El token de consulta se guarda EN CLARO** (`fiscal_documents.public_token`): es el credencial publico del enlace (como `password_reset_tokens.token`), pero una copia de la base expone los enlaces de consulta de todos los comprobantes de todos los clientes.
    - **La URL se acuña con el `APP_URL` del momento y se congela**: si el host o el subdirectorio cambian, el papel ya impreso y los correos ya enviados quedan apuntando al host viejo, y no hay re-emision.
    - **El reenvio a mano de un acuse muerto NO reinicia `attempts`**: un `dead` re-armado tiene **un** intento, no cinco.
    - **El acuse NO se ve en la UI**: la ficha de la venta ignora el `status`, los `attempts` y el `failure_reason` que devuelve el reenvio → un acuse `dead` solo se ve en la salida de `ops:deliver-receipts`.
    - **La pagina publica abre sesion** (grupo `web`): cada consulta anonima crea una cookie y una fila de sesion.
    - **La entrega NO se audita** en `audit_logs`: ni el reenvio ni el fallo de la cola quedan en la auditoria de negocio (hueco consciente, como el reintento y la reimpresion).
    - **El correo NO lleva adjunto** (no hay motor de PDF) y **no llega al consumidor final**, que no tiene correo.
    - **El interruptor `FISCAL_DELIVERY_ENABLED` nace ENCENDIDO**, al reves que los otros tres: la entrega no es un canal fiscal y **un comprobante ya emitido tiene que llegar igual aunque la emision se apague**. Desviacion de la convencion del repo, revisable con una variable de entorno.
    - **`receipt.deliver` va solo al cajero y al superusuario** ("el contador no entrega nada, supervisa"): **decision de negocio**, no tecnica.
    - ⚠️⚠️ **LA FIRMA ES EL ACTA, NO LA CARGA**: las cifras quedan en `opening_balances`, pero el
      estado **OPERATIVO** del v2 se deriva de hechos. La caja tiene camino (la partida del cajón) y
      la deuda del cliente tiene uno (el `adjustment` del mini-libro), pero **el STOCK no tiene
      ninguno** (un lote lo crea una compra o una transferencia) y **el crédito a favor del cliente
      tampoco** (el `adjustment` suma el valor absoluto). **Sin eso, el v2 arranca con los saldos
      certificados y el estado operativo en cero.** Cerrarlo exige decisiones de **DOMINIO** (a qué
      valor entra el lote inicial; si el saldo con signo del cliente es un `adjustment` nuevo), que
      son **del mantenedor**.
    - ⚠️ **EL `max(0, balance)` DEL PROVEEDOR NO TRASLADA EL ANTICIPO**: lo que el legacy pagó de más
      no existe en el v2. Está escrito en la tabla de procedencias, pero hay que decirlo en voz alta
      el día del corte.
    - **La importación NO borra ni sobrescribe**: un duplicado se salta y se dice; corregir una cifra
      cargada es una decisión, no un comando.
    - **Sin `--store`, el checklist imprime todas las tiendas activas**: la evidencia de una tienda
      sale de un JSON con todas.
    - **La ventana de 30 días NO tiene ninguna puerta técnica en el legacy**: es una regla operativa
      (consultar, no vender) más el apagado del `sync.php`. Y el `SYNC_LEGACY_ADAPTER_ENABLED` del
      v2 sigue apagado: el corte no depende de él.
    - **La firma necesita un usuario del v2** (`certified_by` es FK a `users`): quien firma tiene que
      tener su usuario creado y con acceso.

- [x] **F3-15** **Los saldos certificados LLEGAN al estado operativo.** La firma es el ACTA, no la
  CARGA: las cifras quedan en `opening_balances`, pero el v2 se deriva de hechos, y **el STOCK no
  tiene camino** (un lote lo crea una compra o una transferencia) ni **el credito a favor del
  cliente** (el `adjustment` del mini-libro suma el valor absoluto). Sin esto, el v2 **arranca con
  los saldos certificados y el estado operativo en cero**. Dep: F3-14, F3-04, 0.5.7
    - **DECISIONES DEL MANTENEDOR (2026-12-01)**: (a) el stock entra como **lote de apertura** con
      su valor certificado; (b) el saldo con signo del cliente entra como **movimiento de apertura**
      en el mini-libro; (c) la **direccion financiera del cliente** certifica la **cantidad Y el
      valor** por producto y tienda, porque el legacy solo tiene el CONTADOR de stock: no tiene
      valor del inventario.
    - **El LOTE DE APERTURA** lleva la cantidad y el coste unitario certificados, con un **origen
      nuevo** (`opening`) en `inventory_lots`: un lote sin origen no se puede auditar, y el origen
      es un dato INMUTABLE de nacimiento (no un `status` mutable: ADR-0004). Y el **asiento** es el
      MISMO camino que el saldo de apertura de la caja (DEBE inventario / HABER equity, tipo
      `opening_balance`).
    - **EL MOVIMIENTO DE APERTURA** del mini-libro lleva el importe CON signo (positivo = el cliente
      debe), con un tipo nuevo (`opening`) en `customer_ledger_entries`: el `adjustment` suma el
      valor absoluto y un ajuste no significa "saldo de apertura".
    - **LA CIFRA CERTIFICADA DEL STOCK** son DOS numeros (cantidad y valor), no uno: el `amount` de
      las otras tres familias es dinero, y el del stock es la cantidad, asi que el stock necesita su
      propia cantidad junto a su valor (con la coherencia del esquema).
    - **El comando que aplica** los saldos certificados tiene que ser **IDEMPOTENTE**: el dia del
      corte se puede correr dos veces, y aplicarlos dos veces seria cargar el stock dos veces.

- [x] **F3-16** **El demo factura: el canal propio sembrado y la venta de prueba con su
  comprobante.** Hoy la demo **no puede emitir**: el perfil fiscal del demo **no tiene entorno de
  emision** (`fiscal_profile_environments` sin sembrar), el canal **no se puede resolver**, y el
  `ops:smoke-sale` **pasa la emision apagada a mano** (`CheckoutInput::$emissionEnabled`, en false),
  asi que **la venta reserva el numero y no deja borrador**: 4 ventas, 8 reservas, **0
  documentos**. Sus verificaciones dan verde comprobando la reserva, no el comprobante, asi que
  nadie lo ve. Dep: F3-03, F3-09, F3-14
    - **Los SEEDERS siembran el canal propio**: el proveedor (tipo `printer`: el sistema es emisor E
      imprenta, el rol dual) y el entorno (`fiscal_profile_environments`, `role='issuer'`, con el
      proveedor), mas un destino de impresion `lan_agent` para la tienda de demostracion. Con eso el
      canal **se resuelve** y el v2 emite por su cuenta, sin depender de ninguna API de terceros.
    - **La VENTA DE PRUEBA SIGUE EL INTERRUPTOR**, no un `false` escrito a mano: con el interruptor
      de emision encendido, el comando hace la anatomia COMPLETA, y sus comprobaciones tienen que
      **afirmar el comprobante** (el borrador existe, el documento queda emitido, su numero es EL
      RESERVADO — el numero ni se quema ni se renumera — y su numero de control tambien). Una
      comprobacion que no mira el comprobante es una comprobacion que no comprueba lo que dice.
    - **Y EL TICKET SE ENCOLA** como en la caja, para que el agente LAN se pueda probar de extremo a
      extremo contra el demo (con un unico destino activo, que es la regla del encolado).

- [x] **F3-17** **El proveedor y la cuenta bancaria LLEGAN al estado operativo.** De las cuatro
  familias de saldos certificados, **dos no tenian camino**: el proveedor (su deuda es un saldo
  **DERIVADO** de las compras, sin libro: una cifra certificada se perdia en la siguiente compra) y la
  cuenta bancaria. Dep: F3-15, F3-04, F3-07
    - **EL LIBRO DEL PROVEEDOR**: movimientos por proveedor, como el de los clientes, con el importe
      **CON signo** (positivo = la tienda debe), y la derivacion de `SupplierService::balance()` lo
      **SUMA**: la cifra certificada sobrevive a la siguiente compra y el cache del bridge
      (`supplier_stores.balance`/`due`) se refresca desde la verdad. El **anticipo** queda REGISTRADO
      (con su signo) y la deuda sigue siendo `max(0, saldo)`: un anticipo no es una deuda, pero tampoco
      es un error que no exista. **Esto REVERTE la decision de F3-04** ("no hay libro de proveedores y
      no se inventa"): lo pide el contrato del mantenedor.
    - **EL ASIENTO** va a la cuenta `liability` del plan de la tienda (el **agregado**, como el
      `receivable` de los clientes) y la caja a la cuenta `cash` de **CADA CUENTA BANCARIA** (su
      `account_code`), con la caja del plan como reserva cuando la cuenta no declara cuenta propia. La
      cuenta lleva el total, el libro lleva el detalle.
    - **APLICAR DOS VECES NO DUPLICA** nada: ni un lote, ni un movimiento de libro, ni un asiento, ni
      una linea. Y `sinCamino()` **desaparece**: las cuatro familias tienen camino.

- [x] **F3-18** **Un E2E del flujo del cajero, en un navegador de verdad.** El repo **no tenia E2E**, y
  la CI ya habia cazado un defecto que **solo existia en el navegador** (el finder de Inertia buscaba
  `js/Pages` con P mayuscula y el repo tiene `resources/js/pages` en minuscula: **en Linux la
  aplicacion no renderizaba nada**). Dep: F3-16, F3-13
    - **F3-18 (PR #201, fusionada)**: Playwright en `e2e/`, con su `webServer` levantando el servidor
      de verdad, su base propia (`pos_moderno_v2_e2e`: **nunca** contra la de desarrollo) y un job
      propio en la CI que sube las trazas y las capturas cuando falla. El flujo entero: entrar →
      buscar → anadir al carrito → cobrar → el comprobante emitido con su numero y su numero de
      control, con la **caja del dia abierta como precondicion real**, afirmada por las dos caras.
    - **Y ENCONTRO UN P0 QUE LA SUITE DE PEST NO PUEDE VER POR CONSTRUCCION**: el token del CSRF salia
      del `meta` de la pagina (que es del **documento cargado**), una navegacion de Inertia cambia el
      cuerpo pero **no su `meta`**, y **entrar regenera la sesion y su token** → **toda escritura
      recibia un 419** en cuanto el cajero se movia por ella. Y **Laravel desactiva el middleware de
      CSRF en las pruebas** (`runningUnitTests()`): solo un navegador lo ve. El token sale ahora de la
      **cookie `XSRF-TOKEN`** y viaja en `X-XSRF-TOKEN`, la misma via que usa Inertia.
    - **Los selectores son `data-testid`, NO TEXTO** (14, los minimos del flujo): el copy esta en el
      catalogo y el idioma por defecto es `es`, asi que un selector por texto es fragil **y cambia con
      el idioma**. Y el rechazo se compara con el **catalogo que entrego la aplicacion**, no con un
      texto escrito en el test.

- [x] **F3-19** **El mostrador ofrece la caja del dia.** El layout del mostrador es "la pantalla COMPLETA, sin
  navegacion lateral": desde `/caja` **no se llegaba a la caja del dia**, y cuando el cobro se rechazaba con
  "La caja del dia no esta abierta" (el defecto que aparecio al probar el F3-13) el POS **pintaba el texto y
  nada mas**. Dep: F3-18, F3-13
    - **F3-19 (PR #203, fusionada)**: los props de la caja dicen si la caja del dia esta abierta (`register_open`)
      y si el usuario puede abrirla (`can_open_register`, el Gate del servidor con `cash_day.open`), y el
      mostrador **avisa antes de cobrar** con un **enlace** a `/caja/dia`. Sin permiso, el aviso es solo texto:
      un enlace que no lleva a ningun sitio es una trampa. Y el E2E **abre la caja desde la caja**, sin el
      salto por el menu del backoffice.

- [x] **F3-20** **El ASIENTO DE CORRECCION: un hecho corregido es otro hecho.** Si tras aplicar los
  saldos certificados se certifica **uno mas**, el asiento se queda con la cifra vieja y el comando lo
  dice y sale con codigo 1. La decision del mantenedor: **un asiento es un hecho y no se reescribe; la
  correccion es un ASIENTO NUEVO**. Dep: F3-15, F3-17
    - **F3-20 (PR #205, fusionada)**: `ops:correct-opening-balances --store=<id> --reason="..." --confirm`
      escribe el **DELTA** (la linea neta nueva menos la vieja) en un asiento nuevo, con su tipo en el
      catalogo, sus mismas cuentas y su **motivo** (como la anulacion y la reapertura). El aplicador
      **sigue siendo idempotente**; la correccion tambien, y la familia se mide por la **suma** de sus
      asientos, **con signo** (la comparacion anterior era por importes, y una familia que pasaba de
      +150 a -150 era invisible).

- [x] **F3-21** **El DOMINIO HABLA CODIGOS.** El dominio lanzaba `RuntimeException` **pelada** (y no
  habia ni una clase de excepcion en la aplicacion: 412 `throw`, 102 `catch`), con la frase en
  castellano **dentro del codigo**, y el borde la reenviaba al `errorMsg` del 422: el usuario leia
  **castellano compilado**. Dep: F3-13, F3-13b
    - **F3-21 (PR #207, fusionada)**: una clase base (`DomainException`) con un **codigo estable** y sus
      **parametros**, y **la frase vive solo en el catalogo**. La resolucion esta en **un solo sitio**
      (`DomainErrorResolver`), al que delegan los 47 `errorMsg`; el `catch` tipado va **antes** del
      generico (si no, el codigo se pierde en el `catch` generico), y un codigo no sembrado sale **como
      codigo** (visible, nunca vacio) y el escaner lo avisa.

- [x] **F3-22** **El saldo tardio tambien llega al ESTADO OPERATIVO.** Habia **dos desplazamientos
  distintos** y solo se cerraba uno: si tras aplicar se certificaba **uno mas**, el comando decia "ya
  aplicado" y **no tocaba nada** (el lote y el movimiento son **uno por par (tienda, entidad)**) → el
  stock quedaba corto. Dep: F3-15, F3-17, F3-20
    - **F3-22 (PR #209, fusionada)**: la **certificacion es la unidad de aplicacion** (el lote y los
      dos mini-libros llevan su referencia, y la idempotencia es por tienda, entidad y certificacion) ·
      la entidad tarde llega como **otro hecho**, nunca como una modificacion (un lote es un hecho: el
      FIFO lo consume) · y la correccion es **atomica entre el estado operativo y el libro** (el hecho
      y el asiento, en la misma transaccion: o entra todo, o nada).

- [x] **F3-23** **La GUIA DE DESPLIEGUE, y un comando que comprueba que el despliegue esta listo.** El
  README decia en una linea "Lo que falta para verlo en produccion": un VirtualHost, el build, la base
  migrada y sembrada, el `APP_KEY`, el trabajador de la cola y el planificador. Eso es una lista de
  pendientes, **no una guia**. Dep: F3-14, F3-16
    - **F3-23 (PR #211, fusionada)**: `docs/guia-de-despliegue.md` (requisitos, instalacion, configuracion
      con **por que**, los servicios que tienen que correr, el agente LAN, el corte, la verificacion y el
      rollback; **enlaza** las otras guias en vez de repetirlas) y `ops:check-deployment`, que hace **19
      comprobaciones** y **nombra lo que falta** con codigo de salida. Los interruptores **avisan, no
      fallan** (encenderlos es decision de una persona) y el comando **no finge**: del trabajador y del
      planificador solo dice que estan configurados. La guia ademas **corrige al README**: `bcmath` y
      `curl` no son requisitos y la extension PECL `redis` no hace falta (`predis`).

- [x] **F3-24** **El motivo del fallo fiscal, en CODIGO (y en el idioma del cajero).** Es el **unico texto
  en castellano que VE EL USUARIO**: las clases fiscales lanzaban `RuntimeException` con la frase en el
  codigo, el corredor de emision re-lanzaba el original y ese mensaje viajaba por la API al POS. Dep:
  F3-21
    - **F3-24 (PR #213, fusionada)**: las clases fiscales lanzan la **clase base con codigo** de la
      F3-21 y sus frases salen del catalogo · el `catch (Throwable)` va **detras** del tipado (y lo que se
      re-lanza es la tipada) · la API responde el `errorMsg` **resuelto** (el POS no se toca) · y la
      auditoria `fiscal_issuance_failed` guarda el **codigo y sus parametros**, no la frase. Se
      convirtieron **diez** clases (no las cuatro del contrato): el camino de la emision llama a otras
      que seguian con la frase, y sin ellas el cajero leia castellano **por otra puerta**.

- [x] **F3-25** **D9: el escaner vigila el copy de las EXPRESIONES, y el coste del catalogo queda
  MEDIDO.** El escaner veia el copy de los **atributos** del JSX, no el de los **objetos** de
  JavaScript; y el catalogo entero viajaba en el prop compartido de **cada pagina** (23 052 B con gzip:
  el 68 % del mostrador) y **crecia sin que nadie lo midiera**. Dep: F3-13c, F3-24
    - **F3-25 (PR #215, fusionada)**: el escaner ve el copy de los **objetos y arrays** con la misma
      lista positiva de props (y **no** juzga las condicionales: adivinar en un escaner es peor que no
      mirar) · el catalogo se **parte por area** (el prefijo de la clave, que ya existia): el prop
      compartido lleva `common.*` y cada area viaja en `GET /i18n/{locale}/{area}` con cache · **el copy
      paso de 23 052 a 2 424 B con gzip por pagina (−88 %)** · y el coste queda con **techo y test**.

- [x] **F3-26** **El catalogo se siembra UNA VEZ en la suite, y la CI y el local dicen lo MISMO.** Cada
  prueba que afirma un mensaje **siembra el catalogo en su `beforeEach`**: la CI siembra la base y el run
  local no, y por eso el resultado de una prueba **dependia de como se ejecuto**. Dep: F3-13b, F3-21
    - **F3-26 (PR #218, fusionada)**: la siembra va en el **paso de migracion** (fuera de la transaccion
      que envuelve cada prueba, **una vez por suite**) · las pruebas que **borran** la base (migrar otra
      vez, `TRUNCATE`) la **recuperan** · y **44 siembras por prueba quedan quitadas** en 27 ficheros,
      con una prueba que afirma que la suite tiene catalogo, para que la diferencia entre la CI y el local
      no pueda volver.

- [x] **F3-28** **El DOMINIO HABLA CODIGOS, ENTERO: las 35 frases que quedaban.** El criterio para
  convertirlas **no es "todo el dominio"**, sino **quien lee el texto**: una frase que una persona ve
  **en una pantalla** es copy y vive en el catalogo; una frase que **solo ve el operador en la consola**
  es un diagnostico y se queda en el `detail`. Dep: F3-21, F3-24
    - **F3-28 (PR #222, fusionada)**: **25 de copy de pantalla** y **10 de diagnostico**, nombradas una
      por una, con el **criterio escrito en el docblock** de cada clase (`@frases copy` /
      `@frases diagnostico`) y un escaner que **comprueba que la declaracion coincide con lo que la
      clase hace** · la lista positiva vive **en un solo sitio, y en la app**
      (`DomainErrorCode::diagnosticos()`) · y el diagnostico se resuelve como **el codigo y su
      `detail`** (el `detail` no se traduce: traducirlo perderia el dato).
    - **Y SE MIDIO ANTES**: el dominio tenia **149** `throw` con literal (35 fiscales + **114 en 28
      clases** mas) y convertirlas todas **romperia el techo del catalogo** (105 607 B > 100 000 B, una
      puerta de la CI). Las 114 quedan **declaradas con su motivo**, y el escaner vigila que no crezcan.

- [x] **F3-29** **Las 114 frases del dominio, y el techo que media la cosa equivocada.** Quedaban **114
  `throw` con una frase en castellano** en **28 clases**, declaradas como deuda porque el techo del
  catalogo no admitia sus filas. **Ese motivo ya no vale**: con la particion por area, el catalogo entero
  **no viaja por pagina**. Dep: F3-28, F3-25
    - **F3-29 (PR #224, fusionada)**: **82 de copy de pantalla** y **32 de diagnostico**, con el criterio
      aplicado **frase por frase** · el techo viejo (la suma) se sustituye por **un techo POR AREA** · y la
      pagina del mostrador **sigue pagando lo mismo** (2 441 → 2 468 B con gzip: es ruido del render) ·
      con el escaner **fortalecido** (tres hallazgos nuevos) y `PENDIENTES` **vacia**.

- [x] **F3-30** **El PEDIDO EN ESPERA (holding) en la caja.** La caja del v2 no tenia lo que el legacy si:
  el cliente deja la compra a medias, el cajero la aparta y la recupera cuando vuelve. Dep: F3-12, F3-16
    - **F3-30 (PR #226, fusionada)**: **apartar NO es vender** (no reserva stock, no toca la caja, no crea
      documento) · el **precio queda congelado** y al recuperar se **avisa** si el precio actual es otro (cobrar
      a un precio viejo sin avisar es un problema del cajero, no del sistema) · **recuperar no borra** (el
      pedido sigue recuperable: si el navegador se cae entre recuperar y cobrar, un pedido borrado es un
      pedido **perdido**) · la **caducidad** es una fecha derivada (el dia de negocio en que se aparta y el
      siguiente) · y `pos.holding` es **permiso explicito**, no una derivacion del Gate.

- [x] **F3-31** **La COTIZACION en la caja.** La caja no tenia **cotizacion**: un documento para el
  cliente con lo que se le ofrece, su numero, su fecha de validez, y que **se convierte en venta cuando se
  acepta**. Dep: F3-30, F3-12
    - **F3-31 (PR #228, fusionada)**: la cotizacion es un documento **comercial, no fiscal** → su numero
      va en **su propia serie** y **no consume el correlativo fiscal** (una cotizacion que nadie acepta no
      puede quemar un numero fiscal) · sus precios son un **compromiso** y se cobran tal cual (a diferencia del
      pedido en espera, que congela una **cortesia**: por eso los avisos no son el mismo texto) · **convertirla
      ES el cobro** (`POST /caja/cobrar` con `quotation_id`), asi que exige `sales.create` sin inventar un
      permiso y solo hay **una** verdad que escribe la venta · y las lineas las toma el **dominio**, no el
      navegador.

- [x] **F3-32** **El catalogo se sirve entero por area, y la puerta que lo vigila.** Tres deudas del mismo
  tema: como se entrega el catalogo y como se vigila que lo que llega sea lo que el codigo dice. Dep:
  F3-25, F3-27
    - **F3-32 (PR #230, fusionada)**: el `common` **sale del prop compartido** (se sirve como un area
      mas, con cache) y la pagina lo pide **antes de pintar** (el copy no puede aparecer como clave ni un
      instante) → la pagina del mostrador pasa de **13 663 a 11 201 B con gzip** y el copy que viaja en ella,
      de **2 465 B a CERO** · el **SSR muerto se elimina** (no se construye, no se sirve, y renderizaria sin
      el copy) · y `ops:check-deployment` **comprueba el catalogo** de la instalacion (hoy no lo comprueba) y
      mira **todos los idiomas del codigo**.

