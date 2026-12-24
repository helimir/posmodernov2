# La estimación del corte: qué falta para poder probarlo, y hasta cuándo

> **Qué es este documento**: el inventario con horas de lo que falta para poder
> **ensayar** el corte con el legacy, la ruta crítica, el calendario hacia atrás
> desde la fecha del corte, y los riesgos que sólo se ven al ensayar.
>
> **Fecha**: 2026-12-20 · **Alcance**: el greenfield que sustituye al legacy
> (`D:\htdocs\pos_moderno`) · **Método**: lectura del código y ejecución de los
> comandos de sólo lectura (los de verificación y el ensayo **sin `--confirm`**,
> que es exactamente el modo que no escribe nada).
>
> **La fecha del corte**: 30 de enero de 2027, fijada por el mantenedor.

## 1. El veredicto

**El 30 de enero de 2027 no cabe. Y no es por falta de código.**

Tres razones, en orden de peso:

1. **EL 30 DE ENERO DE 2027 ES SÁBADO.** El negocio no opera: el día útil del
   corte es el **viernes 29**, con el **lunes 1 de febrero** de reserva por si
   el primer intento falla. Eso obliga a que todo esté verde el **jueves 28**.
2. **EL RELOJ DE LA HABILITACIÓN FISCAL (O5) YA NO DA.** Si el cliente usa la
   opción de rol dual (el sistema del cliente como imprenta digital), la
   habilitación ante la Intendencia son **30 días hábiles** desde su
   presentación. Presentada hoy (lunes 21 de diciembre de 2026), se resuelve el
   29 de enero **como pronto**: la ventana para tenerla resuelta con holgura
   (digamos antes del 15 de enero) se cerró el **10 o el 11 de diciembre de
   2026**. **Si O5 ya se presentó antes de diciembre, la fecha se salva.**
3. **LA RUTA CRÍTICA NO ES NUESTRA: ES DEL CLIENTE.** El legacy **no tiene el
   valor del inventario**: la dirección financiera del cliente tiene que
   **producir** ese fichero y **firmar** el checklist. Ese dato y esa firma
   son el nudo, y el mantenedor no los controla.

**Lo que sí llega, con holgura**: el bloque de trabajo del mantenedor
(**39,5 h ≈ 5 días hábiles**), el despliegue en el servidor del cliente, el
piloto y el propio corte como operación (la guía tiene el guion escrito **y
ejecutable**, y el ensayo es idempotente).

## 2. Lo que ya está hecho y verificado

| Pieza | Dónde | Evidencia |
|---|---|---|
| El ensayo del corte | `ops:cutover-dry-run` | 7 pruebas, verde |
| Las cuatro familias y sus signos | `app/Domain/Cutover/LegacyBalanceExtractor.php` | `ExtractLegacyBalancesCommandTest` |
| La extracción del legacy | `ops:extract-legacy-balances` | ídem |
| La extracción y la carga del catálogo | `ops:extract-legacy-catalogue`, `ops:import-legacy-catalogue` | `LegacyCatalogueCommandTest` |
| La carga de saldos | `ops:import-opening-balances` | `ImportOpeningBalancesCommandTest` |
| La firma | `ops:certify-opening-balances --by=<user-id>` | `CertifyOpeningBalancesCommandTest` |
| La aplicación al estado operativo | `ops:apply-opening-balances` | `ApplyOpeningBalancesCommandTest` |
| La corrección del desfase | `ops:correct-opening-balances --reason=` | `OpeningBalanceCorrectionTest` |
| La puerta del arranque | `ops:check-opening-balances` | `CheckOpeningBalancesCommandTest` |
| El checklist que se firma | `ops:opening-balances-checklist [--json]` | `OpeningBalancesChecklistCommandTest` |
| La guía de la ventana, el aviso y la guía de despliegue | `docs/` | — |

**Verificado en ejecución**: `ops:opening-balances-checklist` sobre la base de
desarrollo sale con **código 1** y *"Hay saldos sin certificar: el corte con el
legacy NO puede hacerse"*. El mecanismo de veredicto existe y funciona.

**Y una cosa que conviene saber**: en el legacy **no hay ningún script de
extracción de saldos**. El v2 lee el MySQL del legacy directamente por la
conexión `legacy` (`config/database.php`, `LEGACY_DB_*`). El lado legacy del
corte es un **lector**, no un script.

## 3. Lo que falta para poder ensayar el corte

Horas de **un mantenedor** a tiempo completo (8 h/día). La columna *tipo* dice de
quién es el trabajo.

| # | Qué falta | Dónde | Tipo | Horas |
|---|---|---|---|---|
| B1 | Un MySQL con los **datos reales** del legacy y credenciales `LEGACY_DB_*` (aquí el 3306 está cerrado), y **verificar las 4 consultas del extractor contra el esquema real** (el espejo de los tests no es el legacy) | Fuera del repo | Entorno + dato | 4 |
| ~~B2~~ | ~~El **runbook del ensayo**: cómo se monta la base de usar y tirar, se migra, se siembra, se carga catálogo y cifras, y se archiva la evidencia~~ — **CERRADA por la F3-60**: la guía del ensayo es `docs/guia-del-ensayo.md`, con el guion **verificado** (la salida real del ensayo, no inventada) y la evidencia que se archiva (la salida del comando y el checklist en JSON, con fecha y operador) | — | — | 0 |
| ~~B3~~ | ~~`.env.example` no tiene ninguna clave `LEGACY_DB_*`~~ \xE2\x80\x94 **CERRADA por la F3-58** (PR #284): las claves `LEGACY_DB_*` estan en el `.env.example`, con el comentario de que el v2 las lee en solo lectura | \xE2\x80\x94 | \xE2\x80\x94 | 0 |
| B4 | El **fichero de valores del stock** (`code,value`) de todo producto con existencias. El legacy **no tiene** el valor: sin él, el extractor deja el importe vacío, sale con código 1, y la importación (atómica) **no entra ni una línea** | Fuera del repo | **Dato + firma (cliente)** | 2 (lado mantenedor) |
| B5 | La **correspondencia de identificativos**: el extractor emite el `customer_id`/`sup_id` del legacy y el resolutor busca por `tax_id`, pero el legacy **no tiene documento fiscal** | Catálogo del v2 | **Dato + decisión** | 6 |
| B6 | Las **equivalencias del catálogo propio del legacy**: faltan ~23 (14 gastos, 8 ingresos, 1 medio de pago) | `LegacyCatalogueEquivalencesSeeder` | **Dato + decisión** | 4 |
| B7 | La **equivalencia de impuestos**: el legacy aplica **GGX 18 %** y el v2 cobra **16 %**; hay que ver el aviso del desajuste y decidir las otras 4 tasas del legacy | Seeders | **Dato + decisión** | 3 |
| ~~B8~~ | ~~La tienda DEMO bloqueaba el veredicto~~ — **CERRADA por la F3-58** (PR #284) y **completada por la F3-61**: el checklist **y la puerta del arranque** no cuentan la tienda de demostracion, y los dos dicen cuantas quedan fuera | — | — | 0 |
| B9 | El **ensayo completo contra el legacy real**, con la salida archivada como evidencia. **El guion ya existe** (`docs/guia-del-ensayo.md`, F3-60): lo que falta es la **ejecución contra el legacy real** y su artefacto (aquí el 3306 está cerrado, y el espejo de los tests prueba la consulta, no el motor) | `docs/guia-del-ensayo.md` | Documento/script | 6 |
| ~~B10~~ | ~~El codigo de salida sin `--confirm` era siempre 0~~ \xE2\x80\x94 **CERRADA por la F3-58** (PR #284): el codigo de salida es el veredicto con y sin `--confirm` | \xE2\x80\x94 | \xE2\x80\x94 | 0 |
| ~~B11~~ | ~~La extracci\xF3\x80\xADn est\xE2\x80\x91a fuera del ensayo~~ \xE2\x80\x94 **CERRADA por la F3-59** (PR #286): con `--legacy` el ensayo se extrae a s\xC3\xAD mismo, con los MISMOS comandos del d\xC3\xADa | \xE2\x80\x94 | \xE2\x80\x94 | 0 |
| B12 | El **usuario de la dirección financiera** en el v2 (`certified_by` es FK a `users`) | `users` + rol | Dato + operativo | 1 |

**Total del bloque de ensayo: 39,5 h ≈ 5 días hÁbiles**, de los cuales **13 h ya estÁn hechas** (la F3-58, PR #284, la F3-59, PR #286 y la F3-60): **quedan 26,5 h ≈ 3 días hÁbiles**.
Código/config 9 h · documento 6 h · dato + decisión 13 h · dato/firma externa 7,5 h
(de las cuales el cliente pone la parte grande de B4).

## 4. Lo que falta para que el v2 sea probable de punta a punta

| # | Qué | Estado | Horas |
|---|---|---|---|
| C1 | **Puerta técnica de solo lectura en el legacy** durante los 30 días. `SYNC_ENABLED=false` sólo apaga `sync.php`: los endpoints de escritura del legacy **siguen abiertos**, y `_init.php` está ofuscado (habría que hacerlo en los 86 handlers) | **Bloqueado por decisión** | 10 |
| C2 | **Adaptador del Portal del SENIAT** | **Bloqueado por documentos externos** (Manual Técnico, contrato del Portal). No se escribe una línea sin ellos | — |
| C3 | **Remisión mensual** | Bloqueado por C2 | — |
| C4 | **O5, habilitación como imprenta digital** | **Plazo externo de 30 días hábiles** | — |
| C5 | **Agente LAN .NET**: el código está hecho (otro repo, PR #2 y #4 fusionados, 119 pruebas); falta máquina Windows por caja, TLS, secreto de registro, destino y prueba | Trabajo | 4 por caja |
| C6 | **Formación**: no hay ningún material (0 documentos, 85 pantallas). Hacen falta dos manuales y una sesión | Trabajo | 12 |
| C7 | **Configuración real**: tiendas, usuarios, roles, plan de cuentas, cuentas bancarias, medios de pago, destinos de impresión, series fiscales | Trabajo | 8 |
| C8 | **Confirmar el 16 %** (las 4 tasas y las 5 categorías están en `pending_confirmation`) | **Firma del cliente** | 0,5 |
| C9 | **Sembrar el entorno fiscal de producción**: `FiscalProviderSeeder` crea el entorno según `FISCAL_ENVIRONMENT`; sembrar con `testing` y luego cambiar a `production` deja el perfil sin entorno y el resolutor lanza | Trabajo (orden de despliegue) | 1 |
| C10 | **Correo real**: `MAIL_MAILER=log` no envía nada | Trabajo + credenciales del cliente | 1 |
| C11 | **Trabajador de cola y planificador** corriendo | Trabajo | 1 |
| C12 | La **carta al cliente y al contador**: la plantilla está lista con sus cuatro huecos; el cliente la envía | Trabajo mínimo | 0,5 |

**Total C (mantenedor): ≈ 38,5 h**, más lo bloqueado por C1 (decisión), C2/C3
(documentos), C4 (plazo) y C5/C7/C10/C11 (el cliente pone máquina, catálogo y SMTP).

**Un hueco de trazabilidad**: `research/senat-venezuela.md` y
`research/estandares-latam.md` **no existen en ninguno de los dos repos**. Toda
la arquitectura fiscal descansa en una investigación legal que no está
versionada. No bloquea el corte, pero es un agujero para el cliente y su
asesoría.

## 5. La ruta crítica

```
O5 (30 días hábiles · EXTERNO · nadie del proyecto lo controla)
  │
  └─► valores del stock + firma de la dirección financiera  ← EL NUDO
         │
         └─► ensayo #1 contra el legacy real
                │
                └─► correcciones que sólo se ven al ensayar
                       │
                       └─► ensayo #2 (idempotente, 2-3 h)
                              │
                              └─► DÍA DEL CORTE (viernes 2027-01-29)
```

Lo que **manda sobre lo demás** es **B4 + B5 + B12** (dato y firma del
cliente). Todo lo demás son 39,5 h que se pueden adelantar. El **segundo** mando
es **B1**: sin un MySQL real con datos reales, el ensayo no es un ensayo, es
una demostración.

## 6. Los riesgos (con lo que se descubra al ensayar)

| Riesgo | Origen | Severidad |
|---|---|---|
| El `due` del cliente **ya truncado a 0** en la base del legacy: una devolución de venta resta al `due` sin piso y la columna es `UNSIGNED`. La cifra certificada puede no ser la real | legacy | **Alta** |
| El stock del legacy es un **contador que puede descuadrar**: al borrar una factura el stock se devuelve a mano y sin transacción | legacy | **Alta** |
| **Dos fuentes de verdad para la caja**: el extractor usa los contadores de `bank_account_to_store`, y el legacy también calcula un saldo de apertura por `DAY()/MONTH()/YEAR()` sobre `created_at` (que se duplica si hay varios registros el mismo día) | legacy | **Alta** |
| **Un solo cliente o proveedor sin mapear tumba la carga entera**: la importación es atómica y el resolutor devuelve `not_found` | v2 | **Alta** (por eso B5 son 6 h) |
| El anticipo del proveedor se carga con 0 y se avisa, pero el dinero se pierde (el v2 no representa un anticipo) | decisión | Media |
| La tienda DEMO bloquea el veredicto si queda activa | v2 | Media |
| Un producto sin código o con código repetido no entra y su stock se queda sin dueño: el extractor lo dice y no lo inventa | v2 | Media |
| El precio del legacy es `float` y el v2 `decimal(25,4)`: el margen se recalcula | v2 | Baja |
| Catálogo y stock son dos importaciones: si el precio cambia después, el saldo no se recalcula | v2 | Baja |

## 7. Las fechas límite, hacia atrás desde el 30 de enero

| Fecha | Hábil | Qué tiene que estar hecho | Quién |
|---|---|---|---|
| **2026-12-21 (lun)** | D-40 | Arranca el bloque de código (39,5 h) y **se presenta O5** | Mantenedor + cliente |
| ~~2026-12-10/11~~ | — | **Fecha límite para presentar O5** si se quiere antes del corte → **YA PASÓ** | Cliente + Intendencia |
| 2027-01-08 (vie) | D-21 | Despliegue en el servidor del cliente: `ops:check-deployment` 21/21, `FISCAL_ENVIRONMENT=production` sembrado, `ops:smoke-sale` verde, agente LAN instalado e imprimiendo | Mantenedor |
| 2027-01-15 (vie) | D-14 | Identificativos, equivalencias e impuestos declarados y cargados. Tienda DEMO fuera. Usuario de la firma creado | Mantenedor |
| 2027-01-20 (mié) | D-9 | **El legacy se congela**: snapshot del MySQL + `SYNC_ENABLED=false` preparado | Mantenedor + cliente |
| 2027-01-21 (jue) | D-8 | **El cliente entrega el fichero de valores del stock** | **Cliente** |
| 2027-01-22 (vie) | D-7 | **El cliente firma el checklist** (`ops:certify-opening-balances --confirm`, código 0) | **Cliente** ← *nudo* |
| 2027-01-25 → 28 (lun-jue) | D-4..D-1 | **Ensayo #2** completo + las correcciones que aparezcan | Mantenedor |
| 2027-01-29 (vie) | D-2 | **DÍA DEL CORTE**: encender el v2 → apagar `sync.php` → evidencia firmada → el cliente envía el aviso | Mantenedor + cliente |
| 2027-02-01 (lun) | — | **Reserva**: segundo intento si el primero falla | Mantenedor |

## 8. Las decisiones que no son de código

1. **La fecha**: el **viernes 2027-01-29**, con el lunes 2027-02-01 de reserva.
   El sábado 30 no sirve.
2. **Si O5 ya se presentó.** Si no: o la fecha se mueve (al menos al 2027-02-05,
   dejando que O5 resuelva), o se evalúa la **opción B** (imprenta de terceros),
   con el riesgo documentado de que *cada venta dependa de su API*.
3. **Pedir al cliente, por escrito y con fecha**, el fichero de valores del stock
   y la fecha de la firma.
4. **Decidir C1**: sin una puerta técnica de solo lectura en el legacy, los 30
   días son una promesa verbal (y basta un cajero que pulse "cobrar" en el
   sistema viejo para que los saldos certificados queden viejos el primer día).
5. **Confirmar el 16 %** y las equivalencias de impuestos del legacy.
6. **El anticipo del proveedor**: cómo se representa (hoy se carga con 0).

## 9. Los supuestos de esta estimación

- 1 día = 8 h; **un** mantenedor a tiempo completo; sin equipo.
- Días hábiles de lunes a viernes; el 1 de enero de 2027 es festivo.
- Las horas son **de una persona**, no de calendario: no incluyen esperas.
- El servidor del cliente, el dominio y el correo existen o se montan antes de
  enero.
- Un solo legacy MySQL accesible en red, leído en sólo lectura.
- Instalación real de volumen pequeño o mediano. **No verificado**: si son
  miles de productos, B4 y B5 suben.
- El legacy en producción tiene el mismo esquema que el volcado.
- **No verificado**: que exista un MySQL con los datos reales (aquí el 3306
  está cerrado); si O5 se presentó ya; que haya máquina Windows para el agente;
  el número real de tiendas; el calendario oficial de la Intendencia; y el
  "arnés contra el MySQL real" que el `apply-progress` da por hecho y que
  **no tiene artefacto**.
