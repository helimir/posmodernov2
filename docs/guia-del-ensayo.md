# La guía del ensayo: el día del corte se ensaya de punta a punta

> **Esta guía es el GUION DEL ENSAYO**: cómo se monta la base de usar y tirar,
> cómo se corre el ensayo entero y cómo se archiva la evidencia.
>
> La guía del **CORTE** es otra, y no se duplica aquí:
> [`guia-ventana-solo-lectura-legacy.md`](guia-ventana-solo-lectura-legacy.md)
> — el guion del día, los cuatro saldos y el apagado del `sync.php`.

---

## 0. Qué es el ensayo y qué NO es

**EL ENSAYO es el día del corte entero, corrido en orden, contra una base de
usar y tirar.** El comando `ops:cutover-dry-run` lo hace: extrae (si le mandas
`--legacy`), carga el catálogo, carga las cifras, firma, aplica y comprueba; y
da un **veredicto** que es el **código de salida**: cero cuando el corte puede
hacerse, distinto de cero cuando falta algo.

**Y NO ES EL DÍA**: escribe en una base aparte, y por eso el comando imprime,
en su primera línea, **contra qué base está escribiendo**. **Y NO ES UN
ARTEFACTO**: los ficheros de la extracción son la **entrada** del ensayo, y el
comando **los borra al terminar**; lo que se archiva es la **salida** (§3).

**Y LO QUE NO SE ENSAYA**: el apagado del `sync.php` del legacy. Es **otra
máquina**, y desde el v2 no se puede: es un paso **manual**, con **evidencia
fechada** (§5.4).

---

## 1. La base de usar y tirar

### 1.1 El nombre, y por qué es un CLON

**`pos_moderno_v2_ensayo`**: el nombre dice lo que es, una base que se tira
después del ensayo. Nunca se conserva nada de ella, ni se copia de ella.

**Y ES UN CLON DE LA BASE REAL DEL v2, no una base nueva**, porque el ensayo
tiene que demostrar que el catálogo del **NEGOCIO** resuelve: que el cliente
del legacy se encuentra por su identificativo, que el proveedor se encuentra
por el suyo, que la cuenta bancaria se encuentra por su nombre y que la tienda
tiene su plan de cuentas. Todo eso es **dato**, y solo existe en la base real.
Una base recién sembrada (`migrate --seed`) trae la **tienda de demostración**
y su catálogo de ejemplo, y con ella el ensayo **no puede pasar**: el
catálogo del **negocio** es dato, y el de ejemplo no lo es (§4).

### 1.2 Cómo se monta

```bash
# 1. La base de usar y tirar, VACIA.
createdb -U pos pos_moderno_v2_ensayo

# 2. El CLON de la base real del v2.
pg_dump -U pos -d pos_moderno_v2 | psql -U pos -d pos_moderno_v2_ensayo

# 3. Al nivel de migraciones del codigo (si el clon se hizo de una base
#    antigua, esto aplica las que falten).
DB_DATABASE=pos_moderno_v2_ensayo php artisan migrate --force
```

**Y SI LA BASE NUEVA ES TODO LO QUE HAY** (una instalación sin negocio, para
aprender el guion), la siembra deja el **catálogo del código**:

```bash
createdb -U pos pos_moderno_v2_ensayo
DB_DATABASE=pos_moderno_v2_ensayo php artisan migrate --force
DB_DATABASE=pos_moderno_v2_ensayo php artisan db:seed --force
```

La siembra deja el plan de cuentas, los perfiles fiscales, el catálogo de la
i18n, las equivalencias del catálogo del legacy (`legacy_catalogue_equivalences`)
y la tienda de demostración. **Con esa base el ensayo no llega al veredicto**
(§4): el catálogo del negocio es **dato**, y se carga como el negocio lo carga
(o con un clon, que es lo mismo).

### 1.3 La tienda de demostración: la puerta del arranque ya no la cuenta

**LA TIENDA DE DEMOSTRACIÓN** (`code_name` `DEMO`) viene con el catálogo de
ejemplo, y **sus productos tienen existencias**. Sus saldos **no se
certifican nunca**, y por eso **no es una tienda del negocio**: la puerta del
arranque (`ops:check-opening-balances`) **no la cuenta** —ni el checklist del
corte— y **no se esconde**: dice cuántas ha dejado fuera y por qué.

```
Tiendas de demostracion excluidas: 1 (no es una tienda del negocio: sus saldos no se certifican).
```

**Y EL APAGÓN A MANO YA NO HACE FALTA** en la base de usar y tirar: no hay
ninguna `UPDATE` que ejecutar. La trampa era real —la puerta contaba la
tienda de mentira y el ensayo acababa en "esto es lo que falta" por ella— y
ahora la puerta cuenta **las tiendas del negocio**, y solo ellas:

```
Saldos de apertura comprobados: 11. Todos estan certificados.
```

**Y LO QUE QUEDA ES UNA DECISIÓN DEL DESPLIEGUE** (§6): en la base real, la
tienda de demostración se apaga antes de encender el POS, o se le quitan sus
existencias, porque el POS la ve igual que a cualquier otra. Eso **no** es lo
que bloqueaba el ensayo: eso es lo que se ve en el mostrador.

### 1.4 El entorno del ensayo

El ensayo corre con la **misma aplicación** y con el `.env` del despliegue, con
unas pocas cosas cambiadas:

| Clave | En el ensayo | Por qué |
|---|---|---|
| `DB_DATABASE` | `pos_moderno_v2_ensayo` | La base de usar y tirar. El comando imprime contra qué base escribe |
| `LEGACY_DB_*` | Los del legacy real | La conexión `legacy` (MySQL, **solo lectura**) |
| `FISCAL_EMISSION_ENABLED` | `true` | El día del corte el v2 **emite**: sin emisión no hay comprobantes |
| `SYNC_LEGACY_ADAPTER_ENABLED` | `false` | El adaptador no se enciende hasta que su canal esté validado |
| `PRINT_LAN_AGENT_ENABLED` | `false` (o `true`) | El agente LAN **no bloquea**: se avisa, porque depende de si la tienda imprime por la LAN |

(Las claves `LEGACY_DB_*` y su lectura en solo lectura están en el
`.env.example`, que es donde se copian.)

---

## 2. El ensayo

### 2.1 El comando

```bash
# EL ENSAYO COMPLETO: el comando extrae del legacy (cifras y catalogo), los
# carga, los firma, los aplica y los comprueba.
DB_DATABASE=pos_moderno_v2_ensayo php artisan ops:cutover-dry-run \
    --store=1 \
    --legacy \
    --legacy-store=1 \
    --as-of=2027-01-29 \
    --stock-values=valores-del-stock.csv \
    --by=7 \
    --confirm
```

### 2.2 Las opciones

| Opción | Qué es |
|---|---|
| `--store=<id>` | La tienda del **v2** (obligatoria): es la que recibe los saldos |
| `--legacy` | El ensayo **se extrae a sí mismo**: extrae del legacy las cifras y el catálogo, con los **mismos comandos** que el día usa |
| `--legacy-store=<id>` | La tienda del **LEGACY** (obligatoria con `--legacy`). **No es** la del v2: son dos espacios de identificadores |
| `--as-of=<AAAA-MM-DD>` | La **fecha de negocio del corte**: la que viajan las cifras extraídas. Por defecto, hoy |
| `--stock-values=<csv>` | El **VALOR del inventario** (`code,value`), certificado por la dirección financiera del cliente. Sin él, la extracción **no sale** |
| `--by=<user-id>` | **Quién firma**: el usuario del v2 que firma los saldos (obligatoria). La firma es un hecho humano |
| `--confirm` | **Obligatoria para escribir**: sin ella el comando dice QUÉ va a hacer y **no escribe nada en la base de datos** |
| `--csv=<csv>` | El fichero de cifras, cuando las trae el operador (obligatorio **salvo con `--legacy`**) |
| `--catalogue=<directorio>` | El directorio del catálogo, cuando lo trae el operador (opcional: si no viene, el ensayo **comprueba** que el que ya esté cargado sirve) |

**`--csv` Y `--legacy` NO PUEDEN VENIR LOS DOS**: las cifras las trae el
operador o las extrae el comando, nunca las dos cosas. Lo mismo con
`--catalogue`.

### 2.3 Lo que exige

1. **La base de usar y tirar** montada (§1) y con el catálogo del negocio.
2. **La conexión `legacy`** apuntando al MySQL del legacy (solo lectura).
3. **Los interruptores del día**: la emisión fiscal encendida, el sync del
   legacy y el adaptador apagados. Los que no son los que el día necesita
   **bloquean** el veredicto, y el comando dice **por qué**.
4. **El fichero de valores del stock**, certificado por la dirección
   financiera: el legacy tiene el **contador** de existencias, pero **no tiene
   el valor**. Sin ese fichero la extracción no sale y no entra ni una línea.
5. **Un usuario del v2** que firma (`--by`).

### 2.4 Lo que hace, en orden

1. **Los interruptores** (§2.3), con su estado y con el motivo.
2. **La extracción** del legacy (solo con `--legacy`): las cifras y el
   catálogo, a un directorio temporal.
3. **La carga del catálogo** (`ops:import-legacy-catalogue`) y su
   **comprobación**: sin productos con ficha en la tienda, el stock no tiene a
   quién colgar y el POS no tiene qué vender.
4. **La carga de las cifras** (`ops:import-opening-balances`).
5. **La firma** (`ops:certify-opening-balances`).
6. **La aplicación** (`ops:apply-opening-balances`) y la **comprobación**
   (`ops:check-opening-balances`).

### 2.5 La salida REAL

**Esta salida es real**: es la del ensayo contra el **espejo** de pruebas
(`tests/Fixtures/LegacyFixture.php`), que tiene las mismas tablas del legacy.
Contra el legacy real cambiarán **las cifras**, no la **forma**.

```
ENSAYO DEL CORTE CON EL LEGACY
Base de datos: pos_moderno_v2_ensayo | Tienda: #3 Sucursal Centro | Cifras: extraidas del legacy (tienda #1 del legacy, fecha 2026-12-01)

EXTRACCION del legacy (la entrada del ensayo)
  Extraccion de las cifras: OK
    [stock] 5 cifra(s) | [customer_balance] 3 | [supplier_balance] 2 | [cash] 1 | [CSV] 11 linea(s) escritas
  Extraccion del catalogo: OK
    [categories] 5 | [brands] 3 | [units] 2 | [products] 6 | [expense_categories] 2 | [income_sources] 2 | [payment_methods] 5
      AVISOS (lo que NO ha venido, y por que):
        El producto "PRODUCTO SIN CODIGO" del legacy no tiene codigo: el v2 lo identifica por codigo, y un codigo no se inventa.
        El codigo "REPETIDO" lo tienen mas de un producto del legacy ("PRIMER REPETIDO"): el v2 no sabe cual es, y no se elige por el.
Ficheros de la extraccion: .../ensayo-del-corte/20261221-163044-87e9b605 (se borran al terminar)

1. INTERRUPTORES
  La emision fiscal: ENCENDIDA | el dia la necesita ENCENDIDA
  El sync del legacy: APAGADO | el dia la necesita APAGADO
  El adaptador del legacy: APAGADO | el dia la necesita APAGADO
  El agente LAN: APAGADO | el dia la necesita APAGADO

2. CARGA del catalogo: OK
  Importacion del catalogo del legacy: tienda #3 Sucursal Centro
  Creados: 25 | Actualizados: 0 | Errores: 0
  ...
3. CARGA de las cifras: OK
  Lineas leidas: 11 | Importados: 11 | Saltados: 0 | Errores: 0
    [stock] Producto: SODA FIELD | Cantidad: 21.0000 | Valor: 1000.0000 | Fecha del saldo: 2026-12-01
    [customer_balance] Cliente: JUAN DE LA VEGA | Importe: -697.0000 | Fecha del saldo: 2026-12-01
    [cash] Cuenta bancaria: Default Account | Importe: -210372.7460 | Fecha del saldo: 2026-12-01
    ...
  Los saldos cargados todavia NO estan certificados: los firma `ops:certify-opening-balances`.
4. FIRMA de los saldos: OK
  Saldos CERTIFICADOS (11):
    [stock] Producto: SODA FIELD | ... | Certificado por: Rosa Medina el 2026-12-21 16:31
  Tienda: pendientes 0 | ya certificados 11 | sin cargar 0
5. APLICACION al estado operativo: OK
  [stock] Aplicados: 5 | [customer_balance] 3 | [supplier_balance] 2 | [cash] 1 | Ya aplicados: 0 | Sin certificar: 0
  ...
6. COMPROBACION de los saldos: OK
  Tiendas de demostracion excluidas: 1 (no es una tienda del negocio: sus saldos no se certifican).
  Saldos de apertura comprobados: 11. Todos estan certificados.

  CATALOGO: 6 producto(s) con ficha en la tienda

VEREDICTO: el corte puede hacerse

El dia se puede hacer: las cifras estan cargadas, firmadas y aplicadas, y los interruptores son los del dia.
```

**Y EL CÓDIGO DE SALIDA ES 0.** Con `--confirm` y sin `--confirm`: el código de
salida **es** el veredicto, porque un "0" leído como "listo" es un corte que se
hace sin estar preparado.

---

## 3. La evidencia

### 3.1 Qué se archiva

**TRES COSAS, y solo tres**:

| # | Qué | Cómo se obtiene |
|---|---|---|
| 1 | La **salida del ensayo** (el texto entero, con su veredicto) | `php artisan ops:cutover-dry-run … \| tee ensayo-YYYY-MM-DD.txt` |
| 2 | El **checklist en JSON** (las cifras, con quién se certificaron y cuándo) | `php artisan ops:opening-balances-checklist --json \| tee checklist-YYYY-MM-DD.json` |
| 3 | La **nota del apagado del `sync.php`**, firmada | A mano, en el servidor maestro del legacy (§5.4) |

**Y LA FECHA Y QUIÉN**, en cada papel (esto no lo pone el comando: lo pone el operador):

```
ENSAYO DEL CORTE CON EL LEGACY
- Qué base de datos:  pos_moderno_v2_ensayo
- Qué tienda del v2:   #3 Sucursal Centro | Qué tienda del legacy: #1
- Fecha de negocio:    2026-12-01
- Quién lo ensayó:    <nombre, cargo>
- Cuándo:             <fecha y hora, con zona horaria>
- Veredicto:          el corte puede hacerse (codigo de salida 0)
```

### 3.2 La forma del checklist

El `--json` es **UN JSON y nada más**: una evidencia con texto mezclado no se
puede archivar ni comparar. Esta es su forma (real):

```json
{
    "generated_at": "2026-12-21T16:31:41+00:00",
    "stores": [
        {
            "id": 3,
            "name": "Sucursal Centro",
            "code_name": "CENTRO",
            "families": [
                {
                    "kind": "stock",
                    "count": 5, "certified": 5, "pending": 0, "missing": 0,
                    "balances": [
                        {
                            "entity_type": "product", "entity_id": 25, "entity_name": "SODA FIELD",
                            "amount": "1000.0000", "quantity": "21.0000", "as_of": "2026-12-01",
                            "certified_at": "2026-12-21T16:31:40+00:00", "certified_by": "Rosa Medina",
                            "certified_by_id": 3, "status": "certified"
                        }
                    ]
                }
            ]
        }
    ],
    "summary": {
        "stores": 1, "demo_excluded": 0, "balances": 11,
        "certified": 11, "pending": 0, "missing": 0
    },
    "certified": true
}
```

**Y LA PUERTA DEL ARRANQUE**, que es el tercer papel del mismo ensayo:

```bash
php artisan ops:check-opening-balances
# Saldos de apertura comprobados: 11. Todos estan certificados.
```

### 3.3 Por qué la SALIDA y no los ficheros

**Los ficheros de la extracción NO se archivan, y no es una preferencia: es que
NO EXISTEN**. El comando los borra al terminar (el directorio temporal de
`storage/app/private/ensayo-del-corte/` queda vacío), porque son la **entrada**
del ensayo, no su resultado.

**Y EL ARGUMENTO DE POR QUÉ**: una evidencia que depende de un fichero que el
propio ensayo destruye no se puede revisar el día que se mire. La salida, en
cambio, dice **qué se hizo, con qué cifras, con qué veredicto y con qué fecha**.

---

## 4. Si falla

**El comando no falla en silencio**: dice qué paso falló y por qué.

```
VEREDICTO: esto es lo que falta

Lo que falta:
  6. COMPROBACION de los saldos -> el comando salio con codigo 1
```

| Lo que se ve | Por qué | Dónde se corrige |
|---|---|---|
| `Extraccion de las cifras: FALLO` y el veredicto nombra un **código de producto** | El **valor del stock** no está en el fichero `code,value`, o el producto no tiene código | En el **fichero de valores** (la dirección financiera lo certifica) y en el **legacy** (el código que falta) |
| `3. CARGA de las cifras: FALLO` con `Errores: N` | El catálogo del v2 no resuelve: un cliente sin su identificativo, un proveedor, la cuenta bancaria por su nombre | En el **catálogo del v2** (los clientes por su `tax_id`, el proveedor, la cuenta bancaria por su `name`) |
| `el catalogo no esta cargado: sin productos, el stock no tiene a quien colgar` | No se cargó el catálogo del legacy | Se carga con el propio `--legacy`, o con `ops:import-legacy-catalogue` |
| `SIN MAPEAR: … \| no hay equivalencia declarada` | El legacy trae un nombre que el v2 no tiene (una categoría de gasto, un ingreso, un medio de pago) | En `legacy_catalogue_equivalences` (`LegacyCatalogueEquivalencesSeeder`) |
| `6. COMPROBACION de los saldos: FALLO` y nombra **una tienda del negocio** | A esa tienda le falta un saldo por certificar | En la base de usar y tirar: se firma con `ops:certify-opening-balances` (§2.4) |
| La salida dice `Tiendas de demostracion excluidas: 1` | La tienda de demostración **no** es una tienda del negocio (§1.3) | En ninguna parte: no hay que hacer nada |
| La **emisión fiscal está apagada** (el interruptor bloquea) | El día del corte el v2 emite | En el `.env` del ensayo: `FISCAL_EMISSION_ENABLED=true` |

**Y LO QUE NO SE CORRIGE EN EL v2**: las cifras del legacy. Si el legacy dice
que el cliente debe 697, el v2 carga 697. Un saldo que no cuadra se corrige
**en el legacy** (o en la certificación, con `ops:correct-opening-balances`), y
nunca editando la base del v2 a mano.

**Y EL ENSAYO SE PUEDE REPETIR**, porque es **idempotente**: el import salta
lo ya cargado, la firma salta lo ya firmado y la aplicación salta lo ya
aplicado. El segundo ensayo dice lo mismo que el primero **sin duplicar
nada**:

```
3. CARGA de las cifras: OK
  Lineas leidas: 11 | Importados: 0 | Saltados: 11 | Errores: 0
4. FIRMA de los saldos: OK
  No habia nada que firmar: los saldos que habia ya estaban certificados.
5. APLICACION al estado operativo: OK
  La tienda ya esta aplicada: los saldos certificados ya estan en el estado operativo.

VEREDICTO: el corte puede hacerse
```

**Y CADA ENSAYO EXTRAE EN UN DIRECTORIO NUEVO**, así que una extracción
anterior no estorba, y **no deja basura**: el directorio temporal se borra al
terminar. **EL CORTE ES IDEMPOTENTE TAMBIÉN**: si el día se repite (porque una
firma se cayó a medio camino), el guion se repite entero y no duplica nada.

---

## 5. Las trampas

### 5.1 El 3306 está cerrado en la máquina de desarrollo

**En esta máquina no hay MySQL**: el puerto 3306 está cerrado, así que la
conexión `legacy` no se puede probar contra el legacy de verdad. Por eso la
verificación del ensayo se hace contra el **espejo** de pruebas
(`tests/Fixtures/LegacyFixture.php`), que tiene las **mismas tablas** del legacy
en PostgreSQL.

**Y LO QUE EL ESPEJO NO PRUEBA**: el **motor**. Las cuatro consultas del
extractor se verifican contra MySQL real en el **primer ensayo de enero**: el
espejo prueba la **consulta**, ese ensayo prueba el **motor**.

### 5.2 La base de pruebas es COMPARTIDA, y solo una prueba a la vez

**Todas las pruebas de la suite usan la misma base** (`pos_moderno_v2_test`) y
`RefreshDatabase` hace un `migrate:fresh` en cada test. Por eso **no se puede
lanzar la suite en paralelo**, y **un proceso de pruebas a la vez**: dos `pest`
a la vez se pisan el `migrate:fresh` y las pruebas se mucen sin que nadie
entienda por qué.

**Y `phpunit.local.xml`, porque aquí PostgreSQL solo escucha en IPv6**: el
`phpunit.xml` del repo fuerza `DB_HOST=127.0.0.1`, y en esta máquina el
PostgreSQL **solo escucha en IPv6**. Por eso la suite se corre con la
configuración local (`phpunit.local.xml` es lo mismo que `phpunit.xml` con
`DB_HOST=localhost`):

```bash
./vendor/bin/pest -c phpunit.local.xml tests/Feature/Accounting/RehearsalEvidenceTest.php
```

### 5.3 La conexión `legacy` es MySQL, y solo de lectura

**El v2 NUNCA escribe en el legacy**: es otra máquina y otra base. El ensayo
extrae por esa conexión y escribe en la base de usar y tirar. **Y EL ESPEJO ES
POSTGRESQL**, así que el ensayo contra el espejo solo se puede correr **dentro
de la suite** (donde la configuración de la conexión se sustituye en caliente):
fuera de la suite, la conexión `legacy` es MySQL y habla con el legacy de
verdad.

**Y DOCKER DESKTOP A VECES ESTÁ APAGADO**: la base de pruebas es el
PostgreSQL del `compose.yaml`. Si Docker Desktop está apagado, la suite falla
con un error de conexión que no dice nada del ensayo.

### 5.4 El apagado del `sync.php` NO se ensaya: es manual

**Es el otro de los dos pasos del corte que no se ensayan**, y **no se puede
ensayar desde el v2**: el `sync.php` corre en el **servidor maestro del
legacy**, que es otra máquina.

**Lo que sí se puede** es dejar la **evidencia fechada** preparada (§3.1, el
tercer papel): quién lo apagó, cuándo, qué cambió (`SYNC_ENABLED=false` en el
`.env` del servidor maestro) y cómo se comprobó (una petición a `sync.php`
responde 403). El guion del apagado está en
[`guia-ventana-solo-lectura-legacy.md`](guia-ventana-solo-lectura-legacy.md) §6.

### 5.5 El ensayo dice contra qué base escribe: míralo

La primera línea del ensayo dice **contra qué base está escribiendo**. Si no
dice la base de usar y tirar, el ensayo se hace **contra la base real**: se
para y se comprueba el `DB_DATABASE`.

---

## 6. Lo que esta guía NO decide

- **La fecha del corte**: se decide al desplegar, cuando el cliente certifica
  los saldos.
- **Si la tienda de demostración se apaga en la base real**: es una decisión
  del despliegue (en el ensayo ya no hace falta: la puerta no la cuenta, §1.3).
- **El apagado del `sync.php`**: es otro servidor, y es manual (§5.4).
- **El portal del SENIAT** y la **remisión mensual**: fuera de este corte.

---

## Referencias del repositorio

| Qué | Dónde |
|---|---|
| **El comando que ENSAYA el día entero** | `app/Console/Commands/CutoverDryRunCommand.php` |
| La extracción de las cifras (las consultas) | `app/Domain/Cutover/LegacyBalanceExtractor.php` |
| La extracción del catálogo | `app/Domain/Cutover/LegacyCatalogueExtractor.php` |
| Los interruptores que el día exige | `app/Domain/Cutover/CutoverSwitches.php` |
| **El comando del checklist** | `app/Console/Commands/OpeningBalancesChecklistCommand.php` |
| El checklist (la hoja que se firma) | `app/Domain/Accounting/OpeningBalanceChecklist.php` |
| La puerta del arranque | `app/Console/Commands/CheckOpeningBalancesCommand.php` |
| Las tiendas que cuentan (y la de demostración, que no) | `app/Domain/Stores/BusinessStores.php` |
| La prueba del ensayo contra el espejo | `tests/Feature/Accounting/RehearsalEvidenceTest.php` |
| La prueba de que la guía se puede ejecutar | `tests/Architecture/RehearsalGuideTest.php` |
| **La guía del CORTE** (el día y el apagado) | `docs/guia-ventana-solo-lectura-legacy.md` |
| Lo que falta para poder ensayar | `docs/estimacion-del-corte.md` §3 |
