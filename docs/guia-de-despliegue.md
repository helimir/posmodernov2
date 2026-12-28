# La guía de despliegue

- **Ámbito**: Fase 3 — F3-23 (la guía de despliegue y el comando que lo
  comprueba).
- **Para quién**: el **técnico que instala** y el **que opera**. La instalación
  va paso a paso; la operación, sección a sección, con lo que hay que mirar.
- **Lo que NO está aquí, y por qué**: el **corte con el legacy** tiene su
  propia guía ([`guia-ventana-solo-lectura-legacy.md`](guia-ventana-solo-lectura-legacy.md)),
  el **agente LAN** tiene su propio repositorio
  ([`helimir/posmoderno-agente-lan`](https://github.com/helimir/posmoderno-agente-lan))
  y el **código** no se toca en un despliegue.

---

## 0. Por qué esta guía

El README decía, en una lista de seis puntos, *"Lo que falta para verlo en
producción"*: un VirtualHost, el build, la base migrada y sembrada, el
`APP_KEY`, el trabajador de la cola y el planificador.

Esa lista es una lista de **pendientes**, no una guía. Quien la siga no sabe
**en qué orden**, **con qué comprobación** ni **qué trampas** hay. Esta guía es
la lista convertida en procedimiento: el orden, el comando que lo comprueba, y
las trampas escritas.

Y hay un comando que hace la comprobación:

```bash
php artisan ops:check-deployment
```

**El código de salida es el veredicto**, como en `ops:check-opening-balances`:
cero cuando el despliegue está listo, distinto de cero cuando falta algo. Y
el comando **nombra lo que falta**: no dice "algo va mal", dice *qué*.

---

## 1. Los requisitos

| Herramienta | Versión | Para qué |
|---|---|---|
| PHP | **8.2** o superior | El framework (`composer.json` exige `^8.2`) |
| Composer | 2 | Las dependencias de PHP |
| Node.js | 20 o superior | **Solo el build**: en el servidor que sirve no hace falta |
| PostgreSQL | **17** | La base |
| Redis | **7** | La cache, la cola y los nonces del sync |
| Un servidor web | con **TLS** | Apache o Nginx, con un certificado |

### 1.1 Las extensiones de PHP

Las que el árbol de dependencias exige de verdad:

| Extensión | Por qué |
|---|---|
| `pdo_pgsql` | La base es PostgreSQL. **Sin ella no hay conexión.** |
| `intl` | El renderizador ESC/POS (`mike42/escpos-php`) la exige: el ticket lleva formatos y números |
| `mbstring`, `ctype`, `json`, `openssl`, `tokenizer`, `fileinfo`, `filter`, `session`, `pcre`, `dom`, `libxml`, `xml`, `zlib` | Las que exige el framework y sus dependencias |

`bcmath` y `curl` son **recomendaciones**, no requisitos: el motor de decimal
tiene un equivalente en PHP puro (más lento) y el cliente HTTP tiene un
transportador sin `curl`.

Y una nota que no está en el README: **la extensión `redis` de PECL no hace
falta**. La aplicación usa `predis`, que es PHP puro.

### 1.2 PostgreSQL 17 — y **no** SQLite

El motor de producción es **PostgreSQL 17**. SQLite **no** es una opción de
despliegue: el **bloqueo de filas** y la **reserva fiscal atómica** no se
prueban igual, y un despliegue sobre SQLite es un despliegue que no es el que
se ha probado. Por eso la suite de Pest corre contra PostgreSQL y no contra
SQLite.

### 1.3 Redis 7

De Redis dependen la **cache**, la **cola** (si `QUEUE_CONNECTION=redis`) y los
**nonces** del sync del legacy (el anti-replay depende de un `SET NX EX`
atómico).

### 1.4 Un servidor web con TLS

**TLS no es una recomendación**: el canal del agente LAN **exige** TLS, y el
comprobante y su enlace de consulta son públicos.

---

## 2. La instalación, paso a paso

Los comandos de abajo son de **Linux** (el servidor de referencia); en Windows
cambian las rutas, no el orden.

### 2.1 El código

```bash
git clone https://github.com/helimir/posmodernov2.git /var/www/posmodernov2
cd /var/www/posmodernov2
git checkout main
```

### 2.2 Las dependencias de PHP

```bash
composer install --no-dev --optimize-autoloader
```

### 2.3 El build de los assets

```bash
npm ci
npm run build
```

Esto genera **`public/build/manifest.json`**. Sin ese fichero **las páginas no
renderizan**: Vite lanza su `ViteManifestNotFoundException` y el fallo se lee
como un defecto de la aplicación cuando en realidad es del despliegue.

> Node **no hace falta** en el servidor que sirve: el build se hace una vez y
> se despliega el resultado.

### 2.4 El fichero de entorno

```bash
cp .env.example .env
```

Y después, **editar** `.env` (la §3 dice qué claves importan y por qué).

### 2.5 La clave de la aplicación

```bash
php artisan key:generate
```

> **TRAMPA**: cambiar `APP_KEY` **invalida las sesiones y las cookies** que ya
> había. Nadie queda dentro y hay que entrar otra vez. Se genera **una vez**,
> al instalar, y no se toca más.

### 2.6 La base de datos

La base la crea el administrador del servidor (PostgreSQL 17, con su rol y sus
permisos), y la aplicación la migra y la siembra:

```bash
php artisan migrate --seed
```

**`migrate --seed` SIEMBRA**, y los seeders son idempotentes: sembrar dos veces
no duplica ninguna fila. Lo que siembra, además del esquema:

- el **catálogo de tipos de asiento** y el **mapa de traducción** del terminal
  legacy;
- las **monedas, los países y los formatos numéricos**, con los **perfiles
  fiscales** de los países sembrados (y sus dos series);
- la **tienda de demostración** (`code_name = 'DEMO'`), con su RIF de
  demostración (`DEMO-J-000000000-0`), su **plan de cuentas**, su **medio de
  pago**, su **destino de impresión** y su **catálogo** (productos, marcas,
  unidades y un cliente);
- el **catálogo de permisos** y los **tres roles** por defecto;
- el **saldo de apertura de caja**, **sin certificar** (la certificación es un
  acto humano);
- el **catálogo de traducciones** (el copy de la aplicación es dato);
- **dos usuarios de demostración**: `test@example.com` (superusuario) y
  `cashier@example.com` (cajero), ambos con contraseña `password`.

### 2.7 Los usuarios de verdad

Los dos usuarios de la semilla son **de demostración**: antes de que la tienda
abra, hay que **crear los usuarios reales** desde la pantalla `/usuarios` y
**cambiar o eliminar** los de demostración.

Y lo mismo con la **tienda de demostración**: su RIF (`DEMO-J-000000000-0`) no
identifica a nadie, y el art. 8.4 de la providencia exige el número de RIF
del emisor en el comprobante. **Se cambia por el RIF real de la tienda antes
de emitir comprobantes de verdad.**

### 2.8 El VirtualHost

**El `DocumentRoot` es `public/`**, nunca la raíz del repositorio: fuera de
`public/` está el `.env`, el código y los backups, y nada de eso se sirve por
HTTP.

**Apache**:

```apache
<VirtualHost *:443>
    ServerName pos.ejemplo.com
    SSLEngine on
    SSLCertificateFile    /etc/ssl/certs/pos.ejemplo.com.crt
    SSLCertificateKeyFile /etc/ssl/private/pos.ejemplo.com.key

    DocumentRoot /var/www/posmodernov2/public
    <Directory /var/www/posmodernov2/public>
        AllowOverride All
        Require all granted
    </Directory>

    # El almacenamiento y la cache NO se sirven por HTTP (ahi viven los
    # backups y el codigo), pero el servidor web TIENE que poder escribirlos.
    <Directory /var/www/posmodernov2/storage>
        Require all denied
    </Directory>
    <Directory /var/www/posmodernov2/bootstrap/cache>
        Require all denied
    </Directory>
</VirtualHost>
```

**Nginx**:

```nginx
server {
    listen 443 ssl;
    server_name pos.ejemplo.com;

    ssl_certificate     /etc/ssl/certs/pos.ejemplo.com.crt;
    ssl_certificate_key /etc/ssl/private/pos.ejemplo.com.key;

    root /var/www/posmodernov2/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ ^/(storage|bootstrap/cache) { deny all; }
}
```

### 2.9 Los permisos del almacenamiento

**Quien escribe es el servidor web**, no el usuario del shell: sus permisos no
son los del administrador.

```bash
chown -R www-data:www-data /var/www/posmodernov2/storage
chmod -R 775 /var/www/posmodernov2/storage
```

### 2.10 La comprobación

```bash
php artisan ops:check-deployment
```

Cero de salida: el despliegue está listo. Distinto de cero: el comando ha
dicho **qué** falta (§7).

---

## 3. La configuración: las claves que importan y **por qué**

> La columna **"Por defecto"** es el valor que trae `.env.example` (lo que
> queda al hacer `cp .env.example .env`), o el del framework cuando la
> variable no está en el ejemplo.

### 3.1 La aplicación

| Clave | Por defecto | Por qué importa |
|---|---|---|
| `APP_ENV` | `local` | En producción, `production`. Es lo que decide si se muestran las trazas |
| `APP_KEY` | (vacía) | Cifra las sesiones y las cookies. **Se genera una vez** y no se toca (§2.5) |
| `APP_DEBUG` | `true` | En producción, `false`: con el depurador encendido los errores muestran la traza al usuario, con el nombre de la tabla y la consulta |
| `APP_URL` | `http://localhost` | **De aquí salen el QR del comprobante y el enlace público de consulta.** Con la URL de ejemplo, el QR lleva a ninguna parte (§9.1) |
| `APP_TIMEZONE` | `UTC` | La zona horaria **del servidor**, que es el **respaldo**. La fecha de negocio la resuelve la **tienda** (§9.4) |

### 3.2 La base y Redis

| Clave | Por defecto | Por qué importa |
|---|---|---|
| `DB_CONNECTION` | `pgsql` | El motor. **SQLite no vale** (§1.2) |
| `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `127.0.0.1` / `5432` / … | La conexión. El motor de producción es **PostgreSQL 17** |
| `REDIS_HOST` / `REDIS_PORT` / `REDIS_PASSWORD` | `127.0.0.1` / `6379` / — | La cache, la cola y los nonces |
| `QUEUE_CONNECTION` | `redis` | **Asíncrona**: con `sync` los trabajos se ejecutan dentro de la petición y **no hay trabajador que arrancar** (§4.2) |
| `CACHE_STORE` | `redis` | La cache |
| `SESSION_DRIVER` | `database` | Las sesiones viven en la base |

### 3.3 El correo

| Clave | Por defecto | Por qué importa |
|---|---|---|
| `MAIL_MAILER` | `log` | **El transporte real.** Con `log` los correos **no salen**: se escriben en el log, y el acuse de entrega dirá *"sent"* sin que nadie lo recibiera (§9.5) |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_ENCRYPTION` | … | Los datos del SMTP del cliente |
| `MAIL_FROM_ADDRESS` | `hello@example.com` | El remitente. **Cambiarlo**: el cliente recibe el comprobante desde aquí |

### 3.4 Los interruptores de módulo

**No se cambian en un despliegue**: se **documentan** y se **avisan**. El
comando de comprobación dice cuáles están **encendidos** (y son los que el
cliente tiene que revisar), y sale con código cero: encenderlos es una
decisión de una persona.

| Variable | Estado por defecto | Qué apaga o enciende |
|---|---|---|
| `FISCAL_EMISSION_ENABLED` | `false` | La emisión fiscal. Apagada hasta que el canal del país esté validado |
| `FISCAL_ENVIRONMENT` | `testing` | El despliegue fiscal: `testing` o `production`. Elige la **fila de entorno** del perfil fiscal, nunca un país |
| `FISCAL_DELIVERY_ENABLED` | **`true`** | La entrega del comprobante al cliente (correo y consulta pública). **No** es un canal fiscal: depende del transporte de correo del cliente, y **un comprobante ya emitido tiene que llegar igual aunque la emisión se apague** |
| `SYNC_ENABLED` | `false` | El protocolo de sync v2 (el maestro acepta lotes) |
| `SYNC_LEGACY_ADAPTER_ENABLED` | `false` | El adaptador del terminal legacy. **El corte no depende de él** (§6) |
| `PRINT_LAN_AGENT_ENABLED` | `false` | El canal del agente de impresión LAN |
| `PRINT_REQUIRE_TLS` | `true` | Si el canal del agente **exige** TLS. **Apagarlo es una decisión explícita del operador**, para una LAN que ya no sale de la tienda |

---

## 4. Los servicios que tienen que correr

**Son tres, y son tres procesos distintos.** El servidor web no es ninguno de
los otros dos.

| Servicio | Qué es | Sin él |
|---|---|---|
| **El web** | Apache o Nginx con PHP-FPM | No hay interfaz |
| **El trabajador de la cola** | `php artisan queue:work` | Los correos de la entrega y los trabajos de impresión **no salen** (§9.3) |
| **El planificador** | `php artisan schedule:run`, cada minuto | No se barren los leases, no se emite lo pendiente, no se entrega (§9.4) |

### 4.1 El web

El VirtualHost de la §2.8. Su salud se comprueba con la ruta de salud del
framework:

```bash
curl -I https://pos.ejemplo.com/up
```

### 4.2 El trabajador de la cola

```bash
php artisan queue:work --tries=3 --timeout=90 --sleep=1
```

Como servicio (systemd), en `/etc/systemd/system/posmodernov2-worker.service`:

```ini
[Unit]
Description=POS Moderno v2 · trabajador de la cola
After=network.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/posmodernov2
ExecStart=/usr/bin/php artisan queue:work --tries=3 --timeout=90
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

### 4.3 El planificador

Una línea de **cron**, cada minuto:

```cron
* * * * * cd /var/www/posmodernov2 && php artisan schedule:run >> /dev/null 2>&1
```

El plan está en `App\Console\Schedule\PosSchedule` (`app/Console/Schedule/PosSchedule.php`)
y son nueve tareas:

| Tarea | Cada cuanto | Qué hace |
|---|---|---|
| `ops:print-lease-sweep` | cada minuto | Devuelve a la cola el trabajo de impresión cuyo agente murió con él en las manos |
| `ops:print-pump` | cada minuto | Escribe en las impresoras de red que escribe el servidor |
| `ops:emit-fiscal` | cada cinco minutos | Reproduce la emisión de lo pendiente (sin quemar el correlativo) |
| `ops:deliver-receipts` | cada cinco minutos | Reproduce la entrega de los comprobantes sin acuse |
| `ops:deliver-quotations` | cada cinco minutos | Reproduce el correo de la cotización cuyo acuse no está acusado: los que fallaron y los que quedaron en curso con el lease caducado. Un correo ya enviado no se vuelve a enviar |
| `ops:deliver-enrollment-notices` | cada cinco minutos | Reproduce el aviso del alta a quien la pidió |
| `ops:expire-enrollment-requests` | cada cinco minutos | Cierra las solicitudes de alta vencidas: las cierra el tiempo, sin autor, y avisa a quien las pidió de que caducaron |
| `ops:backup` | cada noche, a las 02:00 | Respalda la base y purga los respaldos viejos |
| `ops:audit-purge` | cada noche, a las 03:00 | Purga la auditoría que pasa de un año |

El plan se puede mirar:

```bash
php artisan schedule:list
```

### 4.4 Lo que el comando **no** puede saber

`ops:check-deployment` comprueba que la cola está **configurada** para que haya
un trabajador y que el plan **declara** sus tareas. **No puede saber si los
procesos están vivos**: eso lo mira el operador (`systemctl status`, `ps`) o el
monitor del sistema.

---

## 5. El agente LAN

El agente de impresión **no está en este repositorio**. Está en el suyo:

> **[`helimir/posmoderno-agente-lan`](https://github.com/helimir/posmoderno-agente-lan)** —
> el servicio nativo de Windows que se instala en el PC de la caja y escribe en
> la impresora térmica los tickets que el servidor ya ha generado.

Su instalación, su configuración y su empaquetado están **en el README de su
repositorio**. Aquí solo va lo que el servidor tiene que cumplir.

### 5.1 El canal **exige** TLS

El token del agente es **la credencial de una caja** y el trabajo lleva
**datos fiscales**: sin cifrar, cualquiera que espie la LAN tiene lo que el
agente tiene.

- El servidor **exige** TLS en el canal del agente (`PRINT_REQUIRE_TLS`, por
  defecto `true`).
- El agente **no desactiva la validación, nunca**: no hay un flag para
  "aceptar certificados inválidos", y no se debe añadir.
- El **certificado tiene que ser válido para el nombre** que usa el agente
  (`Server.BaseUrl`): un certificado de otro nombre, o autofirmado sin
  confianza en la máquina del agente, **no conecta**.

### 5.2 El registro del agente

El secreto de registro lo genera el administrador del servidor:

```bash
php artisan ops:print-agent-registration-secret <store-id>
```

Es **de un solo uso** (rota en cada ejecución) y se entrega **en mano**. Con
`PRINT_LAN_AGENT_ENABLED` apagado, el canal del agente **no** acepta
registros: se enciende cuando los destinos y la rotación del token están
validados.

---

## 6. El corte con el legacy

**El corte tiene su propia guía** y no se repite aquí:

> **[`guia-ventana-solo-lectura-legacy.md`](guia-ventana-solo-lectura-legacy.md)** —
> la ventana de solo lectura del legacy: el checklist de los cuatro saldos que
> hay que certificar, el aviso al cliente y al contador, y el apagado del
> `sync.php` con evidencia fechada.

Lo único que el despliegue tiene que respetar de ese corte es **el orden**:

1. Se enciende el v2 con los saldos ya certificados.
2. Se apaga el `sync.php` del legacy **ese mismo día**.
3. Se guarda la evidencia de los dos pasos.

**Nunca antes.** Si el legacy se apaga antes, los terminales siguen vendiendo
en la base vieja y el v2 queda con stocks distintos el primer día. El corte
no es un cambio de sistema: es la **congelación** de la base vieja y la
**partida** de la nueva, y las dos cosas pasan a la misma hora.

Y el `SYNC_LEGACY_ADAPTER_ENABLED` del v2 **sigue apagado**: es otra cosa (el
receptor del protocolo en el v2), y **el corte no depende de él**.

---

## 7. La verificación

### 7.1 La puerta: `ops:check-deployment`

```bash
php artisan ops:check-deployment
```

**El código de salida es el veredicto.** Cero: listo. Distinto de cero: falta
algo, y el comando lo ha dicho.

| Comprobación | Qué mira | Qué pasa si falla |
|---|---|---|
| El manifiesto de Vite | Que exista `public/build/manifest.json` | Las páginas no renderizan |
| La clave (`APP_KEY`) | Que esté puesta y sea una clave válida (32 bytes en base64) | Las sesiones y las cookies no se cifran |
| La URL pública (`APP_URL`) | Que sea una URL absoluta con `http`/`https` y **no** la de ejemplo | El QR del comprobante lleva a ninguna parte |
| El entorno | `APP_ENV` y `APP_DEBUG` | Con el depurador encendido en producción, los errores muestran la traza |
| El motor de la base | Que sea `pgsql` | SQLite no vale (§1.2) |
| La versión de PostgreSQL | Que sea 17 o superior | El motor de producción es 17 |
| La base migrada | Que **todas** las migraciones estén aplicadas | El esquema falla en la primera venta que toca una tabla nueva |
| Redis | Que responda | Sin cache, sin cola y sin nonces |
| Las extensiones de PHP | Que estén cargadas | El framework ni arranca |
| El almacenamiento | Que sea escribible | Las vistas, las sesiones y los logs no se escriben |
| Los interruptores | Que estén en el estado que declara la instalación | **Avisa**, no falla: encenderlos es decisión de una persona |
| El trabajador de la cola | Que la cola sea asíncrona | Con `sync` no hay trabajador que arrancar |
| El planificador | Que el plan declare sus seis tareas | El planificador no ejecutaría nada |
| El transporte del correo | Que no sea `log`/`array` | **Avisa**: los correos no salen (§9.5) |

### 7.2 La venta de prueba

Con el despliegue listo, una venta de verdad y su comprobante:

```bash
php artisan ops:smoke-sale
```

El comando monta el escenario, ejecuta un **cobro real** e imprime la
anatomía de la venta. Sus comprobaciones finales **son el código de salida**.

### 7.3 La puerta operativa

```bash
php artisan ops:check-opening-balances
```

Mientras haya un saldo de apertura sin **certificar**, su código de salida es
distinto de cero: es la puerta que se cruza el día del corte.

### 7.4 El respaldo

```bash
php artisan ops:backup
```

El motor **verifica** el fichero con `pg_restore --list` antes de darlo por
bueno, y **borra** el fichero si no se puede leer. El planificador lo hace
cada noche a las 02:00; este comando es el manual.

---

## 8. El rollback

### 8.1 El código

```bash
cd /var/www/posmodernov2
git checkout <etiqueta-o-commit-anterior>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

El `DocumentRoot` y el `.env` **no se tocan**: la clave y la base se quedan.

### 8.2 Los interruptores

Un interruptor se **apaga**, nunca se "revierte":

- `FISCAL_EMISSION_ENABLED=false` apaga la emisión **sin renumerar nada**.
- `FISCAL_DELIVERY_ENABLED=false` deja de entregar comprobantes (y dice por
  qué en el aviso del comando).
- `SYNC_ENABLED=false` y `SYNC_LEGACY_ADAPTER_ENABLED=false` apagan el sync.

> **La numeración fiscal NO se toca nunca.** Una vez emitido un documento, el
> correlativo es **irrecuperable por diseño**: no se borra
> `fiscal_document_reservations` ni `fiscal_series`, y no se renumera. Se
> apaga la emisión y se sigue.

### 8.3 Los datos

El respaldo se hace con `ops:backup` (§7.4) y se restaura con:

```bash
php artisan ops:restore --file=<fichero> --force
```

**Sin `--force` el comando no hace nada**: es el mismo cuidado que la firma de
un saldo.

Y lo que **no** se deshace con un rollback de código: lo ya emitido. Los
comprobantes emitidos, sus números y sus reservas se quedan; lo que se apaga
es la **emisión de los siguientes**.

---

## 9. Las trampas, escritas

### 9.1 La `APP_URL`

**De la `APP_URL` salen el QR del comprobante y el enlace público de
consulta.** El token es lo que **protege**; la URL es **cómo se llega**. Con la
URL de ejemplo (`http://localhost`), el QR del comprobante lleva a una URL que
**no lleva a ninguna parte**: el papel está impreso y no lleva a ningún sitio.

La URL es **absoluta**, porque del papel no se navega a una ruta relativa.

### 9.2 La `APP_KEY`

**Cambiarla invalida las sesiones y las cookies**: nadie queda dentro y hay que
entrar otra vez. Se genera **una vez**, al instalar, y no se toca más. La que
trae `.env.example` está **vacía**, y una clave vacía es la que se cuela en un
despliegue que nadie revisó.

### 9.3 La cola sin trabajador

La cola y el planificador son **procesos aparte** del servidor web: **no basta
con el web**. Sin el trabajador, el correo de la entrega del comprobante al
cliente y el reintento de impresión **se encolan y no se ejecutan**: nadie se
entera, porque no hay error, solo silencio.

### 9.4 El planificador sin correr

Sin `schedule:run` cada minuto: **no se barren los leases** (un trabajo de
impresión cuyo agente murió con él en las manos se queda para siempre),
**no se emite lo pendiente** (la venta que quedó a medio camino, con su
comprobante en borrador, nunca se convierte en documento) y **no se entrega**
(el comprobante emitido sin acuse no llega al cliente).

Y con el planificador corriendo, **la fecha de negocio la resuelve la
tienda**, no el servidor: la zona horaria del **servidor** (`APP_TIMEZONE`)
es solo el **respaldo** cuando la tienda no declara la suya. La de la tienda
es **DATO** (`store_settings.timezone`), y se cambia en la pantalla
`/settings/store`, no en el `.env`.

### 9.5 `MAIL_MAILER=log` no envía correo

Con el transporte `log`, los correos **se escriben en el log**: **no salen**.
Y lo peor no es que no llegue, es que **el acuse de entrega dirá *"sent"***:
parece que funciona, y nadie lo recibió.

### 9.6 El manifiesto

Sin `public/build/manifest.json` **las páginas no renderizan**. El fallo se
lee como un defecto de la aplicación (Vite lanza su
`ViteManifestNotFoundException`) cuando en realidad es del despliegue.

### 9.7 El agente

Su canal **exige** TLS y su **certificado tiene que ser válido para el
nombre** que usa el agente. El agente **no desactiva la validación, nunca**.

### 9.8 El `storage` escribible

Quien escribe es el **servidor web**, no el usuario del shell. Sin permiso de
escritura en `storage/`, las vistas compiladas, las sesiones y los logs no se
escriben, y el fallo aparece en el log del servidor, no en la pantalla.

### 9.9 `migrate --seed` siembra

`php artisan migrate --seed` **siembra**, y el seeder de la demostración
también **crea la tienda de demostración** (`code_name = 'DEMO'`, con su RIF de
ejemplo) y los **dos usuarios de demostración**. En una instalación de verdad,
la tienda y los usuarios de verdad se crean **después**, y los de
demostración se cambian o se eliminan (§2.7).

### 9.10 El `TRUNCATE` de los tests

**Si vas a correr la suite contra la base de despliegue, no lo hagas**: el
`TRUNCATE` de los tests **toca tablas sembradas** (la semilla escribe filas
con `legacy_column = '*'`, que es el mapa de traducción del terminal legacy) y
las borra. La suite corre contra **otra** base (`pos_moderno_v2_test`), y el
E2E contra **otra** más (`pos_moderno_v2_e2e`).

---

## 10. Lo que esta guía NO decide

- **El corte con el legacy**: tiene su guía (§6).
- **El agente LAN**: tiene su repositorio (§5).
- **El adaptador del Portal del SENIAT**: bloqueado por el Manual Técnico del
  art. 41 y la API. No se escribe ni una línea sin tenerlos en la mano.
- **La fecha del corte**: se decide **al desplegar**, cuando el cliente
  certifica los saldos.
- **Los interruptores**: no se cambian en un despliegue; se documentan y se
  avisan (§3.4).

---

## Referencias del repositorio

| Qué | Dónde |
|---|---|
| **El comando de comprobación** | `app/Console/Commands/CheckDeploymentCommand.php` |
| **Las comprobaciones** | `app/Support/Deployment/DeploymentReadiness.php` |
| **Los requisitos (la verdad única)** | `config/deployment.php` |
| El plan del planificador | `app/Console/Schedule/PosSchedule.php` |
| La puerta del arranque operativo | `app/Console/Commands/CheckOpeningBalancesCommand.php` |
| La venta de prueba | `app/Console/Commands/SmokeSaleCommand.php` |
| El respaldo y la restauración | `app/Console/Commands/BackupCommand.php`, `app/Console/Commands/RestoreCommand.php` |
| El secreto de registro del agente | `app/Console/Commands/PrintAgentRegistrationSecretCommand.php` |
| El QR y la URL de consulta | `app/Domain/Fiscal/PublicReceiptToken.php` (`config('app.url')` + `/comprobante/` + token) |
| La zona horaria de la tienda | `store_settings.timezone` (la pantalla `/settings/store`) |
| **La guía del corte** | `docs/guia-ventana-solo-lectura-legacy.md` |
| **El agente LAN** | <https://github.com/helimir/posmoderno-agente-lan> |
