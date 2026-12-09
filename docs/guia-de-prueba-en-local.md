# Guía de prueba en local

**Por qué existe este documento**: en esta máquina las pruebas fallan por
**dos motivos que no son del código** ✅, y quien no los conoce busca un defecto
donde no lo hay ✅.

1. **PostgreSQL y Redis escuchan solo en IPv6** ✅ (el reenvío de puertos de
   Docker Desktop está roto ✅). `127.0.0.1` **acepta** la conexión y **no
   contesta** ✅ → timeout ✅.
2. **El `phpunit.xml` versionado fuerza `DB_HOST=127.0.0.1`** ✅ (la CI lo
   necesita ✅ ✅) → en local hay que usar las **copias locales** ✅
   (`phpunit.local.xml` ✅ y `phpunit.local.inverso.xml` ✅), que viven en
   `.git/info/exclude` ✅ → **git ni las ve** ✅ → **si las borras, la suite sale
   roja por timeout** ✅ y parece un defecto ✅.

---

## 0. Antes de nada

- **Docker Desktop corriendo** ✅ — sin él no hay PostgreSQL ✅ y no hay nada ✅.
- **El disco D: sin errores** ✅ (ya se le pasó `chkdsk` ✅).
- La base de desarrollo **con las migraciones al día** ✅.

## 1. Dejar la base al día

Cada vez que traigas `main` ✅ (las unidades traen migraciones ✅):

```powershell
cd D:\htdocs\pos-moderno-v2
git pull
php artisan migrate
php artisan db:seed      # la primera vez, o si la base está vacía
```

Los usuarios de demostración ✅:

| Correo ✅ | Clave ✅ | Rol ✅ |
|---|---|---|
| `test@example.com` ✅ | `password` ✅ | superusuario ✅ |
| `cashier@example.com` ✅ | `password` ✅ | cajero ✅ |

## 2. Las pruebas

**La focalizada** ✅ (la del día a día ✅ — la entera tarda 42-66 min ✅):

```powershell
php vendor/bin/pest -c phpunit.local.xml tests/Feature/Pos
```

**Un archivo o un filtro** ✅:

```powershell
php vendor/bin/pest -c phpunit.local.xml tests/Feature/Pos/GiftCardStatementTest.php
php vendor/bin/pest -c phpunit.local.xml --filter="tarjeta"
```

**La completa, en los dos órdenes** ✅ (la CI la corre en 6m30s ✅):

```powershell
php vendor/bin/pest -c phpunit.local.xml
php vendor/bin/pest -c phpunit.local.inverso.xml
```

> **Una sola corrida a la vez** ✅. Dos `migrate:fresh` simultáneos se tiran el
> esquema del otro ✅ y producen **decenas de fallos falsos** ✅.

## 3. Las otras puertas

```powershell
php vendor/bin/pint --test
npm run lint:check
npm run typecheck
npm run build
npm run e2e            # la primera vez: npm run e2e:install
```

> **El E2E levanta su propio servidor** ✅ en el `8123` ✅ (el `webServer` de
> `playwright.config.ts` ✅, con `reuseExistingServer: false` ✅). Si ya tienes
> un servidor propio en el `8123` ✅, **el E2E no arranca** ✅: páralo ✅ o
> muévelo de puerto ✅ con `$env:E2E_PORT=8124` ✅.

## 4. Levantar la app para verla

```powershell
php artisan serve --host=127.0.0.1 --port=8123
```

→ <http://127.0.0.1:8123/> ✅

**Pararla**:

```powershell
Get-NetTCPConnection -LocalPort 8123 -State Listen | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force }
```

## 5. El diagnóstico: qué significa cada fallo

| Síntoma ✅ | Qué es ✅ | Qué hacer ✅ |
|---|---|---|
| `SQLSTATE[08006] timeout expired` ✅ | la **red** ✅ (IPv4 contra un Postgres que solo habla IPv6 ✅) | usa `localhost` ✅ y `-c phpunit.local.xml` ✅ |
| `Connection refused` ✅ | **Docker Desktop no está corriendo** ✅ | levántalo ✅ |
| `El catálogo no tiene la clave '…'` ✅ | la base está **atrásada** ✅ | `php artisan migrate` ✅ y `php artisan db:seed` ✅ |
| `SQLSTATE[42703] column … does not exist` ✅ | la base está **atrásada** ✅ (o una consulta tuya está mal ✅) | `php artisan migrate` ✅ |
| `eslint` se cae antes de imprimir nada ✅ | `storage/` estaba **corrupto** ✅ (el disco D: ✅) | `chkdsk D:` ✅ y luego `Remove-Item storage\build_corrupto -Recurse -Force` ✅ |

## 6. El orden de una unidad (el método)

1. La suite **focalizada** ✅.
2. Las **puertas** ✅ (pint ✅, lint ✅, typecheck ✅, build ✅).
3. El **arnés** ✅: el recorrido del dominio de verdad ✅, no un "smoke test" ✅.
4. El **PR** ✅ con su plantilla ✅.
5. La **CI** ✅: los tres jobs ✅ (`ci` ✅, `quality` ✅, `e2e` ✅) ✅.
6. El **cierre** ✅: el marcador en `tasks.md` ✅ y la sección de evidencia en
   `apply-progress.md` ✅ ✅.
