# Apply progress — fase0-fundaciones

**Change**: `fase0-fundaciones` · **Unidades aplicadas**: PR1-ciimientos-a · PR2-ciimientos-b · PR3-pais-fiscal-a · PR4-pais-fiscal-b · PR5-pais-fiscal-c · PR6-pais-fiscal-d · **PR7-numeracion-a (esta)**
**Mode**: Strict TDD (`strict_tdd: true`, runner `./vendor/bin/pest` sobre PostgreSQL 17 `pos_moderno_v2_test`)
**Chain strategy**: `stacked-to-main` · **Presupuesto**: 800 líneas por PR

## Estado

| Tarea | Estado | Nota |
|---|---|---|
| 0.1.1 Dependencias de dominio | ✅ | `brick/math` ^0.14.8, `mike42/escpos-php` ^5.0 (PR1) |
| 0.1.1-T | ✅ | `tests/Unit/DomainDependenciesTest.php` |
| 0.1.2 Segunda conexión `pgsql_b` | ✅ | `config/database.php` (PR1) |
| 0.1.2-T | ✅ | `tests/Feature/Database/SecondConnectionTest.php` |
| 0.1.3 Interruptores de módulo | ✅ | `config/fiscal.php`, `config/sync.php`, `config/print.php`, `.env.example` (PR1) |
| 0.1.3-T | ✅ | `tests/Feature/Domain/ModuleSwitchesTest.php` |
| 0.1.4 Migrations M04 + M05 | ✅ | `stores`/`store_settings`/`store_fiscal_registrations` · `roles`/`permissions`/`role_permissions`/`role_store_scopes`/`login_logs`/`dashboard_shortcuts` (PR1) |
| 0.1.4-T | ✅ | `tests/Feature/Domain/TypedStoreAndPermissionTablesTest.php` |
| 0.1.5 Migrations M06 + M07 | ✅ | edición de la migración base de `users` + `password_reset_tokens`/`user_settings` + `settings` (PR1) |
| 0.1.5-T | ✅ | `tests/Feature/Domain/PasswordAndTypedSettingsTest.php` |
| 0.1.6 M25 + M26 | ✅ | M25: `languages`/`language_translations`/`sms_providers`/`message_templates`/`sms_messages` (outbox) · M26: `audit_logs` (auditoría de negocio) |
| 0.1.6-T | ✅ | `tests/Feature/Domain/SmsProviderCredentialsTest.php` |
| 0.1.7 Modelos base | ✅ **cerrada** | los **13** modelos existen: 8 base + `User` (PR1) y 5 de i18n/outbox + `AuditLog` (PR2) |
| 0.1.7-T | ✅ | `tests/Feature/Domain/ModelCastsTest.php` (extendido de 8 a 13 modelos) |
| 0.2.1 Migrations M01 | ✅ | `countries`/`currencies`/`number_formats`: el formato del correlativo es una fila (PR3) |
| 0.2.1-T | ✅ | `tests/Feature/Domain/NumberFormatAsDataTest.php` |
| 0.2.2 Migration M02 | ✅ | perfil fiscal + 5 satélites + `fiscal_providers` (decisión de PR3, aplicada en PR4) |
| 0.2.2-T | ✅ | `tests/Feature/Domain/FiscalProfileLayerTest.php` (PR4) |
| 0.2.3 Migration M03 | ✅ | `tax_categories` (5) + `tax_rates` (vigencia, evidencia, fuente, redondeo) — **PR6** |
| 0.2.3-T | ✅ | `tests/Feature/Domain/TaxCategoryCatalogueTest.php` — **PR6** |
| 0.2.4 Contrato del actor intermedio | ✅ | `ElectronicInvoiceProvider` + **9** value objects — **PR5** |
| 0.2.4-T | ✅ | `tests/Feature/Domain/ElectronicInvoiceProviderContractTest.php` — **PR5** |
| 0.2.5 Enums genéricos del dominio fiscal | ✅ | `ProviderKind`/`SignerModel`/`EnvironmentRole`/`TaxMethod`/`RoundingRule`; **sustituyen** a las constantes de PR4 — **PR5** |
| 0.2.5-T | ✅ | `tests/Feature/Domain/FiscalDomainEnumsTest.php` — **PR5** |
| 0.2.6 Modelos de la capa (12) | ✅ **cerrada** | los **12** modelos existen: 10 de PR3/PR4 + `TaxCategory` y `TaxRate` (M03) — **PR6** |
| 0.2.6-T | ✅ **definitivo** | `tests/Feature/Domain/ModelCastsTest.php` cubre los **12** modelos — **PR6** |
| 0.2.7 `TaxContext` | ✅ | `app/Domain/Tax/TaxContext.php` + `FiscalProfile::taxContext()` — **PR6** |
| 0.2.7-T | ✅ | `tests/Feature/Domain/TaxContextTest.php` — **PR6** |
| 0.3.1 Migración M21 | ✅ | `fiscal_series` + `fiscal_document_reservations`; **renombrada** (no recrea `fiscal_providers`, que ya crea M02) — **3a-i / PR7** |
| 0.3.1-T | ✅ | `tests/Feature/Fiscal/FiscalSeriesSchemaTest.php` — **3a-i / PR7** |
| 0.3.3 `NumberSeries` | ✅ | `app/Domain/Fiscal/NumberSeries.php`: `UPDATE … RETURNING` + traza, con la **conexión inyectada** — **3a-ii / PR8** |
| 0.3.3-T | ✅ | `tests/Feature/Fiscal/NumberSeriesReservationTest.php` — **3a-ii / PR8** |
| 0.3.10 T1 (secuencia) | ✅ | `tests/Feature/Fiscal/NumberReservationSequenceTest.php` — **3a-ii / PR8** |
| 0.3.10-T | ✅ | 50 correlativos consecutivos, sin huecos ni repeticiones — **3a-ii / PR8** |
| 0.3.11 T2 (bloqueo real) | ✅ | `tests/Feature/Fiscal/NumberReservationLockTest.php` — **3a-ii / PR8** |
| 0.3.11-T | ✅ | SQLSTATE `55P03` real sobre dos sesiones — **3a-ii / PR8** |
| 0.3.12 T3 (rollback) | ✅ | `tests/Feature/Fiscal/NumberReservationRollbackTest.php` — **3a-ii / PR8** |
| 0.3.12-T | ✅ | el número vuelve; se verifica desde `pgsql_b` — **3a-ii / PR8** |
| 0.3.2 Migración M22 | ✅ | `fiscal_documents` + `_taxes` + `_parties` + `_links` + `_events` + `_control_assignments` + `fiscal_periodic_reports` + `fiscal_contingency_forms` — **3b / PR9** |
| 0.3.2-T | ✅ | `tests/Feature/Fiscal/FiscalDocumentEventsTest.php`: la traza es append-only y el bloqueo es del trigger — **3b / PR9** |
| 0.3.4 `FiscalIssuanceService` | ✅ | las TRES llamadas al proveedor fuera de la transaccion; la invariante del control se valida antes de consolidar — **3b / PR9** |
| 0.3.4-T | ✅ | `tests/Feature/Fiscal/FiscalIssuanceServiceTest.php`: tres escenarios de correspondencia — **3b / PR9** |
| 0.3.5 `ControlNumberGenerator` | ✅ | reserva atómica del correlativo de la serie de control + `identificador` y secuencial de ancho fijo; el rango total sale de la serie — **3b-ii / PR10** |
| 0.3.5-T | ✅ | `tests/Feature/Fiscal/ControlNumberGeneratorTest.php`: `00-00000001` y `00-00000002` — **3b-ii / PR10** |
| 0.3.8 Anulación | ✅ | `FiscalIssuanceService::void()`: el documento queda `void`, la reserva consumada y el evento `cancel` auditado; el número **no** vuelve — **3b-ii / PR10** |
| 0.3.8-T | ✅ | `tests/Feature/Fiscal/FiscalDocumentVoidTest.php`: se anula el 42 y la siguiente reserva devuelve el **43** — **3b-ii / PR10** |

**46 de 152 tareas del change marcadas** (14 de Fase 0.1 + 14 de Fase 0.2 + 18 de Fase 0.3). **La Fase 0.2 queda COMPLETA**. En la Fase 0.3 quedan **abiertos** el render del comprobante (0.3.6), los documentos derivados (0.3.7) y la contingencia en papel (0.3.9): el render exige el modelo de plantilla compartido con el ESC/POS (PR14), y los documentos derivados exigen su propia numeración de 14 caracteres (F1 art. 18). La unidad 3b se abre en **tres** slices encadenados.

> **Estado de la cadena tras el 2026-11-02.** El slice **3a-i** está **fusionado** en `main`
> (PR #14, squash `88e912c`, issue #13 cerrado) y el slice **3a-ii** también (PR #17,
> squash `89fa520`, issue #16 cerrado). Ese PR mergeó además un `NumberSeries` propio que
> **queda sustituido** por el de **3a-ii** al fusionar `main` sobre la rama: la conexión se
> inyecta (`ConnectionInterface`) y sólo así T2 y T3 pueden ejecutar la reserva sobre la
> **segunda sesión** (`pgsql_b`). El `NumberSeries` estático del PR #14 no habría
> sostenido T2. El work unit siguiente es **3b** (M22 + motor de emisión), en la rama
> `feat/fase0-09-numeracion-b`.

## TDD Cycle Evidence

| Tarea | RED (test escrito primero) | GREEN (implementación) | REFACTOR |
|---|---|---|---|
| 0.1.1-T | ❌ `Failed asserting that false is true` (BigDecimal y Printer ausentes) | ✅ `composer require brick/math mike42/escpos-php` → 1 passed (3 assertions) | — |
| 0.1.2-T | ❌ `Failed asserting that null is identical to 'pos_moderno_v2_test'` | ✅ `pgsql_b` en `config/database.php` → 1 passed (2 assertions) | — |
| 0.1.3-T | ❌ `BindingResolutionException: Target class [config] does not exist` | ✅ 3 configs + `.env.example` → 1 passed (3 assertions) | el test se movió de `tests/Unit` a `tests/Feature` |
| 0.1.4-T | ❌ `Failed asserting that true is true` (`store_settings` inexistente) | ✅ M04 + M05 → 1 passed (21 assertions) | — |
| 0.1.5-T | ❌ `Failed asserting that false is true` (`user_settings` inexistente) | ✅ M06 + M07 + edición de `users` → 1 passed (16 assertions) | — |
| 0.1.6-T | ❌ `Failed asserting that an array contains 'credential_env_prefix'` | ✅ M25 + M26 → 1 passed (18 assertions) | — |
| 0.1.7-T | ❌ `Class "App\Models\Language" not found` | ✅ 5 modelos de i18n/outbox + `AuditLog` (M25–M26) → 1 passed (66 assertions) | `AuditLog` declara además `action`/`entity_type`/`ip_address` como `string` (los casts de PR1 eran incompletos) |
| 0.2.1-T | ❌ `Failed asserting that false is true` (`number_formats` no existe) | ✅ M01 + `Country`/`Currency`/`NumberFormat` → 1 passed (12 assertions) | triangulación: dos países con formatos distintos conviven a la vez |
| 0.2.2-T | ❌ `Class "App\Models\FiscalProfile" not found` | ✅ M02 + los 7 modelos fiscales → 1 passed (7 assertions) | la aserción de `uuid` se acota a las tablas de negocio: `failed_jobs.uuid` es de la cola |
| 0.2.6-T (PR3/PR4) | ❌ `Class "App\Models\FiscalProfile" not found` | ✅ los 10 modelos de país/perfil → 1 passed (81 assertions) | casts: se declaran los tipos con significado (FK, booleanos, fechas, conjuntos cerrados) |
| Conjuntos cerrados | ❌ `InvalidArgumentException` no se lanzaba | ✅ validación en `saving` de `FiscalProfile`/`FiscalProfileEnvironment`/`FiscalProvider` **contra los enums genéricos** → 1 passed (6 assertions) | — |
| C4 (token de serie) | ❌ `Class "App\Models\FiscalProfileField" not found` | ✅ catálogo `fiscal_profile_fields` con `key`/`value` → 1 passed (5 assertions) | — |
| **0.2.3-T** | ❌ `Class "App\Models\TaxCategory" not found` | ✅ M03 + `TaxCategory`/`TaxRate` → 1 passed (8 assertions) | la aserción del esquema (`tax_categories` sin `percentage`, `tax_rates` con `percentage`) hace verificable la aceptación sin esperar a M08 |
| **0.2.4-T** | ❌ `Class "App\Domain\Fiscal\Contracts\ElectronicInvoiceProvider` not found` | ✅ contrato + 9 value objects → 1 passed (16 assertions) | el test cubre los **tres** pasos en orden y el canal sin control (`null`) con el MISMO proveedor |
| **0.2.5-T** | ❌ `Class "App\Domain\Fiscal\Enums\ProviderKind" not found` | ✅ 5 enums + sustitución de las constantes → 1 passed (12 assertions) | el escáner de literales **no es vacuo**: un fixture con un código de país prueba que DETECTA |
| **0.2.6-T (cierre)** | ❌ `Exception "InvalidArgumentException" not thrown` (regla de redondeo inválida) | ✅ validación en cascada de `TaxRate.rounding_rule` → 1 passed (108 assertions) | `ModelCastsTest` pasa a ser **definitivo** con los 12 modelos |
| **0.2.7-T** | ❌ `BadMethodCallException: Call to undefined method App\Models\FiscalProfile::taxContext()` | ✅ `TaxContext` + `FiscalProfile::taxContext()` → 1 passed (11 assertions) | el test comprueba además que el fichero del dominio **no** contiene el literal del token |
| **0.3.1-T** | ❌ `Failed asserting that an array contains 'series_role'` (la tabla no existía) | ✅ M21 (`fiscal_series` + `fiscal_document_reservations`) → 1 passed (31 assertions) | el conjunto cerrado de rol y autoridad lo hace cumplir el **esquema** (`enum` → `CHECK` de PostgreSQL), no una constante del código |
| **0.3.3-T** | ❌ `Class "App\Domain\Fiscal\NumberSeries" not found` | ✅ `NumberSeries` (`UPDATE … RETURNING`) → 1 passed (+ 1 de triangulación) | la traza se escribe con `INSERT … SELECT`: copia el rol de la fila bloqueada y **no** mete un literal de rol en el dominio |
| **0.3.10-T (T1)** | ❌ `Class "App\Domain\Fiscal\NumberSeries" not found` | ✅ 50 reservas consecutivas → 1 passed | — |
| **0.3.11-T (T2)** | ❌ `Class "App\Domain\Fiscal\NumberSeries" not found` | ✅ dos sesiones + `SET LOCAL lock_timeout` → 1 passed | el mensaje de PostgreSQL nombra la condición en lenguaje natural ("Lock not available"); el test afirma el **SQLSTATE `55P03`**, que es la forma verificable |
| **0.3.12-T (T3)** | ❌ `Class "App\Domain\Fiscal\NumberSeries" not found` | ✅ rollback verificado desde `pgsql_b` → 1 passed | — |

## Work Unit Evidence (PR2-ciimientos-b)

| Evidencia | Valor |
|---|---|
| Test focalizado | `php vendor/bin/pest --filter="credenciales_de_proveedor"` → **1 passed (18 assertions)**; `php vendor/bin/pest --filter="modelos_declaran_sus_casts"` → **1 passed (66 assertions)**; suite completa `./vendor/bin/pest` → **34 passed (193 assertions)** (baseline del PR1: 33 passed / 142 assertions) |
| Harness de runtime | `php artisan migrate:fresh --seed --force` → **9 migraciones en verde** (0001×3 + M04–M07 + M25–M26); `tinker` → outbox `status=pending`/`sent_at=NULL`, traducción sin traducir con `lang_value=NULL`, fila de proveedor con sólo `credential_env_prefix` (sin secreto), `audit_logs.context` con payload JSON |
| Frontera de rollback | `git revert` del commit + `php artisan migrate:fresh`: se retiran M25, M26, los 5 modelos y la extensión del test. No toca M04–M07 (base de la cadena) ni ninguna tabla de PR3–PR16 |
| Puertas de calidad | `vendor/bin/pint --test` → **8 ficheros preexistentes**, idéntico al baseline de `main` (ninguno de esta unidad) · `npm run lint:check` → limpio · `npm run typecheck` → limpio · `public/build/manifest.json` presente |

## Ficheros de esta unidad (PR2-ciimientos-b)

| Fichero | Acción | Qué hace |
|---|---|---|
| `database/migrations/2026_11_01_000025_create_languages_and_messages_table.php` | Creado | M25: i18n (`languages`, `language_translations`) + mensajería (`sms_providers` con `credential_env_prefix`, `message_templates`, `sms_messages` como outbox con `status`/`sent_at`) |
| `database/migrations/2026_11_01_000026_create_audit_logs_table.php` | Creado | M26: auditoría de **negocio** (actor, acción, entidad, payload), distinta de la fiscal append-only `fiscal_document_events` |
| `app/Models/{Language,LanguageTranslation,MessageTemplate,SmsMessage,SmsProvider}.php` | Creado | Modelos con casts exactos y relaciones con FK; `SmsProvider::credential()` resuelve el secreto desde el entorno |
| `app/Models/AuditLog.php` | Modificado | La tabla de M26 ya existe: docblock actualizado y casts `action`/`entity_type`/`ip_address` declarados |
| `tests/Feature/Domain/SmsProviderCredentialsTest.php` | Creado | 0.1.6-T: ninguna credencial en claro; el secreto sale del entorno por prefijo |
| `tests/Feature/Domain/ModelCastsTest.php` | Modificado | 0.1.7-T extendido a los 13 modelos (casts + relaciones con FK) |

## Desviaciones del diseño (PR2-ciimientos-b)

1. **FK `stores.country_id → countries.id` diferida a M27** (PR1). `countries` la crea M01, en el PR3; M04 crea la columna indexada y M27 añade la restricción.
2. **FK `users.group_id → roles.id` añadida en M06** (PR1): la migración base de `users` no puede declarar la FK porque `roles` no existe todavía.
3. **`password_reset_tokens` se crea en M06** (PR1) y se retira de la migración base de `users`, como fija el diseño.
4. **La aserción de relación usa `$model->rel()` y no `$model->rel`** (PR1): en Laravel 12 `getRelationshipFromMethod()` devuelve el resultado de la consulta.
5. **`message_templates` conserva los TAGS del legacy, no el cuerpo del mensaje.** `mail_sms_tag` guardaba `tagname` + `type`; el legacy no guardaba cuerpos, así que la tabla destino es el catálogo de marcadores `{{…}}` (`tag_name` + `type`).
6. **La resolución del secreto vive en el modelo, no en un servicio.** `SmsProvider::credential($variable)` lee `PREFIX_VARIABLE` del entorno (`Illuminate\Support\Env`): es el mínimo que hace verificable la regla de 0.1.6-T sin adelantar el job de envío de Fase 2.
7. **`language_translations` no conserva `key_type`** (`specific`/`default` del legacy). El contrato que fija la tarea es `lang_key`/`lang_value`/`lang_id`, y ninguna regla del change usa `key_type`.
8. **`timestamptz` en el outbox y en la auditoría.** `sms_messages.sent_at`/`scheduled_at` y `audit_logs.created_at`/`updated_at` son `timestamptz` (design §A.2: "timestamptz para auditoría"); el resto de M25 usa `timestamp`, como las tablas de M04–M07.

## Work Unit Evidence (PR3-pais-fiscal-a)

| Evidencia | Valor |
|---|---|
| Test focalizado | `php vendor/bin/pest --filter="formato_del_correlativo"` → **1 passed (12 assertions)** · `--filter="referencia_de_verificacion"` → **1 passed (7)** · `--filter="conjuntos_cerrados"` → **1 passed (4)** · `--filter="prefijo_de_serie"` → **1 passed (5)** · `--filter="capa_de_pais_y_fiscal"` → **1 passed (81)**; suite completa `./vendor/bin/pest` → **39 passed (301 assertions)** (baseline del PR2: 34 passed / 193 assertions) |
| Harness de runtime | `php artisan migrate:fresh --seed --force` → **11 migraciones en verde** (base×3 + M01–M02 + M04–M07 + M25–M26) · `tinker` → 8 tablas pobladas y relaciones resueltas (`correlativo=000-00000000`, `environment_provider=Imprenta de prueba`, `field=serie`, `vocab=issued`), `hash_algorithm=NULL`, `signature_scheme=NULL`, y un `signer_model` fuera del conjunto cerrado **rechazado** por el dominio |
| Frontera de rollback | `git revert` del commit + `php artisan migrate:fresh`: se retiran M01, M02, los 10 modelos y los 3 ficheros de test. No toca M04–M07 ni M25–M26 (base de la cadena) ni ninguna tabla de PR4–PR16 |
| Puertas de calidad | `vendor/bin/pint --test` → **8 ficheros preexistentes**, idéntico al baseline de `main` (ninguno de esta unidad) · `npm run lint:check` → limpio · `npm run typecheck` → limpio · `public/build/manifest.json` presente |

## Decisiones de esta unidad (PR3-pais-fiscal-a)

1. **`fiscal_providers` se crea en M02.** El plan no asignaba ninguna migración a esa tabla y `fiscal_profile_environments.provider_id` la referencia. Es una tabla de la capa fiscal (el actor intermedio) y M02 es su migración natural: se crea **antes** que `fiscal_profile_environments` y con FK real a `fiscal_profiles`. El modelo `FiscalProvider` entra en 0.2.6.
2. **`signer_model` y `role` NO son enums todavía.** Son columnas string con **validación en el dominio**: `FiscalProfile::SIGNER_MODELS`, `FiscalProfileEnvironment::ROLES` y `FiscalProvider::KINDS` son conjuntos cerrados comprobados en el evento `saving` (`InvalidArgumentException`). Los enums genéricos (`SignerModel`, `EnvironmentRole`, `ProviderKind`) son de 0.2.5 (PR5): sustituirlos es cambiar la fuente de la constante, sin migración ni ruptura.
3. **La referencia de verificación se guarda como valor + esquema.** `fiscal_profiles.authority_reference_scheme` guarda el esquema (dato del país) y el valor viaja con el documento en `fiscal_documents.authority_reference` (M22, PR8). **No** hay columna `uuid`: el test barre el esquema y falla si aparece una en una tabla de negocio.
4. **M01 aterriza antes que M04.** Por timestamp (`2026_11_01_000001` < `2026_11_01_000004`), la FK `stores.country_id → countries.id` podría declararse ya en M04; se mantiene **diferida a M27** (decisión de PR1) para no ensuciar el diff de este PR.

## Ficheros de esta unidad (PR3-pais-fiscal-a)

| Fichero | Acción | Qué hace |
|---|---|---|
| `database/migrations/2026_11_01_000001_create_countries_currencies_number_formats_table.php` | Creado | M01: `countries`/`currencies` (decimales + separadores)/`number_formats` (número, fecha y **formato del correlativo**) |
| `database/migrations/2026_11_01_000002_create_fiscal_profiles_table.php` | Creado | M02: `fiscal_profiles` + `fiscal_providers` + 5 satélites (`document_types`, `environments`, `fields`, `tax_schemes`, `status_vocabularies`) |
| `app/Models/{Country,Currency,NumberFormat}.php` | Creado | Capa de país: catálogo, moneda y formato como datos |
| `app/Models/{FiscalProfile,FiscalProfileDocumentType,FiscalProfileEnvironment,FiscalProfileField,FiscalTaxScheme,FiscalStatusVocabulary,FiscalProvider}.php` | Creado | Capa fiscal: casts, relaciones FK y validación de los conjuntos cerrados |
| `tests/Feature/Domain/NumberFormatAsDataTest.php` | Creado | 0.2.1-T: el formato del correlativo se cambia insertando una fila |
| `tests/Feature/Domain/FiscalProfileLayerTest.php` | Creado | 0.2.2-T: referencia valor + esquema (sin `uuid`), conjuntos cerrados y token de serie como dato |
| `tests/Feature/Domain/ModelCastsTest.php` | Modificado | 0.2.6-T (parte): casts y relaciones de los 10 modelos de esta unidad |

## Desviaciones y FKs diferidas (PR3-pais-fiscal-a)

1. **`fiscal_profiles.authority_reference_scheme` no figuraba en el diseño** (decisión 3): sin una columna que guarde el esquema, la mitad "valor + esquema" de 0.2.2-T no era verificable hasta M22.
2. **Los booleanos de la capa fiscal llevan valor por defecto `false`** salvo `holes_allowed` (`true`, como fija la investigación) e `is_active` (`true`); `is_testing`/`is_production` son nullable (un ambiente puede no ser ni de prueba ni de producción). La investigación no fijó la nulabilidad: `false` = "no afirmado".
3. **Los casts de sólo presentación no se declaran** (`name`, `label`, `base_url`, separadores): un `varchar` ya vuelve como string y el patrón dominante del proyecto (`Store`, `StoreSetting`) no los declara. Se castean FK, booleanos, fechas y los campos de conjunto cerrado.
4. **`fiscal_profiles.status_vocabulary_id` no se crea.** La investigación lo listaba, pero el perfil y el vocabulario se referenciaban mutuamente (FK circular, resoluble sólo con un parche `Schema::table`). El puntero es redundante: el vocabulario de un perfil se obtiene por `fiscal_status_vocabularies.fiscal_profile_id` y el estado genérico se busca por `native_code`. Así se evita la FK circular y el vocabulario admite más de un juego nativo por perfil.
5. **FKs diferidas por no existir todavía**: `stores.country_id → countries.id` → **M27** (decisión de PR1) · `fiscal_documents.authority_reference` (el valor de la referencia) → **M22** (PR8) · `products.tax_category_id → tax_categories.id` → **M03** (PR5) · `fiscal_series.fiscal_profile_id` / `fiscal_providers` → **M21** (PR6). **Ninguna** FK a una tabla de M03/M21/M22 se declara en esta unidad.

## Work Unit Evidence (PR4-pais-fiscal-b) — *registro añadido en PR5*

> PR4 (`ba28322`, fusionado) **no dejó su propia sección** en este artefacto: el
> fichero iba una unidad por detrás (su commit registró la evidencia de PR3).
> Se completa aquí para que el artefacto cubra **todas** las unidades aplicadas.

| Evidencia | Valor |
|---|---|
| Work unit | M02 + `fiscal_providers` + los **7** modelos de perfil fiscal (parte de 0.2.6) |
| Tamaño | **767 líneas** (761 adiciones + 6 borrados) — dentro del techo de 800 |
| Test focalizado | `--filter="referencia_de_verificacion"` → 1 passed (7 assertions) · `--filter="conjuntos_cerrados"` → 1 passed (4) · `--filter="prefijo_de_serie"` → 1 passed (5) · suite completa → **39 passed (301 assertions)** |
| Harness de runtime | `php artisan migrate:fresh --seed --force` → **11 migraciones en verde** (base×3 + M01–M02 + M04–M07 + M25–M26) |
| Frontera de rollback | `git revert` del commit + `php artisan migrate:fresh`: se retiran M02, los 7 modelos y el test de la capa fiscal. No toca M01 (base de la cadena) ni M04–M07, M25–M26 |
| Puertas de calidad | `vendor/bin/pint --test` → **8 ficheros preexistentes** (ninguno de la unidad) · `npm run lint:check` → limpio · `npm run typecheck` → limpio |

**Decisiones de PR4 que esta unidad sustituye.** `signer_model`, `role` y `kind` se dejaron como **cadenas validadas en el dominio** (`FiscalProfile::SIGNER_MODELS`, `FiscalProfileEnvironment::ROLES`, `FiscalProvider::KINDS`) a propósito, porque los enums genéricos son de 0.2.5. **PR5 los sustituye** por `SignerModel`/`EnvironmentRole`/`ProviderKind` sin cambiar el esquema ni los valores aceptados.

## Work Unit Evidence (PR5-pais-fiscal-c)

> Work unit **2c-a**: el **contrato del actor intermedio** (0.2.4) y el **vocabulario genérico** del dominio fiscal (0.2.5). La work unit original "pais/fiscal c" medía **1.052 líneas** de código y tests (**1.203** con los artefactos SDD) y **no** cabe en el techo de 800: **no** se concede `size:exception` y se **parte** en dos (esta unidad y `PR6-pais-fiscal-d`, §Desviaciones, punto 1).

| Evidencia | Valor |
|---|---|
| Test focalizado | `php vendor/bin/pest --filter="contrato_del_proveedor"` → **1 passed (16 assertions)** · `--filter="enums_del_dominio_fiscal"` → **1 passed (12)** · `--filter="conjuntos_cerrados"` → **1 passed (6)**; suite completa `./vendor/bin/pest` → **41 passed (331 assertions)** (baseline del PR4: 39 passed / 301 assertions) |
| Harness de runtime | `php artisan migrate:fresh --seed --force` → **11 migraciones en verde** (base×3 + M01–M02 + M04–M07 + M25–M26) · `tinker` → un `signer_model`, un `role` y un `kind` fuera del conjunto cerrado **rechazados** por el dominio, y las filas ya sembradas siguen siendo válidas (la sustitución es sólo código: no hay migración) |
| Frontera de rollback | `git revert` del commit + `php artisan migrate:fresh`: se retiran el contrato, los 9 value objects, los 5 enums y los 2 ficheros de test nuevos. **No toca** M01/M02 (base de la cadena) ni M04–M07, M25–M26, y **no toca ninguna tabla**: la unidad no lleva migración |
| Puertas de calidad | `vendor/bin/pint --test` → **8 ficheros preexistentes**, idéntico al baseline de `main` (ninguno de esta unidad) · `npm run lint:check` → limpio · `npm run typecheck` → limpio · `public/build/manifest.json` presente |
| Tamaño | **773 líneas** (686 adiciones + 87 borrados): **597** de código y tests + **176** de artefactos SDD (`tasks.md` + `apply-progress.md`) — **dentro** del techo de 800 |

## Ficheros de esta unidad (PR5-pais-fiscal-c)

| Fichero | Acción | Qué hace |
|---|---|---|
| `app/Domain/Fiscal/Contracts/ElectronicInvoiceProvider.php` | Creado | Contrato del actor intermedio: `submit()` · `assignControl()` · `issue()` · `cancel()` · `queryStatus()` · `deliver()` |
| `app/Domain/Fiscal/ValueObjects/*.php` | Creado | 9 value objects: `FiscalDocumentDraft`, `SubmissionReceipt`, `ControlAssignment`, `FiscalDocumentData`, `CancellationReason`, `CancellationReceipt`, `ProviderStatus`, `DeliveryRecipient`, `DeliveryReceipt` |
| `app/Domain/Fiscal/Enums/*.php` | Creado | 5 enums genéricos: `ProviderKind` (3), `SignerModel` (4), `EnvironmentRole` (2), `TaxMethod`, `RoundingRule` |
| `app/Models/FiscalProfile.php` · `FiscalProfileEnvironment.php` · `FiscalProvider.php` | Modificado | Las constantes de conjuntos cerrados se **sustituyen** por los enums, sin cambio de esquema |
| `tests/Feature/Domain/ElectronicInvoiceProviderContractTest.php` | Creado | 0.2.4-T: el emisor no emite solo; el actor separa ENVIAR, ASIGNAR CONTROL y CONSOLIDAR |
| `tests/Feature/Domain/FiscalDomainEnumsTest.php` | Creado | 0.2.5-T: ningún literal de país en `app/Domain/` + el escáner **no es vacuo** |
| `tests/Fixtures/CountryLiteralFixture.php` | Creado | Fixture que prueba que el escáner de literales de país **detecta** (evita un verde vacío) |
| `tests/Feature/Domain/FiscalProfileLayerTest.php` | Modificado | El test de conjuntos cerrados cubre ahora `kind` contra `ProviderKind` |

## Decisiones de esta unidad (PR5-pais-fiscal-c)

1. **Las constantes se sustituyen, no se duplican.** `FiscalProfile::SIGNER_MODELS`, `FiscalProfileEnvironment::ROLES` y `FiscalProvider::KINDS` **desaparecen**: la validación pasa a usar `SignerModel::tryFrom()`, `EnvironmentRole::tryFrom()` y `ProviderKind::tryFrom()`. Los enums aceptan **exactamente** los mismos valores (`authority`/`psp`/`printer`/`legal_signature`, `issuer`/`printer`, `printer`/`pac`/`portal`), de modo que **las filas ya sembradas siguen siendo válidas sin tocar el esquema**. El mensaje de error conserva el formato ("must be one of: …").
2. **`CancellationReceipt` se añade como noveno value object.** El plan enumeraba ocho; el diseño §C.1 firma `cancel(): CancellationReceipt`, y un contrato sin tipo de retorno no es un contrato. El enum `ProviderStatus` se reserva para el estado genérico que devuelve el actor.
3. **El contrato no depende de los enums, pero los enums sí se apoyan en el plan de 0.2.4.** `ElectronicInvoiceProvider` y sus 9 value objects no referencian ningún enum: son datos puros (`string`, `int`, `DateTimeImmutable`). Por eso esta unidad es la **primera** del corte: 0.2.5 declara `Dep: 0.2.4` en el plan y el enums `RoundingRule` lo usa ya `TaxRate` en el PR6.

## Desviaciones del diseño y FKs diferidas (PR5-pais-fiscal-c)

1. **1.052 líneas (1.203 con los artefactos SDD): la work unit se parte en dos PRs, sin `size:exception`.** El presupuesto por PR es de 800 y la work unit lo excede en 252 (código y tests) o 403 (con `tasks.md` y `apply-progress.md`). **No se ha recortado código para encajar**: el contenido es el mínimo que exige el alcance más lo que el forecast no contabilizó (la sustitución en cascada de las constantes de PR4, la extensión del test de conjuntos cerrados, el escáner de literales con su fixture y los docblocks del dominio). El corte es por **dependencias reales**, no por presupuesto: **PR5 = 0.2.4 + 0.2.5** (contrato + value objects + enums, sin tabla ni modelo nuevo) y **PR6 = 0.2.3 + 0.2.6 + 0.2.7** (M03 + los dos modelos que faltan + `TaxContext`), que es donde vive `TaxRate`, que ya usa `RoundingRule`.
2. **Riesgo para PR17 (`NoCountryLiteralsTest`)**: el escáner de este PR **extrae literales de cadena** y descarta comentarios antes de comparar. Un escáner que haga `str_contains($código, 'serie')` produciría un **falso positivo** con `series_prefix_required_token` (clave de `fiscal_profile_fields` y, en el PR6, propiedad de `TaxContext`). El escáner de PR17 debe comparar **literales**, no subcadenas, y necesita un **fixture con un literal prohibido** que demuestre que **detecta** (aquí: `tests/Fixtures/CountryLiteralFixture.php`).

## Fuera de esta unidad (no implementado) — PR5-pais-fiscal-c

- El **catálogo fiscal** (M03: `tax_categories` + `tax_rates`) y los dos modelos que faltan: 0.2.3 y el cierre de 0.2.6, en el **PR6**.
- El **contexto fiscal** (`TaxContext` + `FiscalProfile::taxContext()`): 0.2.7, en el **PR6**.
- El **motor de impuestos** (`TaxCalculator`, `TaxLineInput`, `TaxDocumentInput`, `TaxDocumentResult`): 0.6.1 (PR12).
- El **motor de emisión** (`FiscalIssuanceService`, que orquesta `submit()` → `assignControl()` → `issue()`): 0.3.4 (PR8). Aquí sólo existe el **contrato**.
- El **adaptador real** de un canal: bloqueado por el Manual Técnico (research O1/O4/O6).
- El **seed** del perfil y del catálogo de impuestos (5 categorías + tasas con `evidence_status`): PR16 (`FiscalProfileSeeder`).

## Siguiente unidad tras PR5-pais-fiscal-c

**PR6-pais-fiscal-d** (`feat/fase0-06-pais-fiscal-d`): M03 (`tax_categories` + `tax_rates`) + `TaxCategory`/`TaxRate` + `TaxContext` + `FiscalProfile::taxContext()`/`categories()`, con el cierre de 0.2.6 y 0.2.7. Predecesor: PR5-pais-fiscal-c.

## Work Unit Evidence (PR6-pais-fiscal-d)

> Work unit **2c-b**: el **catálogo fiscal** (0.2.3 + el cierre de 0.2.6) y el **contexto fiscal** (0.2.7). Segunda mitad del corte de "pais/fiscal c"; la primera es `PR5-pais-fiscal-c` (0.2.4 + 0.2.5).

| Evidencia | Valor |
|---|---|
| Test focalizado | `php vendor/bin/pest --filter="catalogo_de_categorias"` → **1 passed (8 assertions)** · `--filter="conjuntos_cerrados"` → **1 passed (8)** · `--filter="modelos_de_la_capa"` → **1 passed (108)** · `--filter="prefijo_de_serie"` → **2 passed (16)**; suite completa `./vendor/bin/pest` → **43 passed (380 assertions)** (baseline del PR5: 41 passed / 331 assertions) |
| Harness de runtime | `php artisan migrate:fresh --seed --force` → **12 migraciones en verde** (base×3 + M01–M07 + M25–M26) · `tinker` → 5 categorías con `iva_retenido` como única de retención, 1 tasa `pending_confirmation` leída como `16.000000`, token leído `serie` con `requiresSeriesPrefix('serie-001')=true` y `('001')=false`, método `Exclusive` y redondeo `Line` resueltos desde las filas, y una `rounding_rule` inválida **rechazada** por el dominio |
| Frontera de rollback | `git revert` del commit + `php artisan migrate:fresh`: se retiran M03, `TaxContext`, los 2 modelos y los 2 ficheros de test nuevos. **No toca** M01/M02 (base de la cadena) ni M04–M07, M25–M26, y **no toca** el contrato ni los enums del PR5 |
| Puertas de calidad | `vendor/bin/pint --test` → **8 ficheros preexistentes**, idéntico al baseline de `main` (ninguno de esta unidad) · `npm run lint:check` → limpio · `npm run typecheck` → limpio · `public/build/manifest.json` presente |
| Tamaño | **559 líneas** (533 adiciones + 26 borrados): **461** de código y tests + **98** de artefactos SDD (`tasks.md` + `apply-progress.md`) — **dentro** del techo de 800 |

## Ficheros de esta unidad (PR6-pais-fiscal-d)

| Fichero | Acción | Qué hace |
|---|---|---|
| `database/migrations/2026_11_01_000003_create_tax_categories_and_rates_table.php` | Creado | M03: `tax_categories` (5 categorías con `is_withholding`) + `tax_rates` (vigencia, `evidence_status`, `source_ref`, `rounding_rule`) |
| `app/Domain/Tax/TaxContext.php` | Creado | Contenedor de datos resueltos antes de la llamada + `taxMethod()` derivado y `requiresSeriesPrefix()` (C4) |
| `app/Models/TaxCategory.php` · `app/Models/TaxRate.php` | Creado | Los 2 modelos que faltaban; `TaxRate` expone su `evidence_status` y valida su `rounding_rule` contra `RoundingRule` |
| `app/Models/FiscalProfile.php` | Modificado | Gana `categories()` y `taxContext()`: el modelo lee el catálogo de claves y construye el contexto |
| `tests/Feature/Domain/TaxCategoryCatalogueTest.php` | Creado | 0.2.3-T: el producto apunta a una categoría fiscal, no a un porcentaje |
| `tests/Feature/Domain/TaxContextTest.php` | Creado | 0.2.7-T: el token normativo obligatorio es un dato, no un literal del dominio |
| `tests/Feature/Domain/ModelCastsTest.php` | Modificado | 0.2.6-T pasa a ser **definitivo**: los 12 modelos de la capa |
| `tests/Feature/Domain/FiscalProfileLayerTest.php` | Modificado | El test de conjuntos cerrados cubre ahora `rounding_rule` contra `RoundingRule` |

## Decisiones de esta unidad (PR6-pais-fiscal-d)

1. **`tax_categories` es un catálogo POR PERFIL** (`fiscal_profile_id`), como en exploration §4.2 y como pide la spec («el perfil venezolano MUST sembrarse con sus tipos de documento, **categorías de IVA** y vocabulario»). Las 5 categorías son por tanto `gravable`, `exento`, `no_gravado`, `exonerado` e `iva_retenido` —**sólo** `iva_retenido` lleva `is_withholding = true`.
2. **`tax_rates` NO tiene columna `method`.** El método del impuesto lo decide `fiscal_profiles.tax_inclusive_default` (design §C.2, aceptación de 0.4.5): dos fuentes de verdad violarían el requisito «una sola fuente de verdad por dato». El enum `TaxMethod` vive en el dominio y `TaxContext::taxMethod()` lo deriva del booleano del perfil.
3. **`TaxContext` no depende de ningún modelo.** Es un contenedor puro de 6 datos; la lectura de las filas vive en `FiscalProfile::taxContext()` (el modelo lee `fiscal_profile_fields` por clave). Así el motor de impuestos (0.6.1) sigue siendo puro (D9) y el dominio no conoce ni el esquema ni las claves del catálogo.
4. **`requiresSeriesPrefix()` compara contra el valor leído** (C4): `str_contains($prefix, $this->seriesPrefixRequiredToken)`. El test comprueba además que `app/Domain/Tax/TaxContext.php` **no contiene** el literal del token.
5. **La regla de redondeo por defecto es `line`** cuando el perfil no la declara. Es una **decisión de producto** (P4: la providencia no menciona el redondeo), no un requisito normativo, y es revisable por fila.
6. **`TaxRate` valida su `rounding_rule` contra `RoundingRule`** (enum del PR5): el valor nulo significa "hereda la regla del perfil fiscal" y cualquier otro valor se rechaza.

## Desviaciones del diseño y FKs diferidas (PR6-pais-fiscal-d)

1. **La work unit "pais/fiscal c" se parte en dos PRs, sin `size:exception`** (ver §Desviaciones de PR5, punto 1). El corte lo dictan las **dependencias reales**: `TaxRate` usa el enum `RoundingRule` (PR5) y sus propias tablas (M03, aquí), y `FiscalProfile::taxContext()` usa `TaxContext` (aquí) — de ahí que el contrato + enums sean la primera mitad y el catálogo + contexto la segunda. Ninguna tabla ni clase queda pendiente en ninguna de las dos mitades.
2. **Códigos de las categorías**: `tasks.md` fija `gravable`/`exento`/`no_gravado`/`exonerado`/`iva_retenido`; exploration §4.2 usaba el prefijo `iva_` (`iva_gravable`…). Se sigue el plan (es el artefacto que fija la tarea); **el seeder de PR16 debe sembrar estos mismos códigos**.
3. **La clave del catálogo para la frase del contribuyente formal** es `formal_contributor_phrase` (en `fiscal_profile_fields`). El diseño la situaba en una columna de `fiscal_profiles` que M02 no creó; al no haber migración disponible, vive en el catálogo de claves. El seeder de PR16 debe sembrar esa clave.
4. **El modo de redondeo (`half-up`) no tiene columna.** `RoundingRule` cubre el ALCANCE (`line`/`total`); el modo ("half-up" por defecto) no tiene sede en M02/M03 y lo necesita 0.6.2. Queda como fila de `fiscal_profile_fields` (o columna nueva) — decisión de la unidad de motor de impuestos.
5. **FKs diferidas por no existir todavía**: `products.tax_category_id → tax_categories.id` → **M08** (work unit 4a, PR9: `products` no existe todavía) · `stores.country_id → countries.id` → **M27** (decisión de PR1) · `fiscal_documents.authority_reference` (el valor de la referencia) → **M22** (PR8) · `fiscal_series.fiscal_profile_id` / `fiscal_providers` → **M21** (PR7). **Ninguna** FK a una tabla de M08/M21/M22 se declara en esta unidad.
6. **`applies_to` no es un conjunto cerrado validado**: `'sale'|'purchase'|'both'` queda como dato libre de la fila; no hay enum para él en el alcance de 0.2.5 y `direction` ya cubre el eje compra/venta en `fiscal_profile_document_types`.

## Fuera de esta unidad (no implementado) — PR6-pais-fiscal-d

- El **documento propio de retención** (numeración `AAAAMMSSSSSSSS`, período de imposición, referencia al original): la **categoría** `iva_retenido` existe; el documento llega con M21/M22 (PR7–PR8).
- El **motor de impuestos** (`TaxCalculator`, `TaxLineInput`, `TaxDocumentInput`, `TaxDocumentResult`): 0.6.1 (PR12).
- El **motor de emisión** (`FiscalIssuanceService`, que orquesta `submit()` → `assignControl()` → `issue()`): 0.3.4 (PR8). El contrato ya existe desde el PR5.
- El **adaptador real** de un canal: bloqueado por el Manual Técnico (research O1/O4/O6).
- El **seed** del perfil y del catálogo de impuestos (5 categorías + tasas con `evidence_status`): PR16 (`FiscalProfileSeeder`).

## Work Unit Evidence (PR7-numeracion-a)

> Work unit **3a**: las DOS series fiscales (la del documento y el Número de
> Control), la traza de reservas y la **reserva atómica** `UPDATE … RETURNING`.
> **Se parte en dos slices encadenados** (PR7 · 3a-i y PR8 · 3a-ii): medidos
> **874 líneas**, 74 por encima del techo de 800 ⇒ **no** se concede
> `size:exception`; el corte es por **dependencia real** (el esquema antes que
> la reserva que lo usa).

| Evidencia | Valor |
|---|---|
| Test focalizado | `php vendor/bin/pest tests/Feature/Fiscal` → **6 passed (71 assertions)** · `--filter="serie_se_distingue"` → 1 passed (31) · `--filter="55p03"` → 1 passed · `--filter="rollback_de_la_reserva"` → 1 passed · suite completa `./vendor/bin/pest` → **49 passed (451 assertions)** (baseline del PR6: 43 passed / 380 assertions) |
| Harness de runtime | script de integración sobre `pos_moderno_v2_test` con las dos sesiones (`pgsql` + `pgsql_b`): `[T1] primer=100 ultimo=149 consecutivos=1 next_number=150 reservas=50` · `[T2] sqlstate=55P03 elapsed_ms=337 next_number=100` — `SQLSTATE[55P03]: Lock not available: 7 ERROR: canceling statement due to lock timeout` · `[T3] reservado_en_la_transaccion=100 next_number_desde_B=100 reservas_visibles_desde_B=0 siguiente_reserva=100` |
| Mutación verificada | La mutación que reintroduce la lectura previa (`select "next_number" from "fiscal_series"`) **hace fallar** el test de 0.3.3-T en su assert de cero `SELECT`: el test **fija** la regla, no sólo la acompaña |
| Frontera de rollback | `git revert` del commit + `php artisan migrate:fresh`: se retiran M21, `NumberSeries` y los 5 ficheros de test. **NUNCA** borrar `fiscal_document_reservations`: el rollback de la emisión es **apagar** (`fiscal.emission_enabled = false`), nunca renumerar |
| Puertas de calidad | `vendor/bin/pint --test` → **8 ficheros preexistentes**, idéntico al baseline de `main` (ninguno de esta unidad) · `npm run lint:check` → limpio · `npm run typecheck` → limpio · `php artisan migrate:fresh --seed --force` → **13 migraciones en verde** · `public/build/manifest.json` presente |
| Tamaño | **874 líneas** (835 adiciones + 39 borrados): **725** de código y tests + **149** de artefactos SDD — **74 por encima** del techo de 800 ⇒ la work unit se **parte en dos slices encadenados**: **PR7 (3a-i: M21 + test de esquema + arnés, 362 líneas)** y **PR8 (3a-ii: `NumberSeries` + T1–T3 + artefactos SDD, 512 líneas)**. Sin `size:exception` |

## Ficheros de esta unidad (PR7-numeracion-a)

| Fichero | Acción | Qué hace |
|---|---|---|
| `database/migrations/2026_11_01_000021_create_fiscal_series_table.php` | Creado | M21: `fiscal_series` (rol canónico + autoridad + rango + credencial de la imprenta) + `fiscal_document_reservations` (traza, con `UNIQUE (series_id, number)`) |
| `app/Domain/Fiscal/NumberSeries.php` | Creado | Reserva atómica: `UPDATE … RETURNING next_number - 1` + traza; sin `rowCount()` ni lectura del último registro; sin `SKIP LOCKED` |
| `tests/Concerns/WithoutWrappingTransaction.php` | Creado | Trait de test: vacía la lista de conexiones que `RefreshDatabase` transacciona, para que `pgsql_b` vea las filas commiteadas |
| `tests/Fixtures/FiscalSeriesFixture.php` | Creado | Contexto fiscal de prueba (moneda, país, perfil, tienda, imprenta), creación de series y `TRUNCATE … RESTART IDENTITY CASCADE` |
| `tests/Feature/Fiscal/FiscalSeriesSchemaTest.php` | Creado | 0.3.1-T: el rol y la autoridad distinguen la serie; `series_kind` no existe; el rango de la imprenta vive en la serie de control |
| `tests/Feature/Fiscal/NumberSeriesReservationTest.php` | Creado | 0.3.3-T: el número sale de la misma sentencia que toma el bloqueo; la traza; el rango agotado falla |
| `tests/Feature/Fiscal/NumberReservationSequenceTest.php` | Creado | 0.3.10-T (T1): 50 reservas consecutivas sin huecos ni repeticiones |
| `tests/Feature/Fiscal/NumberReservationLockTest.php` | Creado | 0.3.11-T (T2): SQLSTATE `55P03` real, `next_number` no avanza, espera acotada |
| `tests/Feature/Fiscal/NumberReservationRollbackTest.php` | Creado | 0.3.12-T (T3): el rollback devuelve el número; se verifica desde `pgsql_b` |

## Decisiones de esta unidad (PR7-numeracion-a)

1. **M21 NO recrea `fiscal_providers`.** La tabla ya existe (la crea M02, PR4, fusionado en `main`): recrearla sería un error de migración. M21 se **renombra** a `2026_11_01_000021_create_fiscal_series_table.php` y sólo la **referencia** (`provider_id` → `fiscal_providers.id`). El test 0.3.1-T lo verifica: sólo M02 crea esa tabla.
2. **El conjunto cerrado de rol y autoridad vive en el ESQUEMA** (`enum` → `varchar CHECK (…)` de PostgreSQL), no en una constante de PHP: una tabla nueva no necesita un modelo para que su dominio no se pueda violar por SQL directo. `fiscal_providers.kind` y `fiscal_profiles.signer_model` siguen con validación en el dominio (PR5), porque sus tablas ya existían.
3. **El rol de la reserva se copia de la fila bloqueada, no de un literal.** La traza se escribe con `INSERT … SELECT`: `series_role` sale de `fiscal_series`, así que `app/Domain/` no contiene ningún literal de rol ni de país.
4. **La conexión se inyecta en `NumberSeries`.** Es lo que permite a T2 y T3 usar la segunda sesión (`pgsql_b`) con `SET LOCAL lock_timeout` DENTRO de su transacción; la reserva no abre transacción propia (la del llamante).
5. **`UNIQUE (series_id, number)`** en la traza: última línea de defensa contra la colisión del legacy. Una anulación deja la fila con `voided_at` ⇒ el número queda consumido y no se puede volver a repartir.
6. **El arnés de T1–T3 no usa `DatabaseMigrations`**: usa el trait `WithoutWrappingTransaction`, que vacía la lista de conexiones que `RefreshDatabase` transacciona. El efecto buscado por el diseño es el mismo (filas commiteadas, visibles para `pgsql_b`) y se evita un `migrate:fresh` por test. El aislamiento lo da el `TRUNCATE … RESTART IDENTITY CASCADE` del `afterEach`.
7. **`fiscal_series` referencia `stores` y `fiscal_profiles`** (FK reales): el correlativo es por tienda (P7) y la serie pertenece a un perfil fiscal. Cierra las dos FKs que PR3 y PR6 habían diferido a M21.

## Desviaciones del diseño y FKs diferidas (PR7-numeracion-a)

1. **Nombre de la migración**: el plan (`tasks.md` 0.3.1) pedía `2026_11_01_000021_create_fiscal_providers_and_series_table.php`. Se renombra porque `fiscal_providers` ya existe (M02). El contenido previsto (`fiscal_series` + la traza) se entrega íntegro.
2. **Sin modelos Eloquent** (`FiscalSeries`, `FiscalDocumentReservation`): ninguna tarea asignada los exige y la unidad debe caber en el techo de 800. La capa de modelos de la numeración llega con PR8, donde el servicio de emisión los consume; `NumberSeries` habla con las tablas por el query builder.
3. **Mensaje del bloqueo**: el diseño §E.1 pide que el mensaje contenga `lock_not_available`; PostgreSQL nombra la condición "Lock not available" (el identificador de la condición ES el SQLSTATE `55P03`, que el test sí afirma). La verificación es por SQLSTATE.
4. **FKs diferidas**: `fiscal_documents.authority_reference` → **M22** (PR8) · `products.tax_category_id` → **M08** (PR9) · `stores.country_id → countries.id` → **M27** (PR16). Esta unidad **no** declara ninguna FK a tablas que no existen todavía.
5. **La work unit "numeracion a" se parte en dos PRs** (874 líneas, 74 por encima del techo; sin `size:exception`): **PR7 (3a-i)** = M21 + `fiscal_series`/`fiscal_document_reservations` + el test de esquema + el arnés de concurrencia; **PR8 (3a-ii)** = `NumberSeries` + la reserva atómica + T1–T3 + los artefactos SDD. El corte es por dependencia real: **el esquema antes que la reserva que lo usa**, y cada slice deja la suite en verde. La cadena pasa de 18 a **19** PRs y **quedan 11** (PR9–PR19).

## Fuera de esta unidad (no implementado) — PR7-numeracion-a

- **M22** (`fiscal_documents` + `_events` + `_control_assignments` + `fiscal_periodic_reports` + `fiscal_contingency_forms`): 0.3.2, en el **PR8**.
- El **servicio de emisión** (`FiscalIssuanceService`: `submit()` → `assignControl()` → `issue()`), el **generador del Nº de Control** (`00` + `1`), el **render del comprobante** y las **notas de crédito/débito**: 0.3.4–0.3.9, en el **PR8**.
- La **anulación** que marca `voided_at` sin devolver el número (0.3.8): llega con el servicio de emisión; el esquema y el índice único ya lo soportan.

## Siguiente unidad

**PR9-numeracion-b** (`feat/fase0-09-numeracion-b`): M22 + `FiscalIssuanceService` + generador del control + render + notas derivadas (0.3.2 y 0.3.4–0.3.9). Predecesor: PR8 (3a-ii, esta rama).

---

## PR48-impuestos - 6-i: el motor de impuestos puro (2026-11-03)

> Este archivo estaba congelado en el PR9. A partir de aqui se registra
> el avance real de cada unidad de trabajo.

- **Estado**: entregado en el PR #49 (rama `feat/fase0-18-impuestos`).
- **Tareas cerradas**: 0.6.1, 0.6.2 y 0.6.3.
- **Ficheros**: `app/Domain/Tax/TaxCalculator.php`, `TaxLineInput.php`, `TaxDocumentInput.php`, `TaxDocumentResult.php` y `tests/Unit/Tax/TaxCalculatorTest.php`.
- **Evidencia**: `pest` 68 passed (930 assertions), con `main` en 67 passed (914 assertions); `pint` limpio; 324 lineas en 6 ficheros.

### Las tres decisiones que definen el motor

1. **El motor es PURO**: sin base de datos, sin red, sin locale y sin reloj. El perfil, las categorias y las tasas se resuelven ANTES y entran como datos, por `TaxContext` y `TaxLineInput`. La misma entrada da siempre el mismo resultado.
2. **La base es el precio COBRADO** (`net = unitPrice x quantity - lineDiscount`), no el de catalogo: el legacy multiplicaba el impuesto por el precio de catalogo, de modo que cuando el POS cobraba otro precio el impuesto era incorrecto (defecto P0 #13).
3. **El ajuste de redondeo es VISIBLE y EXACTO**: la suma de las lineas mas el ajuste da el total redondeado, hasta el ultimo decimal. El redondeo es un dato (`line` o `total`), half-up por defecto.

Los snapshots viajan congelados: el documento persiste la tasa con la que se emitio, su categoria, su tasa y el estado de su evidencia, de modo que un cambio posterior de la tasa en vigor no altera un documento ya emitido.

### La aritmetica

`BigDecimal` de brick/math: escala 6 en el calculo y escala 4 en la persistencia, que es la de las columnas `numeric(25,4)`. Un `float` no es dinero.

### Dos correcciones durante el trabajo

- `BigDecimal::roundToScale()` no existe en brick/math 0.14: el metodo es `toScale($escala, $modo)`.
- `TaxMethod` solo tiene `Inclusive` y `Exclusive`: el IVA retenido NO es un metodo de linea, sino un **documento fiscal PROPIO** con su numeracion y su serie (0.6.4).

### Siguiente unidad

**6-ii** - el `CheckoutService` (0.6.5): el checkout de dos transacciones, con la reserva del numero de documento y del numero de control, el consumo FIFO, los asientos contables y el pago. Si la segunda reserva falla, el numero de documento tambien vuelve.

---

## PR50-contabilidad-i - 7-i: el libro contable y el LedgerWriter (2026-11-04)

- **Estado**: entregado en el PR #51 (rama `feat/fase0-24-contabilidad-i`).
- **Tareas cerradas**: 0.7.1 y 0.7.4, con sus gemelas de test.
- **0.7.2 NO se cierra**: M19 trae 2 de sus 5 tablas (`expense_categories` y `expenses`). `cash_registers`, `income_sources` y el resto van en 7-ii. `opening_balances` ya existia desde M27.
- **Ficheros**: `app/Domain/Accounting/LedgerWriter.php`, `app/Models/{LedgerEntryType,LedgerEntry,LedgerLine}.php`, `database/migrations/2026_11_01_000018_create_ledger_tables.php`, `database/migrations/2026_11_01_000019_create_expense_tables.php`, `tests/Feature/Accounting/LedgerWriterTest.php`.
- **Evidencia**: `pest` 71 passed (979 assertions), con `main` en 68 passed (930 assertions); `pint` limpio.

### Por que esta unidad va ANTES que 6-ii

La tarea 0.6.5 (el `CheckoutService`) declara `Dep: ... 0.7.4`, y el propio grafo del plan lo dice en la linea 463: `0.7 -> 0.6 | LedgerWriter | el checkout escribe asientos dentro de T1`. La tabla de work units tenia 0.7 despues de 0.6, lo que contradecia su propio grafo. Con el checkout antes, la venta se habria escrito sin su asiento contable: un agujero silencioso.

### Lo que fija el LedgerWriter

1. El tipo del asiento se TOMA DEL CATALOGO `ledger_entry_types`, y solo si esta activo. El codigo nunca se escribe como literal en la cabecera.
2. Una linea es de UNA cuenta: no puede ser debito y credito a la vez, ni los dos a cero, ni negativa. El esquema lo garantiza con tres CHECK, no la confianza en el codigo.
3. El asiento CUADRA: la suma de debitos es igual a la suma de creditos, sin tolerancia.
4. Cabecera y lineas van en UNA transaccion. Si el llamante ya esta dentro (el checkout lo estara), Laravel anida con SAVEPOINT y el rollback del llamante se lleva el asiento entero.

### Dos decisiones del orquestador, sobre el trabajo del subagente

- **La cabecera guarda su descripcion**: la firma inicial no la admitia y la escribia siempre en `null`. El checkout necesita describir el asiento ("Venta #123"), asi que `write()` ahora acepta `?string $description`.
- **El importe se rechaza si es float y se redondea HALF-UP**: `bcadd` TRUNCA, y truncar `10.00505` deja medio centimo menos de lo que se cobro. Ahora el importe se normaliza con `BigDecimal::toScale(4, HALF_UP)`, igual que el motor de impuestos, y un `float` se RECHAZA con un `RuntimeException` explicito.

### Tres descubrimientos sobre el repositorio

- `Schema::getColumnType($tabla, $columna)` con dos argumentos devuelve el `typname` interno de PostgreSQL (`bool`), NO `boolean`. Un test de esquema que compare solo contra `boolean` pasa EN VERDE sobre una tabla llena de banderas. Con el tercer argumento `true` devuelve la definicion completa (`boolean`).
- `foreignId` es `bigint` en PostgreSQL, no `integer`.
- Laravel anida `transaction()` con SAVEPOINT, no con rollback total: un fallo del writer deja VIVA la transaccion del llamante con sus demas escrituras. Es justo lo que necesita el checkout, y lo garantiza el framework.

### Siguiente unidad

**6-ii** - el `CheckoutService` (0.6.5): el checkout de dos transacciones, con la reserva del numero de documento y del numero de control, el consumo FIFO, el asiento contable y el pago. Si la segunda reserva falla, el numero de documento tambien vuelve.

---

## PR51-impuestos-b - 6-ii: el CheckoutService (2026-11-04)

- **Estado**: entregado en el PR #52 (rama `feat/fase0-25-impuestos-b`).
- **Tareas cerradas**: 0.6.5 y 0.6.5-T.
- **Ficheros**: `app/Domain/Checkout/{CheckoutService,CheckoutInput,CheckoutLineInput,CheckoutPaymentInput,CheckoutResult}.php`, `app/Domain/Tax/TaxRateResolver.php`, `database/migrations/2026_11_01_000030_add_amounts_and_evidence_to_sales.php`, `tests/Feature/Checkout/CheckoutServiceTest.php`, `tests/Feature/Tax/TaxRateResolverTest.php`, y `app/Models/{SaleItem,SaleTotal}.php`.
- **Evidencia**: `pest` 76 passed (1081 assertions), con `main` en 71 passed (979 assertions); `pint` limpio; `php -l` sin errores en los 13 ficheros.

### La venta es UNA unidad atomica

TODO el cuerpo del `checkout()` vive dentro de UNA transaccion: la reserva del numero de documento, la del numero de control, el consumo FIFO, la cabecera, las lineas, los totales, el asiento contable y los pagos. Si algo falla a mitad, no queda nada escrito y **ningun numero se quema**.

La reserva del numero de CONTROL va dentro de la MISMA transaccion que la del documento. Si el rango de control esta agotado, la excepcion revierte T1 entera y **el numero del documento tambien vuelve**: el documento y su control son un solo hecho, no dos.

### Las tres decisiones que el subagenteCerillo

1. **La evidencia de la cabecera**: si todas las lineas comparten una evidencia, esa; si discrepan, `null`. La cabecera no afirma una evidencia que el documento no tiene.
2. **Las lineas del asiento a cero se omiten**: el libro no admite una linea a cero en los dos sentidos, y una venta con tasa 0 % (categoria exenta) es un caso normal, no un error.
3. **La cuarta linea del asiento puede ser un DEBITO**: si `grand_total - sub_total - tax_total` es negativa, la diferencia va como debito de `revenue`. Asi el asiento CUADRA en los dos signos.

### La invariante real del documento (correccion importante)

La relacion que se cumple NO es `grand_total = sub_total - discount + tax_total + rounding_adjustment`. El motor acumula `subtotal` como la suma de las bases YA NETAS del descuento de documento prorrateado, y `rounding_adjustment` es `grand_total - suma de los line_total`.

La invariante que SI se cumple, y que es la que hay que auditar, es:

```
suma de los line_total de los items + rounding_adjustment = grand_total
```

`sub_total` y `tax_total` son las sumas SIN redondear, y `sale_totals.discount` es INFORMATIVO: el descuento ya esta restado del `sub_total`. Quien lea esa tabla sin saberlo no la va a cuadrar, y por eso la invariante se audita sobre los items.

### Lo que se cerro por el camino

- **M30**: `sale_items` gana `base_amount`, `line_total` y `evidence_status`; `sale_totals` gana `evidence_status`. Sin el `line_total` redondeado, ni el total ni el ajuste son reconstruibles y el documento dependeria del perfil vigente. Y `design.md:315` exigia congelar la evidencia por linea y por cabecera: solo existia en `fiscal_document_taxes`.
- **El resolutor de tasa vigente** (`TaxRateResolver`): no existia. Ahora la tasa se CONSULTA (vigencia, `priority`, `valid_from`, `id`) y se congela en el documento.
- **Los modelos `SaleItem` y `SaleTotal`** se han puesto al dia con el esquema.

### El test canonico no detectaba una mutacion

`test_un_fallo_intermedio_no_deja_cabecera_ni_cambio_de_stock_persistidos` (0.6.5-T) prueba que **ningun numero se quema**, pero no detectaba que la reserva del control estuviera FUERA de T1: con la serie agotada la excepcion salta antes de abrir la transaccion, no se escribe nada y no se quema numero, y todas sus aserciones siguen cumpliendose.

Se ha añadido `test_sin_stock_suficiente_la_venta_falla_y_tambien_vuelve_el_numero_de_control`, que si la detecta. Las dos filas de la tabla de fallos de `design.md` §B.1 quedan cubiertas.

El test canonico verifica desde la **segunda sesion** (`pgsql_b`): es la unica forma de probar que el numero volvió de verdad y no solo en la vista de quien reservo.

### Siguiente unidad

**0.6.6** - T2 fiscal y el reintento: la llamada HTTP al proveedor ocurre FUERA de la transaccion; si falla, la venta queda `sales.status='fiscal_failed'` y el reintento **reutiliza la misma reserva**, sin quemar numeros nuevos.

> **Aviso para 0.6.6**: `fiscal_document_reservations` no tiene ninguna columna que apunte a la venta, asi que el T2 no puede encontrar la reserva de una venta por la venta. Habra que anadir un enlace (o resolverlo por la traza de `sales.fiscal_document_id`).

---

## PR52-t2-fiscal - 6-iii: el T2 fiscal y su reintento (2026-11-04)

- **Estado**: entregado en el PR #54 (rama `feat/fase0-26-t2-fiscal`).
- **Tareas cerradas**: 0.6.6 y 0.6.6-T.
- **Ficheros**: `app/Domain/Fiscal/FiscalIssuanceCoordinator.php`, `app/Domain/Sales/SalePaymentStatus.php`, `database/migrations/2026_11_01_000031_link_fiscal_documents_and_sales.php`, `tests/Fixtures/FakeInvoiceProvider.php`, `tests/Feature/Fiscal/{FiscalIssuanceCoordinatorTest,FiscalIssuanceControlAssignmentTest,FiscalDocumentLinkSchemaTest}.php`, y los cambios en `app/Domain/{Checkout/CheckoutService,Fiscal/FiscalIssuanceService,Fiscal/NumberSeries}.php`.
- **Evidencia**: `pest` 88 passed (1177 assertions), con `main` en 76 passed (1081 assertions); `pint` limpio; `php -l` limpio. Mutation testing en los tres caminos.

### El T2 y el reintento son el MISMO metodo

`FiscalIssuanceCoordinator::issue()` es a la vez la emision y el reintento: lo unico que cambia es si la venta ya tiene un `fiscal_documents` en `draft` de un intento anterior. No hay dos caminos, y por eso no pueden divergir.

El reintento **reutiliza la reserva**: se busca por el ENLACE (`reference_type='sale'` + `reference_id`), no por la serie, porque el reintento tiene que encontrar la reserva que YA tiene y no la ultima de la serie. Una venta sin reserva no se puede emitir, y **jamas** se reserva un numero nuevo para suplirla: el numero puede haberse publicado en la autoridad, y devolverlo entregaria DOS veces el mismo numero.

### Los tres huecos que M31 cierra

1. **La FK `sales.fiscal_document_id` -> `fiscal_documents.id` NO existia.** M11 la declaro sin `->constrained()` y su comentario decia que la cerraba M27, pero M27 resulto ser la de `opening_balances`. **Nunca se cerro**, y la spec de `esquema-dominio` exige que toda relacion tenga FK real.
2. **La FK `fiscal_documents.customer_id` -> `customers.id`**, por el mismo motivo.
3. **El enlace venta -> reserva**: `fiscal_document_reservations` gana `reference_type` y `reference_id` (el mismo patron que ya usa `ledger_entries`). Sin el, el T2 no puede encontrar la reserva de una venta por la venta: era el aviso que dejo la unidad 6-ii.

Y una **decision de NO hacer**: `fiscal_document_taxes.line_id` **no** lleva FK, porque es **polimorfico** (apunta a `sale_items` en una venta o a `purchase_items` en una compra, segun el `document_type`). Una FK ahi habria sido incorrecta para la mitad de los documentos. El porque queda como `COMMENT ON COLUMN` en PostgreSQL, que es donde se lee de verdad.

### La guarda que evita la doble emision

Si un intento anterior dejo el documento ya en `status='issued'` (porque el proveedor emitio y lo que fallo fue una escritura posterior), el reintento **NO vuelve a llamar al proveedor**: solo reconcilia el estado de la venta. Una doble emision ante la autoridad **no se puede deshacer**: devolver el numero no deshace un comprobante ya publicado.

Esa guarda la anadio el orquestador, y el subagente detecto su efecto colateral: dejaba **sin test** el fix del `FiscalIssuanceService` (leer la asignacion de control antes de insertar). Se cerro con un test que llama al servicio DOS VECES sobre el mismo documento y comprueba que sobrevive, que queda **UNA** asignacion, que el control publicado **no se reasigna** y que la diferencia queda auditada como `control_distinto_al_publicado`.

### `fiscal_failed` pisa el estado de pago

`sales.status` es un unico enum (draft|confirmed|paid|cancelled|fiscal_failed), asi que `fiscal_failed` **machaca** el estado de pago. Al reintentar con exito hay que **recalcular** el estado desde `sale_payments`, no restaurarlo: el estado anterior ya no existe. Para que T1 y T2 no diverjan, la regla vive ahora en un sitio compartido, `SalePaymentStatus`, y el `CheckoutService` la usa tambien.

### El secuencing que respeta el diseno

- La LECTURA y la PREPARACION del documento, fuera de toda transaccion: son lecturas y no deben abrir un bloqueo de fila.
- La llamada al proveedor, **fuera** de la transaccion: es I/O externo, y mantener un bloqueo de fila durante un HTTP puede agotar el `lock_timeout` de la caja.
- La escritura, en unidades atomicas por fase: el borrador y su enlace con la venta van juntos; el documento, el evento y la asignacion de control van juntos.

### Lo que el plan NO decia y esta unidad decidio

- **Que estado lleva la venta tras una emision exitosa**: el plan solo dice que el fallo deja `fiscal_failed`. Decision: vuelve al estado que le corresponde por su pago (`paid` o `confirmed`), recalculado.
- **Que pasa si el documento ya esta emitido**: decision del orquestador, la guarda de arriba.

### Riesgo residual, NO resuelto aqui

El reintento vuelve a llamar a `submit()` del proveedor. Si el proveedor publico el comprobante y la respuesta se perdio, la reemision puede **publicar dos veces** ante la autoridad. La idempotencia ante el proveedor real depende del **Manual Tecnico del art. 41** (bloqueado) y de la clave de idempotencia que definira el adaptador real: hoy no hay adaptador HTTP (`ElectronicInvoiceProvider` solo tiene la interfaz y los fakes). Queda anotado, no resuelto.

### Siguiente unidad

**7-ii** - M20 (`bank_accounts`), `cash_registers`, `income_sources`, el `CashRegisterService` (caja por fecha de negocio), el comando `ops:check-opening-balances` y los modelos contables que faltan. Y **0.6.4**: el IVA retenido como documento PROPIO.

---

## PR53-caja - 7-ii-a: el esquema contable que faltaba y sus modelos (2026-11-04)

- **Estado**: entregado en el PR #56 (rama `feat/fase0-27-caja`).
- **Tareas cerradas**: 0.7.2, 0.7.3, 0.7.3-T y 0.7.7.
- **Ficheros**: `database/migrations/2026_11_01_000020_add_opening_balance_to_bank_accounts_table.php`, `2026_11_01_000028_add_store_country_fk_and_opening_balance_constraints.php`, `2026_11_01_000032_create_cash_registers_and_income_sources_tables.php`, `app/Models/{BankAccount,BankAccountStore,CashRegister,Expense,ExpenseCategory,IncomeSource,OpeningBalance}.php`, `tests/Feature/Domain/{AccountingSchemaTest,AccountingModelCastsTest}.php`.
- **Evidencia**: `pest` 98 passed (1358 assertions), con `main` en 88 passed (1177 assertions); `pint` limpio; `php -l` limpio en los 12 ficheros. Las tres migraciones aplican, revierten y vuelven a aplicar.

### Tres migraciones, y por que no son las que decia el plan

1. **M20 es un ALTER, no un CREATE**: `bank_accounts` **ya existia** desde M10. Y `bank_account_stores` **no tenia** `deposit` ni `withdraw`: el propio M09 lo decia ("los contadores globales por cuenta duplicaban el saldo real"), asi que la prohibicion de la spec ya se cumplia. M20 solo anade `opening_balance`.
2. **M28** cierra la FK `stores.country_id` -> `countries.id` (M04 la promised para M27, y M27 resulto ser la de `opening_balances`: nunca se cerro) y anade los **cuatro CHECK de coherencia** de `opening_balances` (el `kind` exige SU entidad y prohibe las otras tres) y los **cuatro indices unicos parciales** por tipo.
3. **M32** crea `cash_registers` y `income_sources`.

### Se elimina `bank_accounts.account_type_id`

Era una FK a una tabla `account_types` que **no existe en el repo**: una relacion rota. La spec `esquema-dominio` exige que toda relacion tenga FK real, asi que la columna desaparece en vez de quedar colgando. No la sustituye nada: el tipo de cuenta no lo necesita el modelo actual.

### Los saldos: congelados al principio, DERIVADOS despues

- `bank_accounts.opening_balance` y `bank_account_stores.opening_balance`: el saldo de PARTIDA, congelado. La granularidad real es por cuenta **y** tienda.
- `cash_registers.opening_balance`: el saldo de partida de la caja de esa fecha de negocio. El saldo **en curso** se deriva de los asientos (`ledger_entries` con ese `business_date`), nunca de un contador. `closing_balance` es lo que se observo al cerrar.
- `business_date` es un **DATO del llamante**, nunca un `DAY()/MONTH()/YEAR()` calculado: es la trampa 62 del legacy.

### `income_sources` es un CATALOGO, y las once banderas desaparecen

El legacy tenia nueve booleanos (`for_sell`, `for_purchase_return`, `for_due_collection`, `for_loan`, `for_giftcard_sell`, `for_topup`, `for_stock_transfer`, `for_purchase_delete`, `for_expense_delete`) mas dos enums `yes`/`no` (`profitable`, `show_in_income`): **once banderas**. Una bandera no se puede consultar, y dos banderas activas a la vez no significan nada.

El `type` (`credit`/`debit`) **tambien** desaparece del catalogo: el tipo de movimiento se consulta en `ledger_entry_types`, que es el unico sitio donde se clasifica un movimiento. El ingreso se enlaza a su asiento por `ledger_entries.reference_type`/`reference_id`.

### Un nombre canonico que no existia

El nombre canonico de **0.7.3-T** (`test_el_saldo_de_cuenta_se_deriva_de_los_asientos_y_no_de_un_contador_almacenado`) **no estaba implementado en ningun test del repo** (71 tests, ninguno con ese nombre). Ahora si, y por eso 0.7.3-T queda cerrada.

Siguen **ABIERTAS** y anotadas en `tasks.md`, porque sus nombres canonicos no estan implementados: **0.7.2-T** (`test_el_gasto_nace_en_expenses_y_el_movimiento_bancario_no_lo_inventa`; la regla la cubre el test de 7-i, pero con el nombre de 0.7.4-T) y **0.7.7-T** (`test_el_tipo_de_asiento_se_toma_del_catalogo_y_no_de_un_literal`).

### SEIS relaciones rotas, no una

El test `test_ningun_modelo_declara_una_relacion_a_una_clase_que_no_existe` barre `app/Models/` y encontro **seis** relaciones que apuntan a clases inexistentes: `Sale::fiscalDocument()`, `Brand::stores()`, `Box::stores()`, `Unit::stores()`, `PaymentMethod::stores()` y `PosTemplate::stores()`. Los bridges existen como **tablas** (M09) pero no como **modelos**: `ProductStore`, `CustomerStore` y `SupplierStore` si existen, los otros seis no.

Cada una revienta con `Error: Class "..." not found` la primera vez que alguien **usa** la relacion, no al declararla. El test los lleva en una lista explicita de conocidos (un trinquete: si se arregla uno, hay que quitarlo de la lista). Quedan para **7-iii**.

### Un error mio corregido

Encarge los tests en ingles y el subagente los escribio en ingles: **mi peticion estaba mal**. Toda la suite del repo nombra los tests en espanol, y los nombres canonicos del plan estan en espanol. Se renombraron.

### Un hallazgo sobre el rollback

`migrate:rollback --step=3` **no** revierte las tres ultimas migraciones: Laravel revierte las tres del **ultimo lote**, y todas estan en el lote 1, asi que revirtio M32, M31 y M30. Para verificar exactamente las tres de esta unidad hay que usar `migrate:rollback --batch=1 --path=...`.

### Siguiente unidad

**7-ii-b** - el `CashRegisterService` (abre y cierra caja por tienda con `business_date`, y asocia cada movimiento al registro de caja de **su** fecha de negocio) y el comando `ops:check-opening-balances`, que **bloquea el arranque operativo** con codigo de salida distinto de cero mientras falte la certificacion de los saldos de apertura.

---

## PR54-caja-servicio - 7-ii-b: la caja por fecha de negocio y el arranque bloqueado (2026-11-04)

- **Estado**: entregado en el PR #58 (rama `feat/fase0-27-caja-b`).
- **Tareas cerradas**: 0.7.5, 0.7.5-T, 0.7.6 y 0.7.6-T.
- **Ficheros**: `app/Domain/Accounting/CashRegisterService.php`, `app/Console/Commands/CheckOpeningBalancesCommand.php`, `database/migrations/2026_11_01_000033_add_opened_by_to_cash_registers_table.php`, `tests/Feature/Accounting/{CashRegisterServiceTest,CheckOpeningBalancesCommandTest}.php`, y `app/Models/CashRegister.php`.
- **Evidencia**: `pest` 105 passed (1402 assertions), con `main` en 98 passed (1358 assertions); `pint` limpio; `php -l` limpio; la migracion aplica, revierte y vuelve a aplicar.

### La caja se resuelve por la FECHA DE NEGOCIO, no por la de hoy

`CashRegisterService::registerFor($storeId, $businessDate)` devuelve el registro de ESA fecha de negocio. Un movimiento cae en el registro de **su** fecha, no en el de "hoy": el legacy filtraba por `DAY()/MONTH()/YEAR()` calculados (la trampa 62), que parten el dia a la medianoche del servidor y no del negocio.

**La asociacion del movimiento con la caja es por la CLAVE NATURAL** (`store_id`, `business_date`): `ledger_entries` ya tiene las dos columnas y `cash_registers` tiene UNIQUE sobre ellas. **No se anadio `cash_register_id`**: seria una columna redundante que puede desincronizarse de la clave natural.

Los saldos: `opening_balance` es el saldo de partida que **se cuenta a mano** (un dato), `closing_balance` el saldo **observado** al cerrar (el conteo fisico es un hecho, no una cuenta que se derivar), y el saldo **en curso** se deriva de los asientos.

### El arranque operativo queda bloqueado

`php artisan ops:check-opening-balances` es de **solo lectura** y no certifica nada: la certificacion es un **acto humano** (fecha y responsable nominal, `certified_at` + `certified_by`). Comprueba los cuatro tipos de saldo del plan (stock por tienda y producto; saldo y deuda por cliente y proveedor; saldo de caja por cuenta y tienda) y sale con codigo **distinto de cero** mientras falte alguna certificacion, nombrando que falta.

Este es el mecanismo que hace operativa la dependencia **B1**: el codigo puede **frenar** una decision humana, no sustituirla. Y el `opening_balance` de una cuenta se exige por **FILA** de `bank_account_stores`, aunque la cuenta valga cero: una cuenta bancaria nueva en una tienda exige su saldo certificado antes de poder arrancar.

### El hueco que cerro el subagente: `opened_by`

`cash_registers` tenia `closed_by` pero **no** `opened_by`, asi que el responsable de la apertura no se podia registrar en ninguna parte: `closed_by` sin `opened_by` es media confianza. **M33** anade `opened_by` (FK real a `users`, nullable, `nullOnDelete`) y `open()` lo persiste. Los dos pueden faltar, y cuando faltan **el hueco se ve**, porque no se inventa un valor.

### Mutacion testing en los dos caminos

- El comando devolviendo `SUCCESS` siempre: **falla** el test canonico y el del codigo de error.
- `registerFor()` devolviendo el registro mas reciente en vez del de SU fecha: **falla** el test canonico (`2026-11-04` frente a `2026-11-05`).

### Lo que esta unidad NO toca (deuda anotada)

- **El checkout todavia no exige la caja abierta**: el `CashRegisterService` existe y esta verificado, pero el `CheckoutService` no lo consulta todavia. Es el siguiente enganche.
- Los seis bridges que faltan como modelo (`BrandStore`, `BoxStore`, `UnitStore`, `PaymentMethodStore`, `PosTemplateStore`, `FiscalDocument`): **7-iii**.
- El typo preexistente del modelo `CashRegister` ("saldo EN CURNO" por "EN CURSO"): revertido a proposito para que el diff del modelo sea estrictamente el de `opened_by`.

### Siguiente unidad

**7-iii** - los bridges que faltan como modelo y el enganche del checkout con la caja. Y **0.6.4**: el IVA retenido como documento PROPIO.

---

## PR55-bridges - 7-iii: los bridges como modelo y los nombres canonicos (2026-11-04)

- **Estado**: entregado en el PR #60 (rama `feat/fase0-28-bridges`).
- **Tareas cerradas**: 0.4.4-T, 0.4.5-T, 0.5.1-T, 0.5.3-T, 0.5.4-T, 0.5.5-T, 0.5.6, 0.5.6-T, 0.5.8-T, 0.6.1-T, 0.6.2-T, 0.6.3-T, 0.7.2-T y 0.7.7-T. Catorce, de un golpe.
- **Ficheros**: `app/Models/{BrandStore,BoxStore,UnitStore,PaymentMethodStore,PosTemplateStore,FiscalDocument}.php`, `app/Domain/Fiscal/TaxRateResolver.php` (movido), `tests/Feature/Domain/QuotationOrderSchemaTest.php`, y los tests renombrados o ampliados.
- **Evidencia**: `pest` 112 passed (1617 assertions), con `main` en 105 passed (1402 assertions); `pint` limpio; `php -l` limpio. Los trece nombres canonicos aparecen **exactamente una vez** cada uno.

### Las seis relaciones rotas: cerradas

`Sale::fiscalDocument()`, `Brand::stores()`, `Box::stores()`, `Unit::stores()`, `PaymentMethod::stores()` y `PosTemplate::stores()` apuntaban a clases que **no existian**: los bridges estaban como tablas (M09) pero no como modelos. Cada una reventaba con `Error: Class not found` la primera vez que alguien **usaba** la relacion. Los seis modelos existen ahora, y el test `test_ningun_modelo_declara_una_relacion_a_una_clase_que_no_existe` **ya no lista ninguna**: no queda ninguna relacion rota en `app/Models/`.

Los modelos que **siguen sin existir** (y por eso esas relaciones NO se declaran): `FiscalSeries`, `FiscalDocumentControlAssignment` y los de `fiscal_document_taxes`/`fiscal_document_events`. Declarar una relacion hacia una clase inexistente es el defecto que estamos corrigiendo: no se repite.

### El motor de impuestos es PURO DE ESTRUCTURA

El test canonico de 0.6.1-T ya no se conforma con el determinismo: **escanea la carpeta `app/Domain/Tax/`** y falla si algun fichero referencia `DB::`, `Http::`, `file_get_contents`, `curl_`, `now()` o `date(`. Y exige ademas que **ningun** fichero de la carpeta inyecte una `Connection`: sin conexion no hay consulta que hacer.

Para que eso sea verdad hubo que **mover el `TaxRateResolver` a `app/Domain/Fiscal/`**: resolvia la tasa vigente (LEE la base de datos) y convivia en la carpeta del motor. La carpeta `app/Domain/Tax/` es ahora el motor y **solo** el motor.

### Los nombres canonicos: cinco renombrados, ocho escritos

Cinco tests cubrian la regla pero con **otro** nombre, asi que la tarea quedaba abierta: 0.4.4-T, 0.5.1-T, 0.5.4-T, 0.5.6-T y 0.6.1-T se renombraron al canonico exacto. Los otros ocho se escribieron nuevos, entre ellos:

- **0.6.3-T**: tras la venta se cambia la tasa vigente (16 % -> 20 %) y la evidencia de la categoria; el documento emitido **no se mueve**.
- **0.6.2-T**: dos lineas de 10.005 suman 23.2200 y el total redondeado es 23.2100: la diferencia es el **ajuste visible** persistido, y `lineas + ajuste = total` exacto.
- **0.7.7-T**: un tipo de asiento **nuevo** en el catalogo es un asiento valido **sin tocar codigo**: la clasificacion se consulta, no se desparrama.

### Dos decisiones que el subagente dejo a mi criterio

1. **0.5.6-T prometia mas de lo que probaba**: su nombre dice "y no se sobrevende bajo concurrencia", y su cuerpo solo comprobaba la primera mitad (cache = suma de lotes). Se **amplio** con la mitad que faltaba (dos sesiones, `SKIP LOCKED`, sin sobreventa y la invariante cumpliendose) y el nombre ahora es verdad.
2. **0.5.8-T seguia divergente**: `test_dos_ventas_concurrentes_no_sobrevenden_el_stock` paso a llamarse `test_dos_ventas_concurrentes_sobre_stock_limitado_no_se_sobrevenden`, su canonico exacto.

### Siguiente unidad

**Fase 0.8** - impresion LAN (M23, el `EscposRenderer`, los cinco endpoints del agente, la maquina de estados de `print_jobs`) y el adaptador del sync legacy (M24, el verificador v2, el traductor y el aplicador de lotes). Y **0.6.4**: el IVA retenido como documento PROPIO.

---

## PR56-impresion - 8-i: el esquema de impresion y los bytes ESC/POS (2026-11-05)

- **Estado**: entregado en el PR #62 (rama `feat/fase0-29-impresion`).
- **Tareas cerradas**: 0.8.1, 0.8.1-T, 0.8.3 y 0.8.3-T.
- **Ficheros**: `database/migrations/2026_11_01_000023_create_print_tables.php`, `app/Models/{Printer,PrintTarget,PrintAgent,PrintJob}.php`, `app/Print/{PrintPayload,RenderedPayload,BufferPrintConnector,EscposRenderer,PrintJobDispatcher}.php`, `app/Casts/Bytea.php`, `config/print.php`, `tests/Feature/Print/{PrintTargetSchemaTest,EscposRendererTest}.php`.
- **Evidencia**: `pest` 114 passed (1644 assertions), con `main` en 112 passed (1617 assertions); `pint` limpio en los paths tocados; `php -l` limpio; la migracion aplica, revierte y vuelve a aplicar.

### La premisa del diseno venia de la v3 de la libreria

El diseno decia "`mike42/escpos-php`" y anadia "CP850 por defecto, CP858 no codificable". En la **v5** (la instalada) **no existen** las clases `EscposText` ni `EscposQRCode` (eran v3), **ni** las constantes `CHARSET_*` de `Printer`: la API esta en `Printer` (`text()`, `qrCode()`, `selectCharacterTable()`) y las codepaginas son los **66 ids de codificacion** del JSON de capacidades del perfil.

El diseno de fondo se confirma con evidencia de la v5: `CP850` es codificable (`isEncodable() === true`) y **`CP858` NO lo es** (no tiene `iconv` ni `data`). Como el perfil `default` declara `CP858` sin lanzar excepcion, **la guarda la pone el SERVIDOR**, no la libreria: es el servidor quien rechaza un ticket no representable antes de enviarlo.

Y el **numero de tabla de la codepagina es DATO del perfil**, no una constante del codigo: una tabla fija en el codigo seria un fork por modelo de impresora.

### El "perfil de impresora" del legacy NO EXISTIA

El legacy `_inc/print.php` imprimia por USB o por navegador, y su endpoint esta **roto**: un `dd($data)` corta la ejecucion antes de generar ESC/POS. No habia perfiles de impresora modelados.

Resolucion: `print_targets.printer_profile` es el **id de perfil de `mike42/escpos-php`** (`default`, `simple`, `TM-T88II`, `TM-P80`, ...). Es dato, no codigo: el destino lo declara y el servidor consulta el perfil. Un perfil inexistente falla con un error explicito.

Lo que si tiene el legacy es `store_settings.char_per_line` (42 por defecto): **no se ha migrado** a `print_targets.char_per_line`, porque el mapeo del dato de tienda es de otra unidad. `char_per_line` nace con 32.

### Tres trampas de PostgreSQL que corrompen en silencio

1. **PDO devuelve `bytea` como RECURSO**: un cast `'string'` de Eloquent daria `"Resource id #525"`, y los bytes del ticket se vuelven texto basura. De ahi `app/Casts/Bytea.php`.
2. **El constructor de consultas trunca los bytes en el NUL**: `1b401b42` se guardaba como `1b401b42`. Se escribe con `decode(?, 'hex')`.
3. **El flujo hay que rebobinarlo**: la segunda lectura del atributo salia vacia. Fijado con una asercion en el test canonico.

### El USB directo se rechaza por partida doble

`transport` es un enum de Laravel, asi que en PostgreSQL es `varchar(255) check (col in (...))` y **`usb` no esta**: la primera barrera. Y un `server_socket` o un `lan_agent` con un endpoint que no sea `tcp://host:9100` ni una impresora compartida de Windows lo rechaza el **CHECK**: la segunda. Y el `browser` exige `endpoint IS NULL`, porque renderiza HTML/PDF desde el mismo modelo de plantilla.

El recurso UNC se detecta con `chr(92)`, no con barras invertidas literales: `\\` en SQL tiene tres niveles de escape (PHP -> SQL -> ERE) y el CHECK no puede romperse por como PostgreSQL interprete la cadena.

### La firma de impresion, congelada

`payload` (jsonb) es el **modelo** del ticket; `payload_bytes` (bytea) son los **bytes ya generados** y `payload_sha256` su hash. El agente no interpreta el ticket: lo recibe hecho (design D11). Y el dispatcher **genera los bytes antes de escribir el trabajo**: si la generacion falla, no queda ningun `print_jobs` a medias.

### Lo que queda para otras unidades

- Los **cinco endpoints** del agente LAN (0.8.4) y la **maquina de estados** de `print_jobs` con la reimpresion (0.8.5): `reason` y `reprint_of_job_id` quedan siempre a null desde este dispatcher, porque la firma `dispatch()` no los admite.
- El `EscposRenderer` **no corta el papel**: el corte no estaba en el encargo y es un byte que el agente escribiria en la impresora equivocada si el destino no soporta corte parcial.
- `print_agents` no tiene `instance_id`, que el research menciona para detectar un segundo agente con el mismo token.

### Siguiente unidad

**8-ii** - los cinco endpoints del `PrintAgentController` (auth por token + `X-Agent-Id`, la tienda se resuelve desde el `agent_id`, la respuesta a un `result` repetido es idempotente) y la maquina de estados de `print_jobs` (`queued` -> `claimed` -> `printing` -> `printed`; `failed` reintentable; `cancelled` terminal; `lease_expires_at` devuelve a `queued` con `attempts++`) con la reimpresion (0 reservas nuevas, 0 cambios en `fiscal_documents`).

---

## PR57-impresion-endpoints - 8-ii: el agente LAN y la maquina de estados (2026-11-05)

- **Estado**: entregado en el PR #64 (rama `feat/fase0-30-impresion-endpoints`).
- **Tareas cerradas**: 0.8.4, 0.8.4-T, 0.8.5 y 0.8.5-T. Ademas, el corte de papel del `EscposRenderer`.
- **Ficheros**: `app/Http/Controllers/PrintAgentController.php`, `app/Http/Middleware/PrintAgentAuthenticate.php`, `app/Jobs/DispatchPrintJob.php`, `app/Print/{PrintJobStateMachine,PrintJobReprinter}.php`, `routes/api.php`, `tests/Fixtures/PrintFixture.php`, `tests/Feature/Print/{PrintAgentControllerTest,PrintJobReprintTest,PrintJobStateMachineTest}.php`, y `bootstrap/app.php`.
- **Evidencia**: `pest` 129 passed (1727 assertions), con `main` en 114 passed (1644 assertions); `pint` limpio en los ficheros de la unidad; `php -l` limpio en los 13; las cinco rutas listadas por `route:list --path=api`.

### La tienda se resuelve desde el `agent_id`, NUNCA desde el cuerpo

El middleware `PrintAgentAuthenticate` hace tres cosas, en este orden: busca el agente cuyo `token_hash` **coincida** con el hash del token recibido (con `hash_equals`), **fuerza la coincidencia del `agent_id`** de la cabecera con el del agente autenticado (si no, 403), y resuelve la tienda **desde el `agent_id`**. Un `store_id` en el cuerpo se **ignora**. Un token de la tienda A contra el `X-Agent-Id` de la B no entrega el trabajo de la B.

La mutacion que pone la tienda en el cuerpo hace **fallar** el test canonico: le llega el trabajo de la tienda B.

### Reimprimir NO es reemitir

La reimpresion crea un trabajo **NUEVO** con `reason='reprint'`, `reprint_of_job_id` y los **MISMOS bytes** y el **mismo sha256**. **No consume ningun correlativo**: no toca `fiscal_documents` ni `fiscal_document_reservations`. La mutacion que reserva un numero hace **fallar** el test canonico.

### El corte de papel: el generador, y una correccion mia

El renderer ahora **corta el papel al final**, con el corte **COMPLETO** (`GS V 65`), que es el estandar y **no depende del modelo de impresora**. Va en los bytes porque el agente no interpreta el ticket: lo recibe hecho.

> **Correccion**: yo dije que `GS V 66` era el corte completo. **Es el PARCIAL** (depende del modelo). En `mike42/escpos-php` v5, `CUT_FULL = 65` (`GS V 65` -> `1d 56 41`) y `CUT_PARTIAL = 66`. Ademas `setCutDistance()` **no existe** en la v5 instalada. El test comprueba que los bytes terminan en `1d 56 41 03` y que **no** aparece `1d 56 42`.

### Un bug real de Carbon 3

`(now(), false)` devuelve **negativo** (-29.99): con esa formula el long-poll salia **al instante**. La forma correcta es `now()->diffInSeconds()`, y hay que conservarla como **float**: truncarla a `int` la anula otra vez (0.997 -> 0). Fijado con un test propio.

### Tres decisiones que van mas alla de lo pedido

1. **El interruptor `PRINT_LAN_AGENT_ENABLED` gatea los cinco endpoints**. `register` es el unico endpoint sin token (no hay token antes de registrarse) y su unica defensa era el interruptor: sin el, cualquiera con acceso de red a la API podria registrar un agente para **cualquier** tienda y tirar de sus tickets, que llevan bytes fiscales. El interruptor ya existia en `config/print.php`.
2. **El hash del token es SHA-256 determinista, no argon2id/bcrypt**: §C.3 pide bcrypt, pero el contrato exige **buscar por el hash** (indice unico), y con sal eso no se puede indexar. Es el patron de **token de API**, no de contrasena: 256 bits, digest rapido.
3. **El `result` encadena dos transiciones** (`claimed -> printing -> printed`): `markPrinted` es estrictamente `printing -> printed` y no hay endpoint para marcar `printing`, asi que sin el encadenamiento el flujo real nunca llegaria a `printed`. La maquina de estados sigue siendo la unica via.

### La maquina de estados

`queued` -> `claimed` -> `printing` -> `printed`; `failed` reintentable; `cancelled` **terminal**; y el **lease caducado** devuelve a `queued` con `attempts++`. Toda transicion valida el estado de ORIGEN y falla con un mensaje claro si no encaja.

### Lo que queda para otras unidades

- `releaseExpiredLeases()` **no tiene consumidor**: falta el comando o la programacion que barra los leases caducados.
- El test de **concurrencia** del long-poll (dos agentes tomando el mismo trabajo) necesita dos sesiones PostgreSQL: es el arnes de 9-ii.
- `DispatchPrintJob` **choca de nombre** con el diagrama del design, donde parece ser lo que entrega el trabajo al agente; aqui es el job de reintento.

> **Duda de seguridad para decidir**: `register` es publico y su unica defensa es el interruptor. Si en Fase 1 se enciende, cualquiera con acceso de red puede registrar un agente para cualquier `store_id` y leer los tickets de esa tienda. Recomiendo un **secreto de registro por tienda** (columna nueva) o limitar `register` a la red local.

### Siguiente unidad

**8-iii** - M24 (`sync_batches` con UNIQUE `(client_id, payload_sha256)`, `legacy_translation_map`), el verificador v2 (mismo canonizado y mismo orden de verificacion), el traductor (un lote es todo o nada) y el aplicador de lotes. Y luego las tres unidades de 0.9 y **0.6.4**.

---

## PR58-secreto-registro - 8-iii: el secreto de registro por tienda (2026-11-05)

- **Estado**: entregado en el PR #66 (rama `feat/fase0-31-secreto-registro`).
- **Por que**: `POST /api/print-agents/register` era el **unico endpoint publico** de la API del agente y su unica defensa era el interruptor `PRINT_LAN_AGENT_ENABLED`. Con el interruptor encendido, cualquiera con acceso de red podria registrar un agente para **cualquier** tienda y leer sus tickets, que llevan **bytes fiscales**.
- **Ficheros**: `database/migrations/2026_11_01_000034_add_registration_secret_to_stores_table.php`, `app/Print/PrintAgentRegistrationSecret.php`, `app/Console/Commands/PrintAgentRegistrationSecretCommand.php`, `tests/Feature/Print/PrintAgentRegistrationSecretTest.php`, y los ajustes en `app/Http/Controllers/PrintAgentController.php`, `routes/api.php`, `tests/Fixtures/PrintFixture.php` y `tests/Feature/Print/PrintAgentControllerTest.php`.
- **Evidencia**: `pest` 131 passed (1750 assertions), con `main` en 129 passed (1727 assertions); `pint` limpio; `php -l` limpio; M34 aplica, revierte y vuelve a aplicar.

### El secreto en claro es FISICAMENTE imposible de guardar

El CHECK de la columna solo admite **64 hex** (`^[0-9a-f]{64}$`), asi que lo que se guarda es **siempre** el hash SHA-256 y el secreto en claro **no cabe** en la columna. Eso convierte la regla "solo el hash" de una disciplina del programador en una **invariante del esquema**.

El secreto emitido es **base64url** (43 caracteres) y el hash que se guarda es su SHA-256 en hex. La mutacion que guarda el secreto en claro **falla por el esquema**, no por el codigo: eso es lo que un CHECK compra.

### El comando

`php artisan ops:print-agent-registration-secret {store}` genera un secreto aleatorio de 32 bytes, guarda **solo** su hash y **muestra el secreto en claro UNA SOLA VEZ**, con el aviso de entregarlo a quien instala el agente y guardarlo fuera del servidor. Cada ejecucion **rota** el secreto: el anterior deja de valer.

### Donde vive la comprobacion

El corte va **dentro** de `PrintAgentController::register`, no en un middleware: un middleware en `routes/api.php` tendria que dejar pasar el caso "sin `store_id`" para no cambiar los 422 actuales, y duplicaria la consulta de la tienda que el controlador ya hace. Con el corte en el controlador: una sola consulta, los 422 intactos, y los otros cuatro endpoints sin tocar.

Y el hashing vive en **un solo sitio** (`PrintAgentRegistrationSecret`): el comando que emite y el endpoint que exige no pueden separarse, o compararian en claro.

### El `register` ahora responde 201

El contrato cerrado de la unidad pedia 201 y el test existente afirmaba 200: hubo que actualizar tres aserciones. **`design.md` §C.3 queda alineado** en esta unidad (dice 201 y nombra la cabecera `X-Registration-Secret` y el comando).

### Decision que se dejo anotada

La columna **no** entra en el `$fillable` de `Store`: queda protegida del mass assignment **por omision**. Y la BD de desarrollo `pos_moderno_v2` esta sembrada por dump, **no** por migraciones (todas las migraciones aparecen como `Pending` ahi): el ciclo de M34 se probo sobre la BD de test, que si esta gobernada por migraciones.

### Siguiente unidad

**8-iv** - M24 (sync) + el verificador v2 + el traductor + el aplicador de lotes. Y luego las tres unidades de 0.9 y **0.6.4**.

---

## PR59-sync-verificador - 8-iv-a: el contrato de wire v2 (2026-11-05)

- **Estado**: entregado en el PR #68 (rama `feat/fase0-33-sync-verificador`).
- **Tareas cerradas**: 0.8.2, 0.8.2-T, 0.8.6 y 0.8.6-T.
- **Ficheros**: `app/Sync/Legacy/{LegacySyncVerifier,LegacyVerification}.php`, `app/Http/Controllers/LegacySyncController.php`, `app/Models/{SyncBatch,LegacyTranslationMap}.php`, `database/migrations/2026_11_01_000024_create_sync_tables.php`, `config/sync.php`, `routes/api.php`, `tests/Feature/Sync/{LegacySyncVerifierTest,LegacyTranslationMapSchemaTest,LegacySyncEndpointTest,LegacySyncTransportTest}.php`, `tests/Fixtures/SyncFixture.php`.
- **Evidencia**: `pest` 146 passed (1843 assertions), con `main` en 131 passed (1750 assertions); `pint` limpio; `php -l` limpio; M24 aplica/revierte/aplica; Redis disponible (predis, `redis:7-alpine`).

### El contrato v2, replicado literalmente

Las mismas claves (`username`, `action`, `data`, `timestamp`, `nonce`, `signature`), el mismo canonizado (`username \n action \n timestamp \n nonce \n sha256(data)`), la misma firma `hash_hmac('sha256', ...)`, los mismos limites, el **mismo orden de verificacion** (cliente conocido -> timestamp `^\d{10}$` -> antiguedad -> `hash_equals` de la firma -> **solo despues** consumo del nonce) y la **misma forma de respuesta**: exactamente tres claves, `status`, `message` y `for`.

El `data` es un **string JSON** y el hash es sobre **sus bytes exactos**: re-codificarlo rompe la firma. Y el fallo de autenticacion responde **401 opaco** (`Invalid Action`): el motivo interno (`unknown_client`, `bad_timestamp`, `expired_request`, `bad_signature`, `replayed_request`) va **solo al log**.

El nonce vive en **Redis con `SET NX EX`** (TTL = `max_age * 3`): mismo contrato que el fichero atomico del legacy, mejor implementacion. Y si Redis no esta, el verificador **falla cerrado**: no acepta sin anti-replay, y hay un test propio del fallo cerrado.

### La correccion que hacia falta: la clave de idempotencia es del LOTE, no del sobre

Yo habia pedido el hash SHA-256 del **cuerpo crudo**. El subagente lo corrigio con un argumento que no se puede discutir: el terminal legacy genera **nonce y timestamp nuevos en cada intento**, asi que un reenvio tiene **otro cuerpo**. Con el hash del cuerpo, un reenvio identico **no se reconoceria**, el lote se aplicaria **dos veces**, la violacion de PK **congelaria al terminal** para siempre: exactamente el fallo S1 que el ADR-0006 existe para tapar.

El "mismo contenido" del reenvio es **el lote**, no el sobre. Queda escrito en el docblock de M24, en el `COMMENT ON COLUMN` y en el verificador.

### Los tres rechazos de transporte, cerrados

Estaban en `config/sync.php` pero **no los usaba nadie**: el maestro aceptaba un lote firmado **por HTTP plano desde cualquier IP**, y el lote lleva datos de venta.

Ahora, **antes de autenticar** (como en el legacy): localhost sin permiso -> 403 `Invalid Action`; sin HTTPS -> 403 `HTTPS is required`; IP fuera de la lista -> 403 `Invalid Action`. Una lista de IPs **vacia** no restringe. Y como van antes de autenticar, un lote malicioso desde una IP no admitida **no gasta ni una verificacion HMAC ni un nonce**.

El default `require_https` sigue en **true**: los tests **declaran** el transporte que necesitan, no relajan el default.

### Dos trampas del entorno

- **No se puede simular HTTPS con `['HTTPS' => 'on']`**: `SymfonyRequest::create()` deduce el transporte **del esquema de la URL** y descarta ese valor del array de servidor. La via correcta es `app('url')->forceScheme('https')`.
- La IP se simula con `REMOTE_ADDR`, porque el repo **no configura proxies de confianza**. Si el maestro va detras de un proxy que no reenvia `X-Forwarded-Proto`, `require_https` rechazara todo: hay que vigilarlo en el **despliegue**, no en el codigo.

### Lo que NO se replica

- El legacy autentica **primero** y el greenfield comprueba la accion y el tamano del lote **antes**: la unica divergencia observable es una peticion **no autenticada y ademas malformada** (400 en vez de 401).
- `DELETE ... LIMIT` del legacy (giftcards) no es portable a PostgreSQL: cuando llegue el traductor, ese lote se **rechaza entero** (fallo cerrado), no se aplica a medias.
- La cifra de "~18 tablas" del plan **no esta verificada**: la evidencia del legacy da **~24** (17 en el nucleo checkout+caja, 7 en holding/quotations/gift-topups).

### Los cuatro huecos del mapa (para 8-iv-b)

1. **El identificador legacy es un string y la FK destino es bigint**: `selling_info.invoice_id` es `varchar(100)` y toda la cadena cuelga de el. El mapa necesita un transform que **resuelva** el id, no un renombrado.
2. **`sell_logs` no tiene tabla destino**: el esquema del mapa no tiene forma de decir "se descarta" (la columna `new_table` a null lo dice, pero la tabla entera no).
3. **`quotation_info` se parte en dos** (`quotations` y `orders`) segun un discriminante `is_order` que el destino no tiene: un **split**, no un rename.
4. **Columnas que hay que inyectar desde el contexto del lote**: `store_id` (obligatorio en `gift_cards`), `sale_id` (en `installment_plans`), `entry_type_id` (en `ledger_entries`), `number` (en `installment_schedules`) y `business_date` (en `cash_registers`).

### Siguiente unidad

**8-iv-b** - el `LegacyStatementTranslator` (reescritor ligero de identificadores contra el mapa sembrado, con el des-escapeo **una vez, en la frontera**) y el seeder del mapa. Despues **8-iv-c** (el aplicador y el job idempotente), las tres unidades de 0.9 y **0.6.4**.

---

## Incidente: el `tasks.md` truncado en 326 lineas (2026-11-05)

### Que paso

El script de documentacion de la unidad 8-iv-a **trunco el `tasks.md` de 432 a 155 lineas** y el squash lo subio a `main`. El `apply-progress.md` y el `design.md` no se tocaron.

**La causa**: el script localizaba el FINAL de un tramo de la tabla de la cadena buscando el **numero de fila** `| 37 |`. Ese numero existe en **tres** tablas del fichero (las unidades medidas, la de la cadena y la de trazabilidad), y en la de la cadena **no existia**: el `array_splice` se comio desde la fila 34 de la cadena hasta la fila 37 de la de trazabilidad. **326 lineas de un tajo**, con el `| 37 |` original y el `| 33 |` de la cadena, es decir, las tareas de las fases 0.1 a 0.9 y la tabla de trazabilidad.

**Como se detecto**: `git show HEAD:openspec/changes/fase0-fundaciones/tasks.md` devolvia 155 lineas donde el commit anterior tenia 432. Un `grep` de las tareas dava **cero** resultados, que es la senal de que el artefacto estaba partido, no de que las tareas faltaran.

### La recuperacion

Se partio del fichero **sano** (`246aba2`) y se reaplicaron los cambios de la unidad con un script que:

1. acota la tabla por su **cabecera** (`| # | Rama | Work unit |`) y no por numero de fila;
2. busca el contenido a Replace por **texto unico** (la rama);
3. **renumera de forma secuencial** (1, 2, 3...), porque el fichero sano arrastraba un numero duplicado de una edicion anterior;
4. **verifica antes de escribir**: 39 filas en la tabla de la cadena, 44 en la de trazabilidad, 9 en la de unidades, 152 tareas y 510 lineas. Si algo no cuadra, **no escribe**.

### La leccion

**Todo script que edite un artefacto compartido tiene que三重-verificar**: localizar el punto por contenido unico (nunca por indice), comprobar el tamano y la estructura ANTES de escribir, y **abortar** si no encaja. El `array_splice` con un indice mal calculado no falla: escribe. Un script que edita un artefacto de 500 lineas es un editor de texto con permiso de destruir.

El mismo patron ya habia mordido dos veces en esta sesion por la interpolacion de PHP en cadenas con comillas dobles (`$data`, `$deadline`, `$fillable`): **usar nowdoc, o concatenar**.

---

## PR60-sync-traductor - 8-iv-b: el traductor de sentencias (2026-11-05)

- **Estado**: entregado en el PR #70 (rama `feat/fase0-34-sync-traductor`).
- **Tareas cerradas**: 0.8.7 y 0.8.7-T.
- **Ficheros**: `app/Sync/Legacy/LegacyStatementTranslator.php`, `tests/Feature/Sync/LegacyStatementTranslatorTest.php`.
- **Evidencia**: `pest` 151 passed (1909 assertions), con `main` en 146 passed (1843 assertions); `pint` limpio; `php -l` limpio; mutation testing en los dos caminos.

### Un lote es TODO o NADA

El traductor acepta las **tres** formas que el legacy emite (`INSERT`, `UPDATE`, `DELETE` con `WHERE` de igualdades simples) y **cualquier otra cosa rechaza el lote entero**: una sentencia apilada, un `DELETE ... LIMIT 1`, un `SET col = col - ?`, un `OR` en el `WHERE`, una tabla fuera del mapa. Y una **columna** que no esta en el mapa se **descarta**; si la sentencia la usa para **filtrar**, el lote falla entero: no se puede filtrar por algo que no existe.

### Tres decisiones del subagente que importan

1. **`resolve_ref:<tabla legacy>`**: el parametro es la TABLA, no la columna, porque `invoice_id` existe en `selling_info` **y** en `selling_item`: con columna seria ambiguo.
2. **Una fila de tabla con `new_table` a NULL descarta la operacion** (con aviso al log) en vez de rechazar el lote: es la unica forma que tiene el esquema de expresar "aqui no existe", y rechazarla **congelaria al terminal**, que es el fallo S1 que el ADR-0006 existe para tapar. Una tabla **sin** fila si rechaza el lote entero.
3. **El `OR` se rechaza**: la salida `where` es un mapa (una conjuncion) y aplanar un `OR` a `AND` cambiaria la semantica. Se verifico que **ningun** INSERT/UPDATE/DELETE del legacy usa `OR`.

### Tres riesgos que quedan ABIERTOS

1. **La columna `transform` es `string(50)` y no cabe**: `cast_enum:paid:paid:due:confirmed:partial:confirmed` son 51 caracteres. **El seeder del mapa (0.9.2) necesita ensancharla**; si no, los conjuntos de enum largos no se pueden declarar.
2. **`inject_*` sustituye el valor de una columna que el legacy ya envia, pero no puede ANADIR una columna que el legacy no envia** (el mapa no tiene forma de declararlo). Consecuencia: `gift_cards.store_id` (NOT NULL en el destino, inexistente en la tabla legacy) hoy **no se puede inyectar**.
3. **El legacy real emite `SET col = col + ?` / `col = col - ?`**, `LIMIT 1` en DELETEs y UPDATEs, y un `WHERE` dinamico (`_inc/ajax.php:154`). Todo eso **rechaza el lote entero**: con el diseno de fallo cerrado del ADR-0006, esos terminales quedarian **congelados con el log creciendo**. Hay que decidir: ampliar el mapa a un delta calculado, o confirmar que se descartan a proposito (el stock, por ejemplo, es un **cache derivado** de los lotes en el destino y no se traslada).

### La tension de `resolve_ref` con el aplicador

El traductor resuelve contra el estado **actual** de la base, asi que un lote que **crea** la venta y luego la **referencia** no se puede traducir de una vez: la venta todavia no existe. La unidad 8-iv-c tiene que resolverlo (traducir y aplicar operacion a operacion, o dos fases).

### Siguiente unidad

**8-iv-c** - el `LegacyBatchApplier` y el job idempotente por `sync_batches`: el lote se aplica en una transaccion, y un reenvio identico responde exito sin reaplicar. Tendra que resolver la tension de `resolve_ref` y el `WHERE` dinamico del legacy.

---

## PR62-credito-iva - 6-iv: el IVA retenido, el credito y las cuotas (2026-11-05)

- **Estado**: entregado en el PR #72 (rama `feat/fase0-35-iva-retenido-credito`).
- **Tareas cerradas**: 0.6.4, 0.6.4-T, 0.6.7, 0.6.7-T, 0.6.8 y 0.6.8-T.
- **Ficheros**: `app/Domain/Credit/{CustomerBalanceService,InstallmentService}.php`, `app/Domain/Fiscal/Enums/TaxType.php`, `tests/Feature/Credit/{WithholdingReceiptTest,CustomerBalanceServiceTest,InstallmentServiceTest}.php`, `tests/Fixtures/CreditFixture.php`, y los cambios en `app/Domain/Tax/{TaxCalculator,TaxLineInput}.php`.
- **Evidencia**: `pest` 157 passed (1970 assertions), con `main` en 151 passed (1909 assertions); `pint` limpio; `php -l` limpio; mutation testing en los tres caminos.

### El test canonico de 0.6.4 pasaba en verde ANTES de implementar nada

El comprobante de retencion **ya existia** (`DerivedDocumentService::issueRetentionReceipt`, de 3b-iii), asi que el test canonico de 0.6.4 era verde sin que nadie escribiera una linea. Es la misma trampa que el canonico de 0.6.5-T tenia: **un test que pasa sin comprobar lo que dice comprobar**.

El arreglo: el canonico ahora escribe el desglose de la venta **desde el resultado del motor** y afirma que el motor no mezcla el impuesto trasladado con el retenido. Asi las dos mutaciones del `tax_type` **tienen a quien fallar**.

### El saldo del cliente se DERIVA, y el cache tiene invariante

`customer_ledger_entries.amount` lleva el **signo** (positivo = debe, negativo = ha pagado) y el `type` dice **que** paso (sale|payment|return|adjustment). El saldo es la `SUM` de los movimientos; `customer_stores.balance`/`due` son un **cache con invariante**, igual que `product_stores.quantity_in_stock` con los lotes. `balance_after` se **recalcula** dentro de la transaccion del movimiento: arrastrar un contador es justo lo que el test debe cazar.

Y un cobro normaliza el signo con `abs()` y lo niega: **un cobro reduce la deuda**, siempre. El signo del llamante no decide el signo del movimiento (un reintegro se registra con su propio `type`).

### La cuota: interes simple, reparto y el redondeo DECLARADO

El interes se calcula en el **servidor** (simple sobre el `payable`), el total es `payable + interes`, el nominal de cada cuota es `total / count` con `BigDecimal` a escala 4 HALF_UP, y **la ultima cuota absorbe la diferencia de redondeo**, de modo que la suma reproduce el total **exactamente** (1000,00 al 2,5 % en 3 cuotas -> 25,00 de interes, total 1025,00, nominal 341,6667, ultima 341,6666).

La cadencia es **mensual** (`addMonthsNoOverflow`, que evita que una cuota del 31 de enero venza el 3 de marzo) porque `installment_schedules` no tiene columna de intervalo: la cadencia la declara el dominio.

### Tres avisos que quedan

1. **`issueRetentionReceipt()` fija `'withholding'` a pelo.** Hoy el motor y el documento coinciden por construccion, no por contrato: si alguien emitiera una retencion desde otro camino, el `tax_type` seguiria siendo `'withholding'` aunque el motor dijera otra cosa. La costura limpia es que el servicio reciba el tipo en vez de fijarlo.
2. **`installment_plans.installment_count` es `unsignedSmallInteger`**: `count > 65535` lo rechaza PostgreSQL con un error de esquema, no con un `RuntimeException` del dominio.
3. **`installment_plans` no tiene columna `total`**: el total a financiar es derivado, coherente con M16, donde `loans.payable` es explicitamente *no* columna.

### Siguiente unidad

**6-v** - las transferencias (0.6.9): el stock sale del **lote origen** y entra en el destino, con **una sola** cabecera. Y despues, **8-iv-c** (el aplicador del lote del sync), que sigue con tres decisiones abiertas.

---

## PR63-transferencias - 6-v: la transferencia entre almacenes (2026-11-05)

- **Estado**: entregado en el PR #74 (rama `feat/fase0-36-transferencias`).
- **Tareas cerradas**: 0.6.9 y 0.6.9-T. **Con esto la Fase 0.6 queda COMPLETA**.
- **Ficheros**: `app/Domain/Inventory/{TransferService,LotFifoAllocator}.php`, `database/migrations/2026_11_01_000035_allow_transfer_lots_table.php`, `2026_11_01_000036_create_transfer_lot_consumptions_table.php`, `tests/Feature/Inventory/TransferServiceTest.php`, y el refactor de `app/Domain/Inventory/LotConsumer.php`.
- **Evidencia**: `pest` 158 passed (2040 assertions), con `main` en 157 passed (1970 assertions); `pint` limpio; `php -l` limpio; las migraciones aplican, revierten y vuelven a aplicar; mutation testing en los dos caminos.

### Los dos huecos que el esquema dejaba abiertos

1. **El lote de destino no tiene donde meter su `purchase_item_id`**: es NOT NULL y UNIQUE (1:1 con la linea de compra que abrio el lote), y un lote de transferencia no viene de una compra. **M35** lo hace nullable y anade `inventory_lots.source_lot_id` (la trazabilidad: este lote salio de aquel), con RESTRICT: no se borra un lote que tiene un lote derivado, porque perder la trazabilidad en silencio es peor que impedir el borrado.
2. **La traza del consumo era de VENTAS**: `sale_item_lot_consumptions` tiene `sale_item_id` NOT NULL, y una transferencia no tiene venta. **M36** crea `transfer_item_lot_consumptions`, el espejo exacto para las transferencias.

### El FIFO, compartido y sin duplicar

El consumo FIFO se extrajo a **`LotFifoAllocator`**: un collaborator **sin traza** que devuelve el plan por lote, descuenta el `quantity_consumed` y lanza el mismo error de stock insuficiente. Lo usan los dos: `LotConsumer` (venta) escribe su traza en `sale_item_lot_consumptions`, y el `TransferService` en `transfer_item_lot_consumptions`.

**Por que no duplicarlo**: una regla de consumo duplicada acaba con el mismo lote consumido dos veces. Y la forma concreta ("el allocator devuelve el plan, el llamador escribe su traza") es mas limpia que un callback: la transferencia necesita el `transfer_item_id` para su traza, y ese id **nace** de la linea que el propio servicio crea por lote consumido.

Lo que **no** cambio: `ORDER BY received_at ASC, id ASC`, el `FOR UPDATE SKIP LOCKED` (el que no encuentra lote falla **sin esperar**) y el mensaje de stock insuficiente. La aritmetica si paso de `float` a `BigDecimal` escala 4 HALF_UP: el epsilon `> 0.000001` del float era innecesario con escala 4 (la diferencia minima es 1e-4).

### Una linea de `transfer_items` por LOTE consumido

Si la cantidad se reparte entre varios lotes, hay **una linea por lote**, cada una con su `source_lot_id`, su `quantity` y su `unit_cost`. Y **una sola cabecera**: el legacy generaba una cabecera de compra POR CADA ARTICULO (P0 #17 del mapa funcional) y el listado de compras se multiplicaba.

### Avisos que quedan

- **La numeracion de migraciones colisionaba**: `000032` y `000033` ya estaban usados (por la caja/ingresos y por `opened_by`). Las dos migraciones de esta unidad se renombraron a **M35 y M36**, y el `down()` de M35 **aborta con `RuntimeException`** si hay lotes con `purchase_item_id IS NULL`, en vez de dejar que PostgreSQL reviente con un error de nulidad.
- **`$actorId` no se persiste**: `transfers` (M29) no tiene columna de actor y no se inventan columnas; el parametro se acepta por simetria con el resto del dominio.
- **Un servicio (producto `type='service'`) no se puede transferir**: no tiene lote, asi que el FIFO no encuentra nada. El mensaje es honesto pero no dice "es un servicio".
- **Mientras la transferencia esta `in_transit`, el stock esta "en el camino"**: fuera del origen y antes del destino. Si el negocio quiere el "en camino" como stock virtual, es otra unidad.

### La Fase 0.6, completa

Con 0.6.9 quedan cerradas las nueve tareas de *"Motor de impuestos, ventas y checkout"*: el motor puro con su ajuste visible, el checkout atomico con sus dos reservas, el T2 fiscal con su reintento, el IVA retenido como documento propio, el credito con el saldo derivado, la cuota con el interes del servidor y las transferencias con una sola cabecera.

---

## PR64-sync-aplicador - 8-iv-c: el lote se aplica de verdad (2026-11-06)

- **Estado**: entregado en el PR #76 (rama `feat/fase0-38-sync-aplicador`).
- **Tareas cerradas**: 0.8.8, 0.8.8-T, 0.8.9 y 0.8.9-T. **Con esto la Fase 0.8 queda completa.**
- **Ficheros**: `app/Sync/Legacy/LegacyBatchApplier.php`, `app/Jobs/ApplyLegacySyncBatch.php`, `tests/Feature/Sync/{LegacyBatchApplierTest,LegacySyncApplyTest}.php`, y los cambios en `app/Sync/Legacy/LegacyStatementTranslator.php`, `app/Http/Controllers/LegacySyncController.php`, `config/sync.php` y `tests/Feature/Print/PrintAgentControllerTest.php`.
- **Evidencia**: `pest` 166 passed (2112 assertions), con `main` en 158 passed (2040 assertions); `pint` limpio; `php -l` limpio; mutation testing en los tres caminos.

### El sync NO aplicaba NADA

El endpoint verificaba la firma y respondia `200 {"status":"success","message":"sync successfully done","for":"sync"}` **sin tocar la base de datos**. Eso no cumplia el contrato: el legacy aplica el lote y, si falla, responde `500 {"status":"error","message":"Sync failed","for":"sync"}`.

Ahora el endpoint **aplica** el lote y usa los **mensajes exactos del legacy** en los dos caminos. Y el motivo del fallo **no** filtra al cliente: va al log, como el resto del contrato v2.

### La idempotencia: el hash del LOTE, no del cuerpo

La clave es `hash('sha256', $rawData)`, donde `$data` es el string `data` **tal cual viaja**. No el hash del cuerpo HTTP: el terminal genera nonce y timestamp nuevos en cada intento, asi que un reenvio tiene **otro cuerpo**; con el hash del cuerpo, el reenvio no se reconoceria, el lote se aplicaria dos veces y la violacion de la UNIQUE **congelaria al terminal** (el fallo S1 que el ADR-0006 existe para tapar).

Un reenvio identico responde **exito**, sin reaplicar, y `sync_batches` sigue con **una** fila. La mutacion que desactiva la comprobacion hace **fallar** el test canonico con la violacion de la UNIQUE.

### Traducir y aplicar OPERACION A OPERACION

El traductor resolvia los ids contra el estado **actual** de la base: un lote que **crea** la venta y luego la **referencia** no se podia traducir de una vez (la venta todavia no existia). El traductor gana `translateOne()` y el aplicador traduce y aplica **una a una**, dentro de la misma transaccion: asi un `resolve_ref` a algo creado por una operacion anterior del mismo lote resuelve.

Y si una operacion falla, la transaccion **entera** se revierte: no queda nada aplicado ni la fila de `sync_batches`. **Un lote es todo o nada.**

### Las tres decisiones que quedan fijadas

- El **`WHERE` dinamico** del legacy (`_inc/ajax.php:154`) y el **`SET col = col + ?`** siguen rechazando el lote entero: es el diseno de **fallo cerrado** del ADR-0006 (el reescritor es ligero, no un parser SQL completo).
- **El stock no se traslada**: `product_stores.quantity_in_stock` es un **cache derivado** de los lotes en el destino, asi que una operacion del legacy que lo actualice no tiene destino.
- La **aplicacion va detras de `sync.legacy_adapter_enabled`**, el interruptor que ya existia y que NADIE usaba (fijado por 0.1.3-T: *ningun modulo emite, sincroniza ni imprime hasta ser validado y activado*). Con el adaptador apagado el terminal queda **pausado** (recibe exito y trunca su log, sin aplicar), no **congelado**: es el comportamiento previo. **Riesgo asumido**: el dato del terminal no se aplica mientras este apagado.

### La carrera de dos envios identicos

Se resuelve con **exito**: el perdedor captura la violacion de la restriccion unica, lee la fila ya aplicada y responde 200. Si no, el terminal veria un 500 por un lote que **si** se aplico.

### 0.8.9 y un conflicto de nombres que se cerro

Los tres modelos (`SyncBatch`, `LegacyTranslationMap`, `PrintAgent`) ya existian, pero el **nombre canonico** de 0.8.9-T no existia. Al renombrar un test para cubrirlo, el nombre canonico de **E.5 #27** (`test_el_agente_trae_trabajos_desde_la_lan_privada_y_la_tienda_se_resuelve_desde_el_agent_id`) **desaparecio**, y 0.9.6 exige que los 44 existan exactamente una vez.

La solucion: **dos tests, no uno renombrado**. El de #27 vuelve a su nombre (con su cuerpo intacto) y el de 0.8.9-T es **nuevo**, con tres capas: el esquema no tiene columna `token`, el valor guardado es `hash('sha256', $token)` y no el token, y el token en claro **no aparece en ninguna fila** de `print_agents` (con dos agentes en dos tiendas, para que el barrido sea real).

### La Fase 0.8, completa

Con 0.8.8 y 0.8.9 quedan cerradas las nueve tareas de impresion LAN y sync legacy: el esquema de impresion, los bytes ESC/POS con el corte, los cinco endpoints del agente, el secreto de registro por tienda, el contrato de wire v2, el traductor contra el mapa sembrado, el aplicador idempotente y los modelos.

---

## PR65-seeders - 9-i-a: los indices que faltaban y el mapa sembrado (2026-11-06)

- **Estado**: entregado en el PR #78 (rama `feat/fase0-39-seeders`).
- **Tareas cerradas**: 0.9.1, 0.9.1-T, 0.9.2 y 0.9.2-T.
- **Ficheros**: `database/migrations/2026_11_01_000037_add_domain_indexes_and_constraints.php`, `2026_11_01_000039_enlarge_translation_map_transform.php`, `database/seeders/{LegacyTranslationMapSeeder,LedgerEntryTypeSeeder}.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Domain/{DatabaseIntegrityTest,TranslationMapSeederTest,DatabaseSeedersTest}.php`.
- **Evidencia**: `pest` 169 passed (5857 assertions), con `main` en 166 passed (2112 assertions); `pint` limpio; `php -l` limpio.

### El mapa estaba VACIO

El adaptador del sync (8-iv-c) rechazaba **cualquier** lote real: el mapa de traduccion no tenia ni una fila. Ahora tiene **182**: **76 columnas trasladadas** y **106 descartadas**, sobre las **17 tablas del nucleo** del terminal (16 con tabla destino; `sell_logs` se descarta entero porque no tiene equivalente).

Las 17 son: `selling_info`, `selling_item`, `selling_price`, `payments`, `customer_transactions`, `sell_logs`, `customer_to_store`, `product_to_store`, `purchase_item`, `bank_transaction_info`, `bank_transaction_price`, `bank_accounts`, `bank_account_to_store`, `pos_register`, `installment_orders`, `installment_payments` y `gift_cards`.

### El criterio de que una columna se traslada

Se traslada si el **destino tiene una equivalente con el mismo significado**. Si el destino la **deriva** (un cache, un contador), **no se traslada**: `quantity_in_stock` es un cache de los lotes y no viene del legacy. Y una columna que **no** esta en el mapa se **descarta**, no falla.

El seeder es **idempotente**: hace `upsert` por (`legacy_table`, `legacy_column`), asi que sembrar dos veces actualiza las mismas filas y no duplica ninguna.

### M28: los indices que faltaban

El test canonico **recorre el esquema** y comprueba que **toda** FK tiene indice, que existe el indice **parcial** de los lotes disponibles (`WHERE available > 0`) y que los CHECK de `inventory_lots` rechazan un `quantity_consumed` o un `available` negativos.

### `transform` no cabia

Era `string(50)` y un `cast_enum` con varios pares (`cast_enum:paid:paid:due:confirmed:partial:confirmed`) son **51 caracteres**. **M39** lo ensancha a `string(255)`: sin eso, los conjuntos de enum largos no se pueden declarar.

### Lo que el seeder declara como hueco

El propio docblock del seeder dice lo que **no** se puede decir con este mapa: la cabecera de la compra (`purchase_info`) todavia no esta en el mapa, y el mapa **no puede anadir** una columna que el legacy no envia (por eso `gift_cards.store_id`, que el destino exige NOT NULL, no se puede inyectar todavia).

### Siguiente unidad

**9-i-b** - 0.9.3: el perfil venezolano con **evidencia trazable** (cada fila declara su `evidence_status` y su `source_ref`; la tasa del 16 % queda `pending_confirmation` hasta confirmarse contra el Decreto del IVA), mas `TaxonomySeeder`, `OpeningBalancesSeeder` y `DemoStoreSeeder`. Y despues **9-ii** (el barrido de los 44 nombres, el arnes de concurrencia y los meta-tests) y **9-iii** (CI, README y los 6 ADR).

---

## PR66-perfil-ve - 9-i-b: el perfil venezolano con evidencia trazable (2026-11-06)

- **Estado**: entregado en el PR #80 (rama `feat/fase0-40-perfil-ve`).
- **Tareas cerradas**: 0.9.3 y 0.9.3-T (0.9.2 la cierra el conjunto de los seis seeders).
- **Ficheros**: `database/seeders/{TaxonomySeeder,DemoStoreSeeder,FiscalProfileSeeder,OpeningBalancesSeeder}.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Domain/{VenezuelanProfileSeederTest,SeedersIntegrityTest,DatabaseSeedersTest}.php`.
- **Evidencia**: `pest` 176 passed (6021 assertions), con `main` en 169 passed (5857 assertions); `pint` limpio; `php -l` limpio; **`migrate:fresh --seed` en verde** sobre la BD de test.

### Lo que siembra cada seeder

| Seeder | Tablas | Filas |
|---|---|---|
| `TaxonomySeeder` | 5 monedas, 5 paises, 5 formatos | 15 |
| `DemoStoreSeeder` | tienda + configuracion + cuenta de caja + su vinculo | 4 |
| `FiscalProfileSeeder` | 5 perfiles + 1 proveedor + 20 tipos + 15 vocabularios + 3 campos + 5 categorias + 4 tasas + 10 series | 63 |
| `OpeningBalancesSeeder` | el saldo de caja de apertura, **sin certificar** | 1 |

### La evidencia: un dato no verificado se MARCA, no se afirma

Las **cuatro** tasas del perfil venezolano y sus **cinco** categorias se siembran con `evidence_status = 'pending_confirmation'` y `source_ref = 'G.O. 5.363/1999'` (el Decreto del IVA, Gaceta Oficial 5.363 del 25 de noviembre de 1999). La fila del 16 % se **localiza por su `source_ref`**, que es la aceptacion literal de la 0.9.3.

Las tres `fiscal_profile_fields` del perfil venezolano si van `verified` (el token `serie` del art. 20 y la frase del contribuyente del art. 8.7). Y **ninguna** fila del perfil declara `verified` sin `source_ref`.

### Los saldos de apertura, SIN certificar

Los siembra el `OpeningBalancesSeeder` con `certified_at` y `certified_by` en **NULL**: los firma una persona (la **B1**). El seeder no puede certificarlos, y el test comprueba que el comando `ops:check-opening-balances` sigue bloqueando el arranque.

### Un ciclo de FKs que dicta el orden de los seeders

Las categorias y las tasas las siembra el `FiscalProfileSeeder`, no el de catálogos: `tax_categories.fiscal_profile_id` es FK a `fiscal_profiles`, y el perfil referencia `countries`/`currencies`. Sembrarlas desde el seeder de catálogos exigiria que el perfil existiera **antes** que el pais que lo referencia. El corte lo dicta el **esquema**, no el nombre del seeder. Orden real: `Taxonomy -> DemoStore -> FiscalProfile -> OpeningBalances`.

### Decisiones que el diseno no fijaba

- **`iva_retenido` no lleva tasa sembrada**: la alicuota de retencion la fija el regimen de agentes de retencion (art. 18), no el Decreto del IVA. Sembrar un 16 % ahi afirmaria una alicuota no verificada y materialmente distinta del IVA.
- **Las tres categorias no gravables llevan tasa 0 %, tambien `pending_confirmation`**: el 0 % es definicional, pero la tabla de alicuotas vive en el Decreto.
- **El vocabulario de estados mapea el estado generico a si mismo** (`draft`/`issued`/`void`): los codigos nativos de CL, MX y CO **no estan transcritos**, y inventarlos seria afirmar un vocabulario.
- **Solo Venezuela lleva `fiscal_profile_fields` y `fiscal_providers`**: el token `serie` y la frase del contribuyente son-batch reconnoscidos; para CL/MX/CO/PA no hay tal exigencia.
- **`as_of` fijo `2026-11-01`**: un saldo de apertura se congela; una semilla que tomara la fecha del reloj sembraria una partida distinta cada dia.
- Los **rangos de las series son de demostracion** y su `credential_ref` lo dice: el rango real lo concede la autoridad o la imprenta.

### Lo que queda abierto

- `fiscal_profile_environments` **sin sembrar**: la capa fiscal lo necesita cuando lleguen los canales reales.
- `income_sources` y `expense_categories` **vacias**: el `LedgerEntryTypeSeeder` ya cubre el catalogo que las sustituye.
- `holes_allowed` en `true` para Colombia y Panama, y `effective_from` solo para Venezuela: no hay fecha de inicio ni tratamiento de huecos transcritos para los otros cuatro.

### Siguiente unidad

**9-ii** - 0.9.4 (`NoCountryLiteralsTest`), 0.9.5 (el arnes de concurrencia reutilizable), 0.9.6 (el barrido de los 44 nombres canonicos) y 0.9.7 (los meta-tests). Despues **9-iii** con el CI, el README y los 6 ADR.

---

## El ledger de intentos cambio de version (2026-11-06)

`gentle-ai` se ha actualizado a la **4.0.0** y el subcomando **`sdd-attempt` ya no existe**: `gentle-ai help` no lo lista y `gentle-ai sdd-attempt settle` responde *unknown command*. En la 4.0.0 los comandos son de **`review`** (la revision por recibos, que es otra cosa: `review start`, `review capture-result`, `review mode`, ...).

**Que significa para la cadena**: el mecanismo de *intento acotado* (`acquire` / `begin` / `settle` / `reset`) con el que se ha gobernado cada work unit **ha desaparecido del CLI**. El trabajo de 9-i-b esta **entregado y mergeado** (PR #81, `78c6b5a`) con su evidencia en el PR y aqui, pero su **cierre administrativo en el ledger no llego a registrarse**: el `settle` fallo con *unknown command*.

**Lo que hay que revisar** (queda anotado, no ejecutado):
- `AGENTS.md` del repositorio y `openspec/config.yaml` describen el flujo de la cadena **con el ledger**: si el ledger ya no existe, esas instrucciones apuntan a un comando inexistente.
- El `openspec/config.yaml` fija `strict_tdd: true` y las reglas del change: eso sigue vigente.
- Mientras no haya un mecanismo equivalente, la **gobernanza de la cadena por work unit** se sostiene en: una rama por unidad, un PR por unidad, `type:feature`, un issue enlazado, el CI como puerta y la evidencia en el `apply-progress.md`.

**Siguiente unidad**: **9-ii** (0.9.4 el test anti-pais, 0.9.5 el arnes de concurrencia, 0.9.6 el barrido de los 44 nombres canonicos, 0.9.7 los meta-tests), con el techo de **2500** lineas por PR.

---

## PR67-suite-meta - 9-ii: el test anti-pais, el arnes y el barrido de los 44 nombres (2026-11-06)

- **Estado**: entregado en el PR #82 (rama `feat/fase0-41-suite-meta`).
- **Tareas cerradas**: 0.9.4, 0.9.4-T, 0.9.5, 0.9.5-T, 0.9.6, 0.9.6-T, 0.9.7, 0.9.7-T, 0.9.8-T, 0.9.9, 0.9.9-T, 0.9.10, 0.9.10-T, 0.9.11 y 0.9.11-T. **Solo queda 0.9.8** (el workflow del CI).
- **Ficheros**: 22 nuevos (el escaner, el inventario de la suite, los 44+6 nombres, el arnes, 6 tests de arquitectura, 8 tests nuevos de dominio y el `README.md`) y 10 modificados (8 renombrados, `phpunit.xml` y `tests/Pest.php`).
- **Evidencia**: `pest` 193 passed (6237 assertions), con `main` en 176 passed (6021 assertions); `pint` limpio en `tests`; `php -l` limpio.

### Los tests de arquitectura NO SE EJECUTABAN

`tests/Architecture/` **no estaba en ningun testsuite** de `phpunit.xml`: los tests de arquitectura eran decorativos**. Por eso el escaner anti-pais (0.9.4) no habria atrapado ni un literal. Ahora la carpeta esta en el suite y `tests/Pest.php` le extiende el `TestCase` (sin `RefreshDatabase`, que no hace falta para leer el esquema).

### Los 44 nombres canonicos, exactamente una vez

El barrido (0.9.6) encontro **28 que ya existian, 7 divergentes que se unificaron y 13 que faltaban** (escritos aqui). Los **6 transversales** de §E.2 tambien: dos divergentes unificados y dos nuevos.

**Un nombre canonico duplicado**: el de la traduccion estaba en dos ficheros. Se dejo el canonico en `tests/Feature/Sync/` (la carpeta que pide la distribucion de la 0.9.6) y se renombro el de `tests/Feature/Domain/`.

**Y una trampa al unificar**: renombrar un test que era el portador de **otro** nombre canonico lo deja huerfano. Se creo un test nuevo con ese nombre: la regla ya estaba cubierta, lo que faltaba era el nombre.

### El escaner anti-pais, con tres decisiones que evitan falsos positivos

- **`serie` se compara como literal EXACTO**: §E.3 lo lista como token, pero en `app/Domain/` hay **seis mensajes legitimos** con la palabra castellana "serie". El token del art. 20 es el literal `'serie'` como valor, no la palabra.
- **Los codigos ISO y `serie` exactos; los nombres de pais con limite de palabra y sin distinguir mayusculas; las monedas y las autoridades con limite de palabra y CON su caso real**: `sat` en minusculas es el dia de la semana y `nit` un piojo.
- **La numeracion de linea viene de un tokenizador** (`token_get_all`), no de una expresion regular: el tokenizador da la linea exacta y distingue el literal del comentario.

Y el **anti-vacio**: el escaner tiene que **demostrar que detecta**, con un fixture que contiene un literal prohibido. Un escaner que no escanea nada pasaria en verde.

### El baseline verde no puede lanzar la suite

Un test que **lance** la suite completa desde dentro de la suite es una recursion infinita. El baseline (#44) comprueba que **no hay** `skip`/`todo`/`markTestSkipped` en el arbol, que todo test aserta algo, y que el numero de declaraciones es el esperado. Sin fallos preexistentes **aislados**: nadie se salta una prueba para que el verde sea falso.

### El README, que exige la 0.9.9

El test de los 6 ADR y el README de arranque (#43) exigia un `README.md` que **no existia**: ahora hay uno, con el arranque (precondiciones, `migrate:fresh --seed`, credenciales, PostgreSQL 17 y Redis 7).

### Tres deudas que quedan anotadas

1. **`pint --test` sobre el PROYECTO completo falla en 8 ficheros preexistentes** (`app/Http/Controllers/Auth/*`, `bootstrap/providers.php`, `config/auth.php`, `database/factories/UserFactory.php`). No se tocaron (son de `main`). **Esto bloqueara el paso `pint --test` que la 0.9.8 quiere anadir al CI**: hay que arreglarlos en la 0.9.8 o el gate nacera rojo.
2. **La tabla de tokens del escaner esta duplicada**: `FiscalDomainEnumsTest` conserva su funcion local `domainLiterals()`. Unificarla con el `CountryLiteralScanner` exigiria tocar un test existente.
3. **`fiscal_profile_environments` sigue sin sembrar** y `income_sources`/`expense_categories` vacias.

### La ultima unidad

**0.9.8** - el workflow del CI con el orden `npm ci` -> `npm run build` -> `pint --test` -> `lint:check` -> `typecheck` -> `pest`, y un paso explicito que verifique `public/build/manifest.json` **antes** de la suite y falle con un error de precondicion (no con un `ViteManifestNotFoundException`). Y hay que **arreglar antes los 8 ficheros** que hacen fallar `pint --test`, o el gate nacera rojo.

---

## PR68-ci-gate - 9-iii: el gate de calidad del CI (2026-11-06)

- **Estado**: entregado en el PR #84 (rama `feat/fase0-42-ci-gate`). **Con esto la Fase 0 queda COMPLETA.**
- **Tareas cerradas**: 0.9.8 (0.9.8-T ya estaba cerrada desde 9-ii).
- **Ficheros**: `.github/workflows/tests.yml` y ocho ficheros del scaffolding de Laravel, **solo de formato**.
- **Evidencia**: `pint --test` **sobre el proyecto entero** en verde; `pest --filter=QualityGate` 1 passed; suite completa 193 passed (6237 assertions); `lint:check`, `typecheck` y `build` en verde.

### El gate no puede nacer rojo

El paso `pint --test` fallaba en **ocho** ficheros preexistentes del scaffolding (`app/Http/Controllers/Auth/*`, `app/Http/Requests/Auth/LoginRequest.php`, `bootstrap/providers.php`, `config/auth.php`, `database/factories/UserFactory.php`). Anadirlos al workflow sin arreglarlos habria dejado el CI **caido en el primer PR**. Los ocho se arreglaron **solo de formato**: el fixer responsable es `fully_qualified_strict_types` (acorta los FQCN de los docblocks y anade el `use` correspondiente), **no** `declare(strict_types=1)`, que si habria sido un cambio semantico. **Cero lineas de logica tocadas**, y auditado con `git diff`, no con la lista de fixers (que lista los *ejecutados*, no los que alteraron el fichero).

### La precondicion del manifiesto, probada de verdad

Sin el paso, borrar el manifiesto hace fallar un test de pagina con un `ViteManifestNotFoundException` y un `ViewException`: un stack trace **indistinguible** de un defecto de la aplicacion. Con el paso, es una anotacion que dice exactamente que es: **una precondicion del pipeline** (`::error::Precondition failed: public/build/manifest.json is missing. Run 'npm ci && npm run build' before the tests.`), con codigo de salida 1 y **sin** excepcion de Vite. Probado con el manifiesto presente (sale 0) y ausente (sale 1 con el mensaje), y restaurado byte-identico.

### El orden final del gate

`npm ci` -> `npm run build` -> **manifiesto** -> `composer install` -> `.env` -> `key:generate` -> **`pint --test`** -> `lint:check` -> `typecheck` -> `pest`. `typecheck` aparece **una sola vez** (no duplicado). `composer install` queda intercalado porque `pint` vive en `vendor/bin`: sin el, el gate ni siquiera podria ejecutarse.

### Un aviso sobre la fuerza del gate

**No hay `pint.json`**: el preset es el **default de Laravel**, no una politica de estilo propia. El gate esta tan fuerte como lo que ejecuta, y hoy ejecuta el default de otro. El dia que alguien escriba codigo que ese preset considera no conforme, el gate lo rechazara sin que haya una decision de estilo detras. No es un defecto de esta unidad, pero es el siguiente sitio donde el gate puede volverse friccion en vez de garantia. **Decidir si se fija un `pint.json` propio es una unidad aparte.**

### La Fase 0, completa

Con 0.9.8 quedan cerradas las **152 tareas** del plan: las nueve fases (0.1 cimientos, 0.2 capa de pais, 0.3 numeracion fiscal, 0.4 catalogo, 0.5 lotes, 0.6 impuestos y checkout, 0.7 contabilidad y caja, 0.8 impresion LAN y sync legacy, 0.9 semilla, suite y CI), con sus 44 nombres canonicos verificados y el test anti-pais ejecutandose de verdad.

**Lo que queda fuera de la Fase 0, por diseno**: la certificacion de los saldos de apertura (**B1**, la firma una persona) y la confirmacion legal del 16 % (**B2**). Y la costura para ver el avance en el navegador, aplazada hasta el final.

---

## PR69-cosatura - la costura: ver el avance (2026-11-06)

- **Estado**: entregado en el PR #85 (rama `feat/fase0-43-cosatura`).
- **Ficheros**: `app/Console/Commands/SmokeSaleCommand.php`, `app/Http/Controllers/SalesController.php`, `resources/js/pages/sales/{index,show}.tsx`, `routes/web.php`, `resources/js/components/{app-sidebar,nav-main}.tsx`, `tests/Feature/Console/SmokeSaleCommandTest.php`, `tests/Feature/SalesPageTest.php`, `README.md`.
- **Evidencia**: `pest` 199 passed (6359 assertions); `pint` limpio; `lint:check` y `typecheck` limpios; `npm run build` regenera el manifiesto con las dos paginas nuevas.

### La venta de prueba, por dentro

El comando monta el escenario con los **sembradores del repo** (no con literales: el dominio no inventa un perfil fiscal), ejecuta un **checkout real** e imprime la anatomia completa: la cabecera con sus dos numeros, las lineas con el snapshot de la tasa y su evidencia, los totales con el ajuste de redondeo, el pago, el **asiento** con la comprobacion de que cuadra, las reservas y como bajo el stock.

**Las comprobaciones son el codigo de salida**: si el total no cuadra, si el asiento descuadra o si el stock no bajo lo vendido, el comando sale con codigo distinto de cero. *No mentir* tambien es un codigo de salida.

### Las ventas en el navegador

`/ventas` (la lista) y `/ventas/{id}` (el detalle con lineas, totales, pagos y el asiento), ambas con `auth`. Se anadio la entrada al sidebar: sin ella la pagina existe pero **no se descubre**.

**Verificado en un servidor real** (`php artisan serve` + login por HTTP): `GET /login` -> 200, `POST /login` -> 302, `GET /ventas` -> 200 con la venta, `GET /ventas/1` -> 200 con el detalle, y `GET /ventas` **sin sesion** -> 302 al login.

### Un hueco real que dejo escrito

El repo **no tiene plan de cuentas**: no hay tabla ni configuracion, y `CheckoutInput::$accounts` es **dato de la entrada**. El comando declara unas cuentas de demostracion y las **imprime**, para que se vea cuales se usaron. En Fase 1 eso deberia ser dato configurable por tienda.

### Lo que falta para verlo desde el navegador

- Un **VirtualHost** que apunte a `public/` (en desarrollo, `php artisan serve`).
- `npm ci && npm run build` en el despliegue.
- La base de datos **migrada y sembrada**: `php artisan migrate --seed`. La de desarrollo (`pos_moderno_v2`) es un **dump parcial**: le faltan 14 de las 39 migraciones y no tiene filas sembradas. El comando lo detecta y dice el nombre de las tablas que faltan.
- Usuarios reales y el `APP_KEY` del entorno.

---

## El CI cazó un bug que solo existe en Linux (2026-11-06)

La costura fallo en el **CI** (2 tests) y pasaba en local. La causa: el **finder de Inertia** busca los componentes de pagina en `resource_path('js/Pages')`, con **P mayuscula**, que es el default del paquete; y este repo los tiene en `resources/js/pages`, en **minuscula**.

En **Windows no se nota** (el sistema de ficheros no distingue mayusculas de minusculas, asi que `js/Pages` encuentra `js/pages`). En **Linux si se distingue**, y el finder no encuentra **ninguna** pagina: la aplicacion web no renderiza nada y los tests de Inertia fallan con *"Inertia page component file [x] does not exist"*.

O sea: **el greenfield no funcionaba en un servidor Linux**. No era un problema de la costura: era un defecto de produccion que la costura destapo, y que la maquina de desarrollo no podia ver.

**La correccion** es `config/inertia.php`, con las rutas reales del repositorio (en minuscula) para el runtime y para los tests. El `vite.config.js` ya usaba `resources/js/app.tsx` en minuscula: ahora los dos lados hablan el mismo idioma.

**La leccion**: una diferencia entre mayusculas y minusculas es invisible en Windows y rota en Linux. El CI en Ubuntu es exactamente el ojo que hace falta para verlo, y por eso el gate de la 0.9.8 no es un tramite: es la unica red de seguridad para esa clase de defecto.

---

## El segundo defecto que la costura destapo: el login no funcionaba (2026-11-06)

Al probar el login **por HTTP de verdad** (no con `actingAs()`), el POST devolvia **419** (CSRF mismatch). La causa: el blade `resources/views/app.blade.php` es una version **personalizada** del starter de Laravel 12, y **le faltaba el `<meta name="csrf-token">`**.

Inertia lee el token de ahi para firmar cada peticion: sin ese meta, **todo POST devuelve 419** y el login no funciona. O sea: **el greenfield no se podia autenticar en el navegador**. Como con el caso de las mayusculas, esto no lo puede ver una maquina de desarrollo en Windows, y el CI tampoco lo ve: el 419 es de una peticion HTTP real, no de la suite.

**La correccion**: el meta vuelve al blade (PR #90), con un comentario que explica por que no se puede volver a quitar. Verificado por HTTP con `curl` y un cookie jar: el HTML trae el token, `POST /login` responde **302 al dashboard**, y `GET /ventas` responde **200** con la venta listada.

**La leccion, la segunda vez en la misma sesion**: el `AGENTS.md` del repo y la documentacion describen el arranque, pero **nadie lo habia probado de verdad**. La costura no solo muestra el avance: **descubre que el arranque no funciona**. Un test con `actingAs()` verifica la pagina; **un login por HTTP verifica el camino**.

---

## PR90-caja-backend - Fase 1, 1.1: el backend de la caja (2026-11-06)

- **Estado**: entregado en el PR #91 (rama `feat/fase1-01-caja-backend`).
- **Ficheros**: `app/Http/Controllers/PosController.php`, `app/Support/Pos/{PosContext,PosCatalog,PosAmount}.php`, `config/pos.php`, `routes/web.php`, `app/Providers/AppServiceProvider.php`, `tests/Fixtures/PosFixture.php`, `tests/Feature/Pos/{PosCheckoutTest,PosProductSearchTest}.php`.
- **Evidencia**: `pest` 213 passed (6545 assertions), con `main` en 199 passed (6359 assertions); `pint` limpio; `lint:check` y `typecheck` limpios; mutation testing que rompe 8 de los 9 tests de cobro.

### El dominio, orquestado: NO reescrito

El endpoint **delega** la venta en el `CheckoutService` (que ya es atomico) y solo resuelve lo que el dominio no puede saber: la tienda activa, las series de la tienda, las fechas por su zona horaria, el plan de cuentas y el precio cobrado. El `CheckoutService` **no se toco**.

### Un fallo de seguridad que los tests encontraron

**El controller de Laravel se reutiliza entre peticiones** dentro de un test (`Route::getController()` cachea la instancia y el RouteCollection vive entre peticiones). Mi primera version **cacheaba el contexto en una propiedad del controller**: la segunda peticion de **otro usuario** abria en la tienda de la primera. En produccion normal no se nota; **en Octane seria un fallo de seguridad**. Corregido: el contexto se crea **dentro de cada accion**, y queda escrito en el docblock, porque es una trampa para cualquier work unit posterior.

### El stock del catalogo es la VERDAD, no el cache

El diseno pedia filtrar por `quantity_in_stock > 0` (el cache) pero el stock real es la suma de los lotes. Se usa la **verdad**: subconsulta agrupada sobre `inventory_lots.available`, sin N+1. **Un servicio siempre aparece**: el legacy tampoco lo ocultaba.

### El cambio, y una contradiccion del propio diseno

`SalePaymentStatus` exige coincidencia **exacta**: con un sobrepago (100 por una venta de 58) la venta queda `confirmed`, no `paid`. El **cambio** se registra en `details` del pago (`cash_received`, `change`) y se devuelve en la respuesta. El **libro contable no se resiente**: el asiento debita el **total**, no lo entregado.

> **Contradiccion del diseno, sin resolver**: el design decia a la vez *"el `amount` de `sale_payments` es lo aplicado al total"* y *"si lo recibido es mayor, la venta queda `confirmed`"*. Si el `amount` fuera lo aplicado (58 = total), la venta seria `paid`. Se ha seguido la segunda regla (la que el propio diseno pide documentar) y la **consecuencia** es que `sale_payments.amount` puede no sumar el total en una venta con sobrepago. Si en Fase 1 se quiere `paid` con sobrepago, la decision es **de dominio**: cambiar `SalePaymentStatus` para aceptar `>=`, o registrar el importe aplicado y tratar el sobrepago como un movimiento aparte. **Queda anotado para tu decision.**

### Decisiones que el diseno no fijaba

- **La tienda activa**: el vinculo del usuario (`user_stores.status='active'` + tienda activa), por `sort_order` y luego id; si no hay, la primera tienda activa del sistema.
- **Las series**: la del **perfil fiscal del pais de la tienda**, no la primera de la tienda (los sembradores dejan series de los cinco perfiles en la misma tienda, y tomar la primera era arbitrario).
- **El codigo de barras se busca exacto** (`UPPER(code) = UPPER(q)`), insensible a mayusculas porque el cajero teclea en minusculas; el **nombre** si es prefijo. Los comodines `%` y `_` se escapan: escribir `50%` no devuelve medio catalogo.
- **El total NO se pre-calcula en el controller**: solo existe cuando el motor ha escrito. Pre-calcularlo obligaria a **replicar** la resolucion de categoria y tasa del dominio (dos verdades que divergen). Se lee de `sale_totals`.

### El contrato de los props (para la pantalla 1-2)

`GET /caja` entrega `store`, `catalog`, `payment_methods`, `document_series_id`, `control_series_id`, `business_date`, `currency_code` y `catalog_page_size`. `GET /caja/productos?q=&page=` devuelve `{ products, page, page_size, total }`. `POST /caja/cobrar` recibe `{ customer_id?, lines: [{ product_id, quantity, unit_price, discount? }], payments: [{ payment_method_id?, amount }] }` y responde **201** con `{ sale_id, invoice_no, control_number, grand_total, status, change }`. Los **importes son texto decimal**.

### Siguiente unidad

**1.2** - la pantalla de la caja *touch*: catalogo, carrito, teclado numerico, cobro, cambio y resumen.

---

## PR92-caja-ui - Fase 1, 1.2: la pantalla touch de la caja (2026-11-06)

- **Estado**: entregado en el PR #93 (rama `feat/fase1-02-caja-ui`).
- **Ficheros**: `resources/js/pages/pos/index.tsx`, `resources/js/layouts/pos-layout.tsx`, `resources/js/lib/pos.ts`, `app/Support/Pos/PosBudget.php`, `app/Http/Controllers/PosController.php`, `app/Support/Pos/PosContext.php`, `routes/web.php`, `tests/Feature/Pos/{PosBudgetTest,PosScreenTest,PosHttpJourneyTest}.php`, `tests/Support/PosHttpServer.php`.
- **Evidencia**: `pest` 220 passed (6678 assertions), con `main` en 213 passed (6545 assertions); `pint` limpio; `typecheck` y `lint:check` limpios; `php -l` sin errores.

### La prueba POR HTTP, que es lo que faltaba en la Fase 0

La unidad incluye **`PosHttpJourneyTest`**: levanta un **servidor real** y recorre el camino completo — `GET /login` -> `POST /login` -> `GET /caja` -> `POST /caja/presupuesto` -> `POST /caja/cobrar` -> `GET /caja` — y verifica **21 aserciones** en **257 s**.

Es la red de seguridad que la Fase 0 no tenia: los dos fallos de produccion (el 419 del CSRF y las mayusculas de las rutas de Inertia) **no los veia ni el CI**, y aparecieron solo al probar el arranque por HTTP.

### El total lo calcula el MOTOR, no el cliente

El precio con impuesto **no se puede calcular en el navegador** sin replicar la resolucion de categoria y tasa del dominio (y el legacy lo hacia asi, y por eso el impuesto salia mal: defecto P0 #13). Anadido **`POST /caja/presupuesto`**: el mismo motor, **no cobra nada**, y devuelve el total. La UI lo pide cuando cambia el carrito.

### El presupuesto y el cobro dan el MISMO total

Hay un test que lo comprueba: el `grand_total` del presupuesto **coincide exactamente** con el de la venta que luego cobra el mismo carrito. El presupuesto con un descuento **no** coincide con el total sin descuento (el motor aplica el descuento). Y el presupuesto **no** toca nada: ni venta, ni stock, ni asiento.

### La pantalla

**A pantalla completa, con su propio layout**: un punto de venta no quiere navegacion lateral. Barra superior con la tienda, la **fecha de negocio** y el usuario; catalogo en rejilla a la izquierda; carrito a la derecha; y el panel de cobro con el **total del servidor**, el importe recibido (teclado numerico grande **y** teclado fisico), el **cambio**, la forma de pago y el boton COBRAR. Al cobrar, un dialog de resumen con el numero de documento, el de control, el total y el cambio, que vacia el carrito.

El **carrito es estado del cliente**: no hay tabla de carritos y **no debe haberla**.

### La moneda, que faltaba en los props

La 1.1 entregaba `currency_code` pero no el simbolo ni los separadores, y una pantalla sin el simbolo no se lee. Los props ahora llevan `currency`: `{ code, symbol, symbol_position, decimals, thousand_separator, decimal_separator }`.

### El catalogo (1.3)

**El precio vive en `product_stores`, no en `products`**: una tienda vende a su precio, y el mismo producto tiene un precio distinto en cada una. El catalogo edita ese precio donde vive, con una fila por tienda activa.

**La categoria fiscal se guarda donde MANDA.** El selector muestra la efectiva (el override de tienda si existe, si no la del producto) y al guardar escribe exactamente ahi: lo que se ve es lo que se guarda, y las demas tiendas siguen al maestro. Si el producto no tiene categoria fiscal, la ficha lo avisa, porque la caja no cobra en silencio una linea sin tratamiento fiscal.

**El stock NO se edita a mano.** `quantity_in_stock` es un cache derivado de los lotes; su lugar es el stock (la compra o el ajuste), no la ficha. La pantalla muestra el stock **REAL** (la suma de los lotes disponibles), no el cache, y el campo no esta en las reglas de validacion: mandarlo no cambia nada.

### Las dos trampas que aparecieron por el camino

**El `ESCAPE` explicito que funcionaba por accidente.** `PosCatalog` declaraba `ESCAPE '\'`, que en PostgreSQL es **redundante** (su escape por defecto ya es la barra invertida) pero no es inocuo: la barra le hace creer al analizador de PDO que escapa el cierre de la cadena, y cuenta los parametros de mas. Con **un** `LIKE` la trampa no muerde, y por eso el codigo funcionaba. Con **dos**, la sentencia se prepara con menos parametros de los que lleva.

**Y el fallo era INTERMITENTE**: el test que lo reproducia **fallo en el CI y paso en la maquina local**, con el mismo codigo, la misma base y el mismo modo de preparacion. Depende de la version de PHP y de libpq, no del codigo. Por eso el test de reproduccion se **borró**: un test que pasa aqui y falla alla es peor que no tener test, es una loteria en cada corrida. Quedan los deterministas: el meta-test que prohibe el `ESCAPE` explicito y el test de comportamiento que prueba que el termino se escapa (`%`, `_` y la barra invertida).

**El camino por HTTP era una loteria tambien**: el cliente tenia el margen por defecto de Laravel (30 s) y la primera peticion paga el arranque entero de la aplicacion (medido: 20,98 s y 24,09 s sin cache de opcode). Ahora el arnes posee el margen, y toda peticion del camino sale por el.

### El libro del cliente (1.4)

**El saldo del cliente estaba AL REVES.** La venta **no** se registraba en el libro del cliente, y lo cobrado se registraba como cobro: un cliente que compraba por 100 y pagaba 100 en efectivo quedaba con saldo **-100.0000**, es decir, credito a favor. Y un cliente a quien se le debia dinero **no tenia forma** de que su deuda subiera: no existia el movimiento de la venta.

**La regla que lo arregla: el libro del cliente es un MINI-LIBRO — la VENTA SUMA y el COBRO RESTA.**

| Hecho | Movimiento | Importe |
|---|---|---|
| La venta | `sale` | **POSITIVO**, por el **TOTAL** — la venta es un hecho entero |
| Un pago que no sea de tipo `credit` | `payment` | **NEGATIVO**, por lo **APLICADO** (el cambio se devolvio y no reduce una deuda) |
| Un pago de tipo `credit` | *ninguno* | es deuda, no cobro |

Asi el saldo **es** la deuda, exactamente, y un cliente que paga todo queda en cero.

**Un test existente AFIRMABA el defecto**: `PosCheckoutTest` fijaba `-58.0000` como el saldo esperado de un cliente que acababa de pagar todo. Eso era el bug, escrito como si fuera la regla. Ese test y la regla nueva son incompatibles, asi que se reescribio, y su nombre **dice la regla** en vez del defecto.

**La ficha muestra el saldo DERIVADO, no el cache**, y avisa cuando el cache no coincide: el cache puede desfasarse, la verdad no. Y el **limite de credito avisa pero NO bloquea** la venta: bloquear es una decision de negocio que no esta tomada.

**Las paginas son Inertia y las escrituras son JSON**: `GET /clientes` es la pagina, `GET /api/clientes` es la API. La caja lleva selector de cliente y **cobra a credito**: si el medio de pago es de tipo `credit`, el importe recibido es el total y el servidor **rechaza** un cobro a credito sin cliente ("una deuda sin destino no se registra").

### Hallazgos fuera de alcance (NO tocados)

`CheckoutService::ledgerLines()` debita la cuenta `receivable` por el **total** cuando hay cliente, pero **no acredita el cobro recibido**: la cuenta contable de clientes queda por encima de la deuda real del libro del cliente (que ahora si es correcta).

**Y una venta a credito queda con `sales.status = 'paid'`**: el `SalePaymentStatus` solo compara importes y no sabe que el medio de pago es de tipo `credit`, asi que un pago a credito del total se confunde con un pago cobrado. El enum `sales.status` es **compartido con el fiscal**, asi que cambiarlo no es cosa de esta unidad: los dos quedan senalados para la siguiente.

### La caja del dia (1.5) — y el defecto que el arqueo destapo

**El cobro EXIGE la caja ABIERTA.** El checkout nunca consultaba la caja: se podia vender sin caja abierta, y `CashRegisterService` estaba ahi, sin usar por el checkout. Ahora `POST /caja/cobrar` llama a `registerFor()` **dentro de la transaccion**, asi que la venta falla con 422 y **no queda ninguna venta**. Verificado por HTTP: *"La caja del dia no esta abierta: abrala antes de cobrar."*

**El saldo en curso es DERIVADO** (de los asientos de esa fecha de negocio, `debito - credito` de la cuenta de efectivo, que es un activo) y el saldo de partida y el contado son **DATOS**: contar una caja es un hecho fisico. El **descuadre** es `contado - esperado`, con su signo.

**Y aqui aparecio el defecto grave que hubo que arreglar antes de poder entregar el arqueo**: `CheckoutService` escribia **un solo asiento por venta y no contabilizaba los pagos**. Sin cliente debita `cash` y todo cuadraba. **Con cliente debita `receivable` y NUNCA toca `cash`**: el efectivo que entra al cajon no llegaba a la cuenta de la caja, y **cada venta con cliente daba un DESCUADRE FALSO**. Un arqueo que miente es peor que no tener arqueo.

La venta ahora **reparte el total** entre la cuenta de efectivo (lo cobrado) y la de clientes (lo que queda a credito), el **reparto de los pagos lo calcula el DOMINIO una sola vez** y el controller lo consume (su propio comentario decia *"una segunda aritmetica es una segunda verdad"*), y el **cobro suelto** escribe su asiento `sale_payment` en la **misma transaccion** que el movimiento del libro del cliente. El saldo de `receivable` contable y el del libro del cliente son **el mismo hecho, contado dos veces**.

**Tambien se arreglo un defecto preexistente del comando de humo**: elegia el perfil fiscal con `->first()` **sin `ORDER BY`**, y un `SELECT` sin orden no tiene orden en PostgreSQL: a veces caia en un perfil sin tasas vigentes.

### Deuda que queda para el mantenedor

1. **Una venta de mostrador con pago PARCIAL** sigue debitando el total entero a la caja: el cajero tiene 30 y el libro dice 58. El descuadre ahi es **real**, no falso, y la venta queda `confirmed`. Es una decision de negocio: **¿se permite vender en mostrador sin cobrar el total?** Hoy si se puede, y eso es un regalo al cajero.
2. **Una venta a credito queda con `sales.status = 'paid'`**: el `SalePaymentStatus` solo compara importes. El enum es **compartido con el fiscal**.
3. **El sobrepago** sigue sin resolverse de dominio.

### Las reglas del cobro (1.6) — las cuatro decisiones del mantenedor

El 2026-11-11 el mantenedor cerro **cuatro decisiones de dominio**, y las cuatro se implementaron en una unidad (PR #102).

**La verdad es UNA COLUMNA: `sale_payments.applied`** es lo que el pago **cubre** de la venta. `amount` sigue siendo lo que dio el cliente, y `details` guarda el efectivo recibido y el cambio para el cajero. Los cuatro consumidores (el estado, el desglose de la caja, el libro del cliente y el asiento) leen la misma verdad. Las filas viejas no la tienen: el fallback es su bruto, resuelto en SQL con `COALESCE(applied, amount)`.

1. **El estado se calcula sobre lo APLICADO**, y un pago de tipo `credit` **no es dinero cobrado**: `paid` si el total esta cubierto por pagos que no son de credito. **El sobrepago queda `paid`** (es el caso NORMAL: un billete de 100 por una compra de 58) y **la venta a credito queda `confirmed`** (nadie cobro un peso). Antes se comparaban los importes BRUTOS con coincidencia EXACTA, asi que las dos cosas estaban al reves. **No se anadio ningun valor al enum `sales.status`**, que es compartido con el emisor fiscal.
2. **Sin cliente, la venta se cobra COMPLETA**: si los pagos no cubren el total, 422 y no queda venta. Con cliente, la parte no cubierta es deuda y se registra.
3. **El limite de credito BLOQUEA**, pero **solo lo que AUMENTA la deuda**: una venta pagada en efectivo nunca se bloquea, aunque el cliente ya este por encima de su limite (pagarle le BAJA la deuda).
4. **El desglose por medio de pago de la caja suma lo APLICADO**: antes, con un sobrepago, decia 100 mientras el esperado decia 58, **en la misma pantalla**.

**Verificado por HTTP real**: sobrepago -> `paid` y cambio 71 · parcial sin cliente -> 422 *"faltan 14.0000"* · parcial con cliente -> `confirmed` · a credito -> `confirmed` · sobre el limite -> 422 *"El cliente debe 72.0000 y su limite es 10.0000..."* · **en efectivo estando sobre el limite -> 201, no bloqueado** · el desglose y el saldo en curso coinciden.

**Un test afirmaba el defecto**: el test del sobrepago fijaba `confirmed` como esperado. Se reescribio: el nombre ahora dice la regla.

### Deuda que queda

- **El detalle de venta** enseña el `amount` bruto del pago (100) y no el `applied` (58): en un sobrepago, la ficha muestra 100 en una venta de 58. Es informacion incompleta, no una mala interpretacion, y es un cambio de UI fuera de la unidad. **Senalado.**

### El T2 fiscal conectado al checkout (1.7)

La venta **emite su propio comprobante fiscal**. Antes se guardaba con `fiscal_document_id` en `null` y el comprobante se emitia **a mano**. El dominio fiscal de la Fase 0 estaba **completo y bien pensado** (el coordinador, el servicio de emision, el contrato del proveedor, las series atomicas): lo que faltaba era **el cableado**.

**El proveedor se RESUELVE, no se hardcodea**: perfil -> entorno (rol `issuer`, de pruebas o de produccion) -> proveedor (activo) -> implementacion, por el `kind`. Solo `printer` tiene implementacion, y es **el camino que el propio diseno contempla**: el sistema es emisor **e** imprenta (el **rol dual**), asi que el numero de control lo da el `ControlNumberGenerator` local. Un `pac` o `portal` **no se emula**: error con mensaje util.

**Un fallo fiscal NUNCA pierde una venta.** T1 ya esta confirmada cuando T2 corre, asi que la caja responde **201** con la venta y el aviso de que el documento fallo y hay que reintentar. Si respondiera un error, el cajero creeria que no se vendio y **cobraria otra vez**: eso es peor que un comprobante pendiente. Las reservas **NO** se liberan, y `ops:emit-fiscal` reintenta **sin quemar numeros**.

**Y el numero de control se reservaba DOS VECES por venta.** Esto se encontro **midiendo**, no leyendo: T1 reservaba uno para el recibo y el proveedor **otro** para el documento fiscal, asi que la serie avanzaba de dos en dos y el comprobante impreso llevaba un numero que **no era** el del documento fiscal. En el mundo real (imprenta externa) es **el MISMO numero**. Ahora la reserva esta **enlazada a la venta** (como la del documento) y el proveedor la **reutiliza**: la serie avanza **una** vez y los dos numeros coinciden.

**El QR**: el research dice que el QR **no es un requisito legal** de la providencia venezolana, asi que el contrato no lo exige. El proveedor lo construye **solo si el perfil declara sus tokens** (`qr_required_tokens`), y si un token declarado no se puede resolver, el QR **no se hace**: uno a medias es peor que ninguno. Con el perfil sembrado hoy, el proveedor local **no emite QR** y el documento lo dice dejando el campo en `null`.

**Tambien se arreglo**: T1 reservaba control incluso para un perfil que **no lo exige**.

### El estado fiscal visible y el comprobante (1.8)

El T2 ya emitia el documento, pero **nadie lo veia** y el comprobante **no tenia endpoint**: el renderizador y la plantilla existian, con sus tests, y **nadie los usaba**.

**El documento era un comprobante con CUATRO huecos**, y los cuatro eran graves:

| Hueco | Antes | Ahora |
|---|---|---|
| Las **partes** | `fiscal_document_parties` **VACIA**: nadie las escribia | el emisor (la tienda y su inscripcion fiscal **primaria**) y el receptor (el cliente, o el consumidor final con el nombre como token del perfil) |
| Las **lineas** | `lines: []` | las lineas de la venta, con cantidad, precio y total |
| La **denominacion** | el `document_type` crudo (`'invoice'`) | la que declara el **perfil** («Factura») |
| El **instante** | la fecha a medianoche | la fecha y la **hora** de emision, en la zona de la tienda |

Las partes se escriben **de forma idempotente** (la tabla es UNIQUE sobre `(documento, rol)`), asi que un reintento no puede duplicarlas. Y el hueco se ve: una tienda sin inscripcion fiscal tiene un comprobante **sin** identificador, no uno con un identificador inventado.

**El comprobante**: `GET /comprobantes/{documento}` con el ancho del papel de la impresora termica y el boton de imprimir. Un documento de otra tienda es **404** (a un cajero no se le dice que existe); uno en borrador es **409** (existe, pero no es un comprobante).

**Y el puente al ticket ESC/POS**: `ReceiptTemplate` y `PrintPayload` eran **dos modelos sin conexion**. Ahora el mismo modelo alimenta a los dos renderizadores, y el ticket lleva el **mismo numero de control** que el comprobante: el defecto que la 1.7 acababa de arreglar habria vuelto por el otro lado.

**El estado fiscal se ve** en la lista de ventas, en el detalle y en el **dialogo de la caja**, con el reintento sin salir del mostrador y sin perder la venta.

**Verificado por HTTP real**: el cobro devuelve `fiscal.status = issued` con su numero de control, y el comprobante sale con la denominacion, la fecha y la hora, el emisor, el total y la base con el impuesto por alicuota.

### El catalogo de demostracion (1.9)

**Un POS sin catalogo no es un POS.** Una instalacion nueva **no tenia catalogo**: el sembrador hacia la tienda, sus ajustes, la cuenta bancaria, los perfiles fiscales y las series, y nada mas. Una tienda recien sembrada **no podia vender nada** (*"El producto 1 no tiene categoria fiscal en la tienda 1"*). Y lo unico que creaba el producto de demostracion era `ops:smoke-sale`: un **comando de humo es una prueba, no un sembrador**.

Ahora la instalacion trae **6 categorias de producto** (3 anidadas), **3 marcas**, **4 unidades**, **3 cajas**, **11 productos** con su precio y su ficha de tienda, un **cliente** con su limite de credito, y una **compra de demostracion** cuyos **lotes son el stock**.

**El stock NO se escribe**: `inventory_lots.purchase_item_id` es NOT NULL y UNIQUE (el lote y su linea de compra son 1:1), asi que el stock tiene que venir de una **compra real**, con cabecera, linea y totales, como en el legacy. El **cache** se refresca desde los lotes con el `StockInvariant`: el cache es un derivado, y escribirlo a mano es escribir una mentira.

**Sembrar dos veces no duplica nada**: la compra se identifica por su **`invoice_no`** y, en cascada, la linea por (compra, producto) y el lote por su linea de compra. Las **fechas son fijas**: una semilla fechada con el reloj siembra una partida distinta cada dia y el FIFO no seria el mismo. El test que mas importa siembra el `DatabaseSeeder` entero **dos veces** y comprueba doce tablas **y que los ids de los lotes y de las compras sean los mismos**.

**Y el override que prueba la precedencia**: un producto lleva el override de categoria fiscal **de la tienda**, y el test **no mira la fila**: mira el **total que calcula el motor** (override exento -> `tax_total` 0.0000; producto gravable sin override -> 1.6000). Un override que no cambia el total no es un override que manda.

**Verificado sobre la base real**: la caja lista **12 productos** con su stock real, y la venta de una linea gravada y otra exenta da **7.1400** (2 x 2.0000 con 16 % = 4.6400, mas 2.5000 exento) con el comprobante llevando el marcador **(E)**.

### Una aclaracion sobre `ledger_entry_types`

La **migracion M18** siembra los siete tipos de asiento y **tambien** hay un `LedgerEntryTypeSeeder` que los siembra con `upsert`. **No es una duplicacion accidental**: el `docblock` del seeder lo explica ("hay pruebas que se apoyan en el catalogo SIN sembrar: `RefreshDatabase` migra pero no siembra; el 0.7.1-T comprueba que el catalogo esta sembrado despues de migrar. El seeder es la lista AUTORITATIVA"). **No lo "arregles"**: quitar el insert de la migracion dejaria sin catálogo a las bases migradas sin sembrar.

### El plan de cuentas por tienda (1.10)

**Un plan de cuentas es un DATO del negocio, no configuracion del despliegue.** El negocio decide que cuenta es su caja y cual su cartera, esa decision cambia con el tiempo, y es **distinta en cada tienda**: en un fichero de configuracion no se puede cambiar sin desplegar, y no puede haber un plan por tienda. El propio `config/pos.php` lo admitia (*"no hay tabla de cuentas"*).

Dos tablas: **`accounts`** es el **catalogo** (`code` UNIQUE, `name`, `type`) y **`store_accounts`** es el **plan de cada tienda**, con el **rol** en el **vinculo** (por eso dos tiendas pueden tener planes distintos sobre el mismo catalogo). UNIQUE `(store_id, role)` y UNIQUE `(store_id, account_id)`.

**La invariante que se gana la tabla**: el **tipo** de la cuenta debe ser el que el rol exige (cash/receivable -> activo, tax_payable -> pasivo, revenue -> ingreso). Si a la cuenta de ingresos se le asigna el rol `cash`, el balance deja de cuadrar y **nadie se entera hasta que el reporte lo dice**. Se comprueba **al asignar**, y el mensaje nombra el rol, la cuenta y el tipo esperado.

**Y sin fallback**: si a la tienda le falta un rol, el cobro falla con un mensaje que la nombra y dice los roles que si tiene. Un default taparia un plan incompleto **en silencio**, que es el mismo defecto que el saldo del cliente. `config/pos.php` pierde los codigos (-39 lineas) y un **meta-test** que lee el fichero blinda que no vuelvan.

La **caja del dia** tambien hubo que tocarla: leia la cuenta de efectivo de la configuracion, y al leerla del plan ahora puede fallar, asi que responde **409** en vez de un 500.

**Verificado sobre la base real**: el plan sembrado (12 cuentas, los 4 roles de la tienda) y el asiento de una venta usa `1100000 Efectivo y caja`, `4010000 Ventas` y `2110000 Impuesto por pagar`, las tres **en el catalogo**.

### El catalogo de cuentas mantenible y la coherencia del plan (1.11)

Hasta ahora la pantalla solo editaba el **rol** de una cuenta que ya existia: quien migraba su plan tenia que meter las cuentas en la base a mano. Y el legacy **no tenia** plan que migrar. Ahora se puede dar de alta una cuenta desde la aplicacion, con su codigo **normalizado** (mayusculas, sin espacios) y el codigo repetido rechazado por el **dominio**, no por PostgreSQL.

**La regla de la baja**: una cuenta **con movimientos no se borra, se apaga** (el historico contable la necesita). Borrar solo es posible si **nunca se ha usado**, y el mensaje dice cual de los tres motivos se aplica y que hacer.

**Y la coherencia que faltaba**: `roles()` ignoraba las cuentas apagadas y `assign()` no. El plan decia que faltaba el rol `cash` y a la vez que ya lo cumplia, y **el plan quedaba bloqueado**: no se podia cambiar la caja de cuenta, que es justo lo que hace un negocio. **Reproducido por HTTP** antes del arreglo. La regla que lo cierra: **una cuenta apagada sale del plan** (se lleva sus vinculos) y **encenderla no le devuelve el rol** (hay que volver a asignarselo, y el aviso lo dice). `assign()` ahora pregunta **como `roles()`** y, si encuentra un vinculo residual de una cuenta apagada, **lo libera** en vez de quedarse atascado: el dominio se repara solo.

### El detalle de venta con lo aplicado (1.12)

Un pago tiene **tres** cifras y la ficha solo ensebaba una: lo **recibido** (100), lo **APLICADO** (58) y el **cambio** (42). En un sobrepago la ficha decia **100 en una venta de 58** mientras el comprobante fiscal decia 58: **dos verdades en dos pantallas de la misma venta**. Ahora la ficha muestra las tres, y cuando lo aplicado **no cuadra** con el total avisa **con la cifra** (en una venta a credito la diferencia es deuda, no un error). La aritmetica vive en el **dominio** (`SalePayments`/`SalePaymentSummary`) y el **fallback** de las filas antiguas esta en **un solo sitio** (`AppliedAmount`), que `CashDay` y `SalePaymentStatus` ahora comparten.

### La tienda resuelve su perfil fiscal (1.13)

`resolveSeries()` leia el **`country_id` de la tienda como si fuera el `fiscal_profile_id`**, y funcionaba **por casualidad** (en la demostracion ambos son 1). En un local de otro pais usaria las series de **otro perfil**, o caeria al *"la primera serie de la tienda"*, que es una caja que no es de su pais. Ademas no miraba la **vigencia** del perfil.

Ahora: el perfil **declarado** por la tienda (nueva columna `stores.fiscal_profile_id`, para el regimen especial) **manda**; si no declara ninguno, el **vigente de su pais**, medido con la **fecha de negocio** y no con el reloj del servidor; y si declara pais **sin perfil vigente, falla** con un mensaje util. **Una serie de otro pais no es una serie.** Y T1 y T2 usan **la misma serie**, con un test que monta una tienda de perfil propio.

### Deuda que queda

- **Borrar una cuenta apagada y nunca usada pierde la traza** de *"esta cuenta fue la caja hasta tal dia"*. Es el precio de la regla simple; el historico contable conserva la suya.
- El **QR no se dibuja como imagen** (no hay generador y no se admiten dependencias).
- El **POS no distingue un RIF de una cedula** (el cliente tiene un unico `tax_id`).
- `AGENTS.md` y `openspec/config.yaml` describen el ledger `sdd-attempt`, que **ya no existe** (CLI 4.0.0). Y la seccion "Layout" del `AGENTS.md` esta **desfasada**.
- `SmokeSaleCommand::perfilYSeries()` tiene su **propia** regla de resolucion de perfil: hoy coincide con la de la caja solo por el orden de siembra.
- `income_sources`/`expense_categories` vacias; tokens del escaner duplicados; `releaseExpiredLeases()` sin consumidor; `DispatchPrintJob` con nombre engañoso; `print_agents` sin `instance_id`; `char_per_line` legacy no migrado.

### F2-01 — Los permisos y los roles aplicados (PR #118, `9ee2533`)

**El dominio esta solido; lo que faltaba era el BORDE, y el borde empezaba por la puerta.** El esquema de permisos estaba normalizado y era bueno, y **ningun codigo lo leia**: no habia `Gate`, ni `Policy`, ni middleware, ni permisos sembradas, ni usuarios sembrados (el `User::factory(10)` estaba comentado). **Hoy cualquier usuario autenticado hacia todo**: un cajero podia abrir la caja del dia, **cerrar la caja de otro** y editar el plan de cuentas.

**El conjunto de permisos es CERRADO y vive en UN solo sitio**: un enum cuyo valor es el slug (`{modulo}.{accion}`), que el seeder siembra. **28 permisos en 11 modulos**, derivados de las **rutas que existen**, no de los ~190 del legacy (y **sin sus typos**: `crate_category`, `updadte_pmethod_status`).

**Tres roles son un CONTRATO**: superuser (todo, por `Gate::before`), cajero (el mostrador y la caja del dia) y contador (lectura y reportes). El superusuario se reconoce por el **slug de un rol**, que es DATO.

**El permiso de una ruta se declara JUNTO A LA RUTA** (43 de 74; las 31 restantes son publicas, del agente de impresion y del sync —con autenticacion propia—, o de auto-servicio), y un test recorre las 43 con un dataset: cada una **rechaza** al rol sin su permiso y **acepta** al que lo tiene. Esa es la red que impide que la unidad rompa lo que funciona.

**Y `Gate::before` concede SOLO los slugs del catalogo**: un slug mal escrito en una ruta **no abre la puerta a nadie**, ni al superusuario. **Falla cerrado**, al contrario del costumbre de Laravel, y a proposito.

**El ambito por tienda** se aplico tambien a los **comprobantes**, no solo a la caja: con el ambito solo en el `PosContext`, un cajero de la tienda A habria seguido viendo el comprobante de la B, y el aislamiento no habria sido real.

**El cambio de fondo**: la `UserFactory` crea al **administrador**. Sin eso, **164 tests existentes fallaban con 403**, porque estaban escritos bajo la suposicion —falsa, y el defecto que se corrige— de que "cualquier usuario autenticado hace todo". Los tests de dominio usan al usuario como **medio**, no como sujeto; el permiso se prueba donde tiene que probarse, con roles creados explicitamente. **Ningun test existente se relajo.**

**Verificado por HTTP de verdad**: el superusuario entra en las ocho rutas; el cajero entra en caja, dia, ventas, clientes y catalogo, y recibe **403** en contabilidad, usuarios y roles.

**Dos riesgos que hay que tener presentes**: un usuario **sin rol no puede hacer nada** (en una instalacion viva eso es un **corte**, no una mejora: hay que asignar roles **antes** de desplegar), y **`db:seed` repone la matriz** de los tres roles por defecto (son un contrato, no una sugerencia).

### F2-02 — Los tokens del perfil y la inscripcion fiscal del emisor (PR #121, `eaff1c0`)

El codigo **ya leia** tres tokens del perfil fiscal que **nadie sembraba**, asi que el comprobante que emitia el sistema **no cumplia la providencia**: **no decia que se emitia conforme a ella** (art. 19) y una venta **sin cliente no tenia receptor** (art. 8.6). Y `store_fiscal_registrations` no la sembraba nadie, asi que el emisor salia con su **RIF en `null`** (art. 8.4).

**El perfil declara ahora su propia providencia**: `Providencia Administrativa SNAT/2026/00093 del 07/09/2026 (Gaceta Oficial N.º 43.484 del 21/10/2026)`, con la evidencia marcada **`verified`** (arts. 19 y 9.3, transcritos del research).

**Y el nombre del consumidor final va con evidencia `pending_confirmation`**, a proposito: el research **no transcribe un literal**, asi que *"Consumidor Final"* es la **designacion que declara el perfil**, no una cita. Marcarlo `verified` romperia la convencion del propio seeder, e **inventar una cita es peor que marcarla pendiente**.

**El `qr_required_tokens` NO se siembra**: el QR es un hallazgo **negativo** verificado (no aparece ni en SNAT/2026/00093 ni en SNAT/2024/000102). El codigo **ya** trataba igual "no existe" y "vacio": **faltaba el test**, y ahora los dos casos quedan fijados, para que mañana alguien siembre la fila vacia y el QR **no salga igual**.

**La inscripcion del emisor** lleva un `tax_id` **obviamente de demostracion** (`DEMO-J-000000000-0`): conserva la **forma** del RIF para que la columna se lea como lo que es, y el prefijo `DEMO-` hace que **no se pueda usar por error**. `issued_at` queda en `null`: no hay inscripcion real, y una fecha sembrada seria **inventar un acto administrativo**.

**Verificado por HTTP**: el comprobante de una venta sin cliente sale con la mencion de conformidad, el RIF del emisor y el **Consumidor Final** como receptor.

**Un hueco real que queda abierto**: el art. 8.6 pide, para el consumidor final, *"como minimo, el numero de cedula de identidad o pasaporte"*, y **el mostrador no recoge ese documento**: el consumidor final sale **sin identificativo**. Es una decision de negocio (¿el mostrador debe pedir la identidad cuando la venta no lleva cliente?) y es una unidad propia.

### F2-03 — Las credenciales del proveedor fiscal (PR #123, `3d58fa1`)

`fiscal_providers.credentials_ref` era **texto libre que NADIE resolvia**: el codigo que necesita una clave, un token o un secreto de firma **no tenia de donde sacarlo**. No habia equivalente a `SmsProvider::credential()`.

Ahora la fila declara el **prefijo** de sus variables de entorno (`credential_env_prefix`, **la misma convencion** que `sms_providers`) y el codigo resuelve `PREFIXO_` + `NOMBRE`. `credentials_ref` se queda (puede tener otros usos) pero esta unidad no lo usa.

**El nombre de la variable vive en UN solo sitio**, para que el mensaje que la nombra **no pueda mentir** sobre ella. Y el test es una **triangulacion**: un `FiscalProvider` y un `SmsProvider` con el **mismo prefijo** tienen que leer la **misma** variable.

**Tres mensajes distintos**, y ninguno dice el valor: el canal local **no necesita** credenciales (su prefijo en `null` es **legitimo**, y el seeder lo dice), una fila sin prefijo usada por un canal que las necesita es un error de **configuracion**, y el secreto que no esta en el entorno es una tercera cosa. **El secreto no se escribe en ningun sitio**: ni en la fila, ni en el log, ni en la respuesta.

### F2-04 — El control cuando el canal es externo (PR #125, `bad7af5`)

Con el **Portal del SENIAT**, el **numero de control lo asigna la AUTORIDAD, no el emisor** (el research lo dice literal: *"el control lo asigna la imprenta, no el emisor"*). Hoy el modelo era el contrario: T1 reservaba **las dos series** y el proveedor local reutilizaba la reserva de control. Ese modelo **solo vale** si el sistema es tambien la imprenta (el **rol dual**). **Sin cambiarlo, el adaptador habria obligado a rehacer el checkout** (riesgo R2 de la exploracion).

La pregunta **"¿quien asigna el control?"** es ahora una propiedad del **canal**, y por tanto del **dominio**: **`ProviderKind::issuerReservesControl()`**. **Un metodo, en el enum**: ni un literal en el checkout, ni un flag en la base. `printer` reserva; `pac` y `portal` no.

El checkout **pregunta antes de reservar**, y el canal le llega **como dato** en la entrada: el contexto lo resuelve con el `FiscalProviderResolver` (que se detiene **antes** de instanciar, porque preguntar por un `portal` sin adaptador no es un fallo) y **el checkout no resuelve el proveedor por su cuenta**.

**Hoy no cambia nada observable**: la tienda de demostracion usa el canal local. Es un **adelanto**, no un cambio. Y una diferencia observable, y la correcta: **una tienda sin entorno de emision configurado ya no puede cobrar** (422). Sin serie no hay venta, y **asumir** el canal local en silencio habria roto la regla de *"nada se adivina"*.

### F2-05 — El ticket sale al cobrar (PR #127, `9dd8bd8`)

`CheckoutService::checkout()` **no tocaba `print_jobs`**. El unico productor era `ReceiptController::imprimir()`, que exige que **un humano** abra el comprobante, pulse imprimir y elija destino. **Una caja que depende de la pantalla para dar el ticket es una caja que se queda sin ticket.**

Ahora el trabajo se encola **despues** de T1, **fuera** de la transaccion, **en el mismo sitio** que el disparo del T2 fiscal: los bytes se congelan antes de escribir la fila, y **congelar bytes es trabajo, no escritura** (dentro de la transaccion alargaria el bloqueo de la venta). Y va **despues de T2**, porque el ticket **es** el comprobante en otro papel: sin documento emitido no hay ticket.

**Un fallo de la impresora NUNCA pierde la venta**: la venta ya esta confirmada, el fallo se dice en la respuesta y en el log, y la respuesta sigue siendo **201**. El resultado es un **vocabulario cerrado de ocho estados** (`queued`, `not_queued`, y los seis motivos: `auto_print_disabled`, `no_destination`, `ambiguous_destination`, `no_document`, `document_not_issued`, `dispatch_failed`).

**El sistema no adivina**: sin destino activo, o con mas de uno, lo dice y el ticket queda pendiente de que alguien lo imprima. Y `store_settings.auto_print`, que **nadie leia** desde M04, ahora se lee.

**Y el defecto que el cableado destapo**: la respuesta del cobro decia `invoice_no: serie-0013` y el comprobante decia **`Nº 3`**. Un numero **crudo no identifica un documento**: hay cinco series en el catalogo y sus prefijos son distintos por pais (`serie-001`, `33`, `NMX`, `CFE`, `FE`), asi que *"Nº 3"* podria ser la tercera factura de cualquiera de ellas. El comprobante ahora compone el numero **completo**, y **el papel y la respuesta dicen exactamente el mismo numero**, porque son el mismo documento.

### F2-06 — El escritor directo a la impresora (PR #129, `c1d2638`)

El transporte `server_socket` estaba en el esquema de `print_targets` y **no habia ni un `stream_socket_client` en `app/`**: un destino de ese tipo era un trabajo que se encolaba y **nunca salia**. La F2-05 encolaba el ticket al cobrar; hacia falta alguien que lo escribiera.

**Quien escribe lo decide el TRANSPORTE**, que es dato de la fila: `server_socket` -> **el servidor**; `lan_agent` -> **el agente** (el servidor solo lo deja encolado: si lo escribiera tambien, el ticket saldria **dos veces**); `browser` -> no hay destino fisico.

Los bytes van **exactamente** como se congelaron: el escritor comprueba el `sha256` **antes** de escribir, y si no coinciden **no escribe nada** (eso es corrupcion). El endpoint es explicito: `tcp://servidor:9100` con `stream_socket_client`, y `smb://` o un UNC por la **cola de Windows** con `fopen`. Cualquier otra cosa falla con mensaje util: **nada se escribe a ciegas**.

El estado pasa por la **maquina de estados que ya existia**: `claimByServer` se **anadio** a ella (el `claim` viejo exige un `agent_id`, y el servidor no es un agente), reutilizando el **mismo `transicionar()` privado** y la misma puerta atomica (`UPDATE ... WHERE status = 'queued'`). **Dos bombeos no toman el mismo trabajo**, y el `PrintAgentController` ya filtra por `transport = 'lan_agent'`.

`ops:print-pump` bombea **una vez y sale**: el bucle es del scheduler (F2-14).

### Dos cosas que conviene saber

- **El CHECK del esquema solo admite el puerto 9100** (`endpoint ~ '^tcp://[A-Za-z0-9._-]+:9100$'`). Una impresora de red en otro puerto (9105, 515, 631) **no es admisible**: es una limitacion heredada del diseño y es una **decision del mantenedor** (aflojar el CHECK, o aceptar que la impresora de red siempre esta en el 9100). El caso de puerto arbitrario si esta cubierto en la regla pura de `PrintEndpoint`.
- **El `heartbeat` del agente sobreestima su trabajo pendiente**: cuenta `pending_jobs` como *todos* los trabajos encolados de la tienda, incluidos los de `server_socket` que el agente nunca reclamara. Ningun test lo afirma; queda senalado.

### F2-07 — Los destinos de impresion administrables (PR #131, `ccd0443`)

`printers` y `print_targets` **no los administraba nadie**: hoy un destino se plantaba en la base a mano. Una tienda **no podia decir** que impresora tiene, ni con que perfil, ni de que ancho, ni si admite QR. Y `char_per_line` **no lo leia nadie**: una linea mas larga que la impresora salia cortada, o no salia. El **TICKET MUDO**.

Ahora la tienda los declara y el sistema **no adivina**: el endpoint lo valida el **dominio** (`PrintEndpoint::paraTransporte`), que dice **que endpoint es**, **que transportes admiten endpoint** y **que formas se aceptan**, en vez de un "violacion de restriccion" de PostgreSQL. `browser` no lleva endpoint, y eso tambien se dice. Todo cambio **queda auditado**.

**Y el ancho se comprueba ANTES de escribir una sola letra**: una linea que no cabe **no se recorta en silencio**, el ticket **falla** con un mensaje que la nombra, cuanto mide y cuanto admite. Un comprobante fiscal **no puede ir recortado** (la linea diria una cosa y el papel otra) **ni le puede faltar una linea**. Y el destino **tiene que declarar su ancho**: sin ancho declarado no se puede componer un ticket, porque un ancho inventado produce un ticket cortado en silencio. **Por eso el default de 32 caracteres desaparece de la columna**: con un default, `char_per_line` nunca seria nulo y la regla no tendria con que dispararse.

El **test de conexion** abre la conexion y la cierra, sin imprimir: la impresora de red responde, o no responde **y dice por que**. El `lan_agent` **no se puede probar desde el servidor** (quien conecta es el agente) y `browser` no tiene destino fisico: ambos lo dicen.

### F2-08 — Reimpresion, reintento y barrido de leases (PR #133, `06bcec4`)

Tres agujeros **encadenados**: `PrintJobReprinter` **no tenia ruta** (un ticket impreso mal no se podia volver a imprimir), el dispatcher **no admitia `reason` ni `reprint_of_job_id`** (nadie sabia por que se reimprimia ni cual) y `releaseExpiredLeases()` **no tenia consumidor** (un trabajo con el lease caducado quedaba **bloqueado para siempre**).

**Una reimpresion reimprime los MISMOS bytes**: no vuelve a componer el ticket, porque los bytes congelados son la verdad del comprobante y recomponer puede dar un ticket **distinto** del emitido. **Un comprobante que cambia es un comprobante que miente.** Y **no reserva nada**: reimprimir no es emitir otro documento fiscal. El reintento hace lo mismo con los bytes que ya tenia, y la maquina de estados cuenta el intento.

**El barrido es del SISTEMA, no de una tienda**: `releaseExpiredLeases($storeId)` es por tienda, asi que el comando itera por las tiendas con trabajos caducados. Barrer solo la tienda del usuario dejaria los trabajos de las demas bloqueados para siempre, que es justo el fallo que se arregla. El comando barre **una vez y sale**.

La **cola de trabajos** es ahora una pantalla: estado, destino, intentos, motivo de fallo y motivo de reimpresion, con reintentar y reimprimir. Permisos nuevos **en el enum**: `printing.retry` y `printing.reprint`.

### Dos cosas en las que el plan se equivoco, y un hueco

- **NO hay migracion nueva: las columnas ya existian.** `print_jobs.reason` y `print_jobs.reprint_of_job_id` estan en `2026_11_01_000023_create_print_tables.php` (lineas 172-177) y en la base, verificado en `information_schema` (con la FK de `reprint_of_job_id`). La migracion que habia pedido el plan habria fallado con *"column already exists"*. Lo que **si** era real es lo segundo: el dispatcher no escribia esas columnas, y ahora si.
- **Los parametros nuevos del dispatcher no tienen consumidor de produccion todavia**: el unico camino que crea una reimpresion es el `PrintJobReprinter`, que **no pasa por el dispatcher** a proposito (el dispatcher compondria el ticket). estan por contrato, no porque algo los use hoy.
- **SIN AUDITORIA**: la administracion de impresion audita sus cambios de configuracion, pero el **reintento y la reimpresion no** escriben en `audit_logs`. No lo pedia el encargo y no quedaba margen: es un hueco consciente para la unidad de auditoria.

### F2-09 — El canal del agente endurecido (PR #135, `8758f67`)

El token del agente LAN se guardaba en **SHA-256 plano** y el middleware **lo buscaba por el hash**. Eso no es un hash de contrasena: es un hash rapido, y el token es la credencial de una caja. Los seis defectos tenian que irse **antes** de escribir el agente .NET: un cliente que sale con el token en SHA-256 obliga a migrar despues a todos los agentes desplegados.

- El token es un **hash de contrasena** (argon2id) verificado con `password_verify`. Y como argon2id **no se indexa**, el agente ya **no se localiza por su hash**: se localiza por su id (el `X-Agent-Id` que el research ya fijaba) y el token se verifica contra **esa** fila. Si falla, se prueba el hash previo **solo si** la ventana de gracia sigue abierta.
- El **token en claro no se persiste**: ni en la fila, ni en el log, ni en la respuesta.
- **Una instalacion es una fila**: registrarse con un `instance_id` que ya existe **reemplaza** la anterior y **mata el token viejo**. Sin eso, un terminal **reinstalado** dejaba vivo el token robado.
- La **revocacion es definitiva** (`revoked_at`): `is_active` es un interruptor, esto es una sentencia.
- La **rotacion tiene ventana de gracia**: si no, el agente deja de poder hablar en el instante en que se acuña el token nuevo, antes de que le llegue.
- **TLS exigido**, con la peticion rechazada **ANTES de mirar el token**, en un middleware aparte: el registro es publico y **entrega el token en claro**, asi que tambien exige TLS.
- El **latido por fin lee el cuerpo**: el agente declara `printers[]` y `capabilities[]`, el servidor los guarda y **avisa** de un destino no cubierto, **sin rechazar el trabajo** (una impresora puede estar apagada en ese momento, y rechazarlo perderia un ticket que si se podia imprimir).

**Y una consecuencia operativa que hay que decir**: **los agentes desplegados hay que volver a registrarlos**. Un hash SHA-256 no se puede convertir a argon2id (falta el texto plano); la migracion invalida los tokens existentes y **no hay vuelta atras**.

**El coste medido**: argon2id con los parametros por defecto de PHP son **~0,85 s por hash y ~0,95 s por verify** en esta maquina. Por eso el hash previo se comprueba **de forma perezosa** (solo si el vigente falla), y los parametros son configurables en `config/print.php`.

**Una decision que hay que confirmar antes de escribir el cliente .NET**: el agente presenta `Authorization: Bearer` + `X-Agent-Id` (el **id de la fila**, como fija el research) y su `instance_id` **en el cuerpo**. Si el .NET prefiriera presentar el `instance_id` en la cabecera, el middleware cambia **antes** de escribirlo.

### F2-10 — El asiento de apertura y el Z sellado (PR #137, `9653452`)

Dos agujeros contables, y los dos son de verdad.

**La apertura NO dejaba asiento.** El tipo `opening_balance` estaba en el catalogo desde la Fase 0 y **nunca se escribio**: el saldo de partida era un dato suelto en `cash_registers`, asi que **la cuenta de efectivo del libro no cuadraba con la caja**. Ahora al abrir se escribe el asiento, en la **misma transaccion**, debitando efectivo y acreditando capital (un asiento que no cuadra no es un asiento), y **el dato sigue siendo el dato**: lo que conto el cajero.

**Y el esperado cambio de origen**: el saldo en curso **ya incluye** la partida, asi que el esperado es **solo el saldo en curso**. Sumarla otra vez contaria el mismo dinero dos veces (partida 100 y un movimiento de 10 -> esperado **110**, no 210). El valor no cambia: cambia **de donde sale**. La partida se sigue enseñando **al lado** del saldo en curso.

**Y el Z ahora existe**: cerrar **sella** el dia (totales, desglose por medio de pago, numero de ventas, correlativos, contado y descuadre) con un **hash** sobre la forma canonica **recalculado desde la fila** (un hash sobre el mismo valor nunca detectaria una alteracion; y `jsonb` no conserva el orden de las claves, por eso la forma canonica se reconstruye con clave fija antes de hashear), escrito en la **misma transaccion** que el cierre: si el snapshot falla, **el cierre falla**. Un dia cerrado **no se recalcula**. Y el Z tiene **historial**: reabrir exige **motivo**, se audita y deja el Z anterior marcado; al volver a cerrar se escribe **otra** fila y la anterior **no se borra nunca**.

**El permiso `cash_day.reopen` lo tiene el CONTADOR, no el cajero**: deshacer un cierre sellado es una supervision, y el que cerro no es quien lo deshace.

### Una decision que hay que confirmar

El asiento de apertura debita efectivo, asi que necesita **contrapartida**, y el plan de cuentas no tenia cuenta de capital. Se anadio **al plan** (`equity` -> `3100000 Capital social`), el **quinto rol**. **Eso significa que una tienda con un plan de cuatro roles deja de cobrar**: el plan completo ahora exige cinco. Es coherente (no se abre caja sin plan, y no hay plan sin cuenta de capital) y el sembrador lo siembra, asi que una instalacion nueva va bien. **Pero es un cambio del contrato del plan, y queda ahi para que lo confirmes.**

### La verificacion, y un bloqueo de entorno

La suite completa **no se pudo correr en local**: el contenedor de PostgreSQL de esta maquina se **wedgeo** (acepta conexiones pero no ejecuta ninguna consulta, y la API de Docker Desktop responde 500). **El CI fue el verificador** de la unidad, sobre una base limpia.

El CI **encontro dos tests que afirmaban el mundo de antes del asiento de apertura** (uno contaba todos los asientos del libro, y el otro cogia la PRIMERA linea de la cuenta de efectivo, que ahora es la de apertura). **Ninguno se relajo**: el asiento de la venta se busca ahora **por su tipo**, y el de apertura **se afirma por su cuenta**, porque es el hecho nuevo que hay que fijar.

Y un detalle que explica el reparto: **con partida cero no se asienta** (el CHECK del esquema no admite lineas a cero en los dos sentidos), asi que el escenario de demostracion, que abre con partida cero, **sigue viendo un solo asiento** (el de la venta) y no fallo.

### Fuera de esta unidad (senalado)

- **Corregir una venta de un dia cerrado exige reabrir el dia.** El flujo de la UI de ventas (pedir el motivo y encadenar la reapertura) **no existe**: es de otra unidad. Esta escrito en el docblock de `CashRegisterService::reopen()` y de `CashDayController::reabrir()`.
- La **auditoria de la reapertura** la escribe el controller con el `AuditWriter`, fuera de la transaccion del dominio, siguiendo la filosofia del repo (*"la auditoria no se traga el cambio"*). Si tiene que ser atomica, va dentro del servicio.
- El **Z guarda los totales y los correlativos**, pero **no el detalle de ventas** (lineas, impuestos por linea): con muchas ventas, el Z no permite reconstruir la memoria de impresion.

### F2-11 — El arqueo con motivo y por denominaciones (PR #139, `bceb586`)

El arqueo estaba **a medias**: hay un desglose por medio de pago, pero el cajero cuenta **billetes y monedas**, y el sistema no tenia ni el **catalogo de denominaciones** ni el conteo: lo unico que podia hacer era **teclear** la cifra. Y un descuadre **no exigia justificacion** (`cash_registers.note` existe desde el principio y **nadie lo leia**). Un descuadre de -3,00 sin explicacion no es un arqueo: es un descuido.

Ahora las denominaciones son **DATO** (un catalogo por tienda, sembrado; **si la moneda no tiene conjunto, no se siembra nada**, porque un catalogo equivocado es peor que uno vacio), el desglose esperado reparte el importe en piezas **de mayor a menor** (asi cuenta un cajero), y el cajero introduce **cuantas** de cada pieza: **el sistema las suma**. Esa es la diferencia de fondo con el legacy: **el cajero cuenta, no teclea**.

**El desglose de mayor a menor NO es siempre el minimo numero de piezas** (el clasico 1-3-4-6 con un 5: para 8, el descendente da 6+1+1 y el minimo es 4+4). Gana el **criterio del cajero**, porque el arqueo tiene que enseñarle la cuenta que va a hacer. Y un importe que **no se puede formar** dice **que denominacion falta**.

**Y un descuadre por encima del umbral NO se cierra sin MOTIVO**, que queda en la caja **y en el Z sellado** (el Z es el hecho). Hay **dos caminos de cierre y solo uno por cierre**: por importe, o por conteo de piezas (el sistema **calcula** el importe y **no** lo acepta aparte, porque son dos verdades incompatibles).

### El punto pendiente de la unidad

**El umbral NO es configurable por tienda.** `store_settings` (el esquema de la Fase 0) tiene 16 columnas —`timezone`, `base_color`, `char_per_line`…— y **ninguna** donde encaje un umbral de caja; anadirla cambiaria el esquema de la Fase 0. Queda **global** en `config/cash.php` (`difference_reason_threshold`, defecto `0.0100`), con la lectura ya preparada para resolver por tienda cuando el esquema lo admita.

### F2-12 — El Z imprimible (PR #141, `7a70676`)

El Z existia y estaba **sellado**, pero **solo se veia en la pantalla**. Un POS **imprime** su Z: es el documento que el cajero entrega al turno, al dueno o al contador.

El papel lleva el contenido **EXACTO** del Z sellado, **nunca un recalculo**: un test **muta** las ventas y los asientos de efectivo despues de sellar y comprueba que el papel **sigue diciendo** 158.00 / 159.00 / 58.00. Y un Z cuya **firma no cuadra no se imprime** (409): es una fila tocada, y ponerla en circulacion es el defecto que la unidad existe para evitar.

**Y cabe.** Como el renderer **falla** si una linea no cabe (un fallo es correcto; un Z recortado en silencio es un Z falso), el Z **se adapta al ancho**: dos columnas en vez de muchas, la columna de datos medida con el dato mas largo, las etiquetas que no caben **envueltas** y nunca recortadas, las denominaciones en tres formas (alineada, compacta, a dos lineas) y el **hash partido y al final** (es lo que se comprueba). Por debajo de **20 caracteres** no hay un Z legible, y el sistema lo dice en vez de componer uno roto.

**Un Z NO es un comprobante, y lo dice el esquema**: `print_jobs.document_kind` con un CHECK que un trabajo de Z **siempre** apunta a su Z y uno de comprobante **nunca**. Y **no se reimprime como un comprobante**: se reimprime desde la pantalla del dia **con MOTIVO** (la primera impresion no lo pide; desde la segunda es obligatorio), porque el Z es el documento del cierre y alguien tiene que poder decir por que salio otra vez. La auditoria guarda el motivo, el enlace al Z y el trabajo que reimprime.

### Dos pendientes y una decision mia

- **Solo se imprime el Z del dia de negocio ACTUAL**: imprimir el de ayer (para el contador) pediria un `?date=YYYY-MM-DD`.
- **El CSS termico esta duplicado** entre la vista del Z y la del comprobante fiscal. Se dejo **aislado a proposito** (no tocar la vista fiscal); un partial compartido es la mejora pendiente.
- **Decision mia**: un Z cuya firma no cuadra **no se imprime**. Si prefieres que salga **con un aviso**, son tres lineas.

### F2-13b — Las decisiones de configuracion por tienda (PR #143, `f8f83c1`)

Cuatro decisiones del mantenedor, aplicadas en una unidad.

**El umbral del descuadre es DE LA TIENDA.** Era global: una tienda con dos mil ventas al dia no deberia justificar cada centimo de diferencia, y una tienda de barrio si. Dos columnas en `store_settings` (nullable: `null` = se usa el global de `config/cash.php`) y **editables**, porque **una columna que nadie puede cambiar son datos que nadie posee**: hay ya pantalla de configuracion de la tienda.

**La cuenta de capital es OPCIONAL.** El plan completo exigia **cinco** roles y una tienda con un plan de cuatro **dejaba de cobrar**. Ahora el plan completo vuelve a ser de **cuatro** y el capital solo hace falta al **abrir con partida distinta de cero** (una partida cero no se asienta, y no necesita contrapartida). **Ninguna tienda deja de cobrar.**

**El puerto de la impresora de red es el que tenga.** El CHECK exigia el 9100 exacto (el estandar ESC/POS de facto, que no es una ley): hay impresoras en el 9105, el 515 (LPD) o el 631 (IPP), y **un POS que no puede configurar su impresora es un POS que se queda sin ticket**. El CHECK y la regla del dominio admiten ahora **cualquier puerto de 1 a 65535**, y el **USB directo y `file://` siguen rechazandose**.

**Y el consumidor final se identifica por encima del umbral de la tienda.** El art. 8.6 pide el documento de identidad de la persona natural sin factura, y el mostrador **no lo pedia**: una venta sin cliente salia con el consumidor final y **sin identificativo**. Ahora la tienda declara el umbral y la venta sin cliente que lo supera **no se cobra sin el documento**. El documento **declara su propio tipo** (cedula o pasaporte): deducirlo del formato seria adivinar. Y llega al comprobante fiscal como el identificativo del receptor.

### La quinta decision, que NO es codigo: el corte con el legacy

**Decidido (2026-11-22): el historico NO se migra.** El v2 arranca en cero, con sus **saldos de apertura certificados** (que es lo que pide B1: los firma una persona con `certified_at` y `certified_by`), y el historico del legacy **se consulta en el legacy** cuando haga falta. Es lo que significa la decision del 2026-11-06 (*"datos limpios en la base nueva"*), y es lo mas barato y lo mas honesto.

**Lo que hay que comunicar al cliente**: a partir de la fecha de corte, **el historico esta en el sistema viejo**. Y el contador no debe mezclar bases: o pregunta al v2 (que solo tiene lo nuevo) o al legacy (que solo tiene lo viejo).

**Y por que es la unica decision CON FECHA**: cada semana que pasa, el historico se queda mas solo en la base vieja, y la fecha de corte se acerca sin que nadie lo decida.

### F2-13 — La auditoria de negocio (PR #145, `a0dc261`)

`audit_logs` existia desde la Fase 0, pero no servia para nada: **un solo escritor** audita **una** de las 40+ acciones (con el `ip_address` en `null`), **no es append-only** y no hay forma de consultarla.

**El escritor ya no depende de la peticion.** `record()` recibe DATOS (actor, tienda, IP) y `recordFor()` los saca de la peticion. Una venta se escribe **desde el dominio**, donde no hay HTTP, y por eso `record()` existe como metodo aparte: una venta que no queda auditada es una venta que nadie puede defender despues.

**La auditoria NO se traga el cambio.** Si la escritura falla, el cambio ya esta hecho, la peticion **sigue** y el hueco queda **reportado**. Deshacer una venta porque no se pudo anotar es peor que la venta sin anotar: el hueco se ve, y por eso el escritor **devuelve si pudo escribir** en vez de lanzar.

**`audit_logs` es append-only** (trigger, como `fiscal_document_events` desde M22): lo anotado no se edita ni se borra. Una prueba que se puede rehacer a posteriori no prueba nada.

**Y la retencion tiene SU PUERTA.** Un trigger que bloquea el borrado y una tabla que crece para siempre son incompatibles: el comando `ops:audit-purge` pone la marca de sesion `app.audit_purge = 'on'` y solo asi puede purgar. La marca es de sesion, se va sola con la transaccion, y **nadie mas puede borrar** ni por error ni por descuido.

**La retencion nunca es una sorpresa:** sin `--dias` no borra nada, sin `--force` **simula** (cuenta lo que borraria y no borra), y por debajo de **365 dias se niega**, con o sin `--force`. Eso no es una confirmacion, es una **politica**: la auditoria de un ano tiene que poder revisarse.

**La pantalla** `/contabilidad/auditoria` (permiso `audit.read`, en el catalogo y en el rol del contador) filtra por **accion, entidad, persona y fecha**, y **no tiene edicion ni borrado**: solo se consulta. Y las entradas **sin usuario** (una accion del sistema) **no desaparecen**: el `leftJoin` las deja, y un `join` las borraria de la vista, que es peor que no auditarlas.

**Las escrituras que mas se disputan quedan anotadas:** la **venta**, la **apertura**, el **cierre**, el **cobro a un cliente**, y la administracion (usuarios, roles, impresoras, destinos y agentes de impresion).

### El defecto que casi se cuela

El script que adapto las llamadas al escritor nuevo **quito el `$request`** de 13 llamadas y **duplico** el argumento en 2 (`CashDayController`). Sin la `$request`, las rutas de administracion fallaban con un argumento de menos. Se restauraron una a una y se verifico que las **15** pasan exactamente un `$request` y el `store_id` en su sitio.

Es el fallo que hacen los scripts de busqueda y reemplazo: cambian el texto y no verifican que la llamada **siga significando lo mismo**. Un cambio de firma no se propaga con un `sed`: se propaga mirando, una llamada por una, que la llamada nueva significa lo que significaba la vieja.
### F2-14 — Los backups y el scheduler (PR #147, `7c1eabe`)

No habia **nada**: cero coincidencias de `backup` en `app/`, `config/` y `database/`, y `bootstrap/app.php` no declaraba `withSchedule`. El **barrido de leases** ya estaba escrito desde la F2-08 y **nadie lo ejecutaba nunca**: un agente que moria con un trabajo en las manos dejaba el comprobante sin imprimir **para siempre**.

**El backup se VERIFICA y se RESTAURA DE VERDAD.** Un fichero que `pg_restore --list` no puede leer no es un backup, y **se borra**: un backup roto en la carpeta ocupa el sitio del bueno. Y la prueba **restaura de verdad** sobre una base **PROPIA** (restaurar pisa, y pisar la base de la suite dejaria a los demas tests sin base) y comprueba que los datos **vuelven**.

**El mismo codigo habla los dos idiomas**: `pg_dump` en el PATH (el servidor y la CI) o `docker exec` dentro del contenedor (un desarrollo con la base en Docker, donde el host no tiene ni `pg_dump`). Un backup que solo funciona en una maquina no existe el dia de la recuperacion, que es el unico dia en que importa.

**`ops:restore` exige `--force`**: restaurar pisa la base, y sin el flag no se hace **nada**. Y un backup ilegible **no se restaura**: restaurar uno roto deja la base **vacia**, que es peor que no restaurar, porque una base vacia parece un fallo de PostgreSQL y no de un restore.

**La retencion tiene un suelo de 7 dias**: por debajo, la purga no borra nada. Un backup es la ultima linea de defensa, y si el reloj va mal el primero que se lleva por delante es el unico que hay.

**El plan esta en una clase** (`PosSchedule`), no en un closure de `bootstrap/app.php`: el planificador de Laravel llena los eventos en `Artisan::starting()`, es decir, **cuando arranca la consola**, asi que un test que lo mira en caliente depende de si otro test arranco la consola antes. Un test que depende del orden **no es un test**. Con el plan en una clase, el test monta **el mismo** plan y, ademas, el plan **real** se comprueba en un **proceso aparte** (lo que ve el cron).

**Lo que se programa**: el barrido de leases **cada minuto**, el **backup cada noche a las 02:00** y la **purga de la auditoria cada noche a las 03:00**, las tres con `withoutOverlapping()`.

### Lo que el CI catch y esta maquina no podia

El camino `pg_dump` (el de produccion) **nunca se ejercita en esta maquina**, porque aqui no hay `pg_dump` y se va por Docker. El CI lo probo y encontro **dos** fallos que solo existen en ese camino: el closure que ejecuta `pg_restore` **no capturaba** `$database` ni `$fichero`, y el codigo de salida se asignaba **dentro** del closure (fuera solo habia `null`, que no es `0`: un restore correcto parecia fallido).

**La leccion**: una maquina que solo ejercita UNO de los dos caminos no sabe que el otro existe. El CI no es un tramite: es **la otra mitad de la cobertura**. Y el camino Docker ahora **hereda `PGPASSWORD`** del entorno (`docker exec -e PGPASSWORD`, sin valor), porque un servidor con `scram-sha-256` no acepta un `pg_restore` sin credencial, y la contrasena no se escribe en la linea de ordenes.

### Decision mia

El **reintento automatico de los trabajos FALLIDOS no se programa**. Un fallo de impresion no distingue "no salio" de "salio a medias", y un reintento automatico puede **duplicar un ticket**. El reintento lo pide una persona (`DispatchPrintJob`), que es quien sabe si el ticket salio.
### F3-01 — Las series, los perfiles y los proveedores fiscales en la UI (PR #151)

Las series, los perfiles y los proveedores fiscales existian **solo como seeders**: no habia ninguna pantalla ni endpoint para crearlos, y `PosContext` resolvia la serie de las filas sembradas. **Un cliente nuevo no podia tener una serie creada sin tocar la base de datos a mano**, y eso es lo primero que pide cualquiera que instala un POS.

Tres pantallas (`/fiscal/series`, `/fiscal/perfiles`, `/fiscal/proveedores`) y sus endpoints, con el **permiso declarado junto a la ruta**. Y **sin borrado**: la numeracion no se borra nunca, una serie se apaga cerrando su vigencia y un canal con su interruptor.

**Lo que se edita y lo que no**, que es el fondo de la unidad: la **identidad de la numeracion** (perfil, tienda, papel, autoridad, prefijo, rango) y el `next_number` **no se editan nunca** — el correlativo lo mueve el dominio con `UPDATE ... RETURNING`; un **regimen se declara una vez** (cerrarlo no es editarlo: se declara el otro y el resolvedor elige el de vigencia mas reciente); y el **canal de un proveedor no se cambia** (decide como se emite y quien asigna el control). Y el **secreto nunca es un campo**: solo el prefijo de la variable de entorno.

Tres permisos planos y del modulo `fiscal` (`fiscal.read`, `fiscal.create`, `fiscal.update`),following el precedente de la impresion: un area de administracion con varias pantallas es un modulo, no un permiso por pantalla. El **contador lee** (supervisa que numeracion declara cada tienda); el **cajero no tiene ninguno** (un cajero cobra, no declara numeracion).

**Suite**: 770 tests / 11 273 assertions, en verde. 25 tests nuevos, tres de ellos **pineando los conjuntos cerrados contra el esquema y contra lo que el dominio de verdad resuelve** (los papeles y las autoridades contra las CHECK de PostgreSQL, los canales contra el resolutor), para que un enum espejo no se aparte del esquema en silencio.

### Las dos deudas que deja

- **La unicidad de la serie la comprueba la aplicacion, no la base**: dos POST simultaneos con el mismo papel pueden crear dos series y el resolvedor se queda con la primera. El indice UNIQUE sobre `(store_id, fiscal_profile_id, series_role)` es el arreglo.
- **`fiscal_series.provider_id` se puede editar y NADIE lo lee**: el dominio resuelve la imprenta por `fiscal_profile_environments.provider_id`. Un campo editable que no cambia nada es una trampa: tiene que dejar de editarse o el dominio tiene que empezar a leerlo.
### F3-02 — La cola de impresion dice la verdad sobre el papel (PR #153)

Cuatro huecos, y uno de ellos era **doble**: la revocacion del agente **no tenia ningun test** y **la UI no la llamaba nunca**. Existia por API desde la F2-09 y el agente solo aparecia como una lista de lectura dentro de la pantalla de destinos.

**La pantalla del agente** (`/impresion/agentes`) con el listado y con revocar y levantar, y un dialogo que dice que la revocacion es **definitiva** y que levantarla **no** devuelve el token. Y el listado **deja de estar duplicado**: vive en `PrintAgentDirectory` y lo consumen las dos pantallas, asi que el desajuste de inventario se avisa igual en las dos.

**El POS ensena el estado del papel**: "encolado" / "no encolado" (en rojo), el numero de trabajo y, cuando no se pudo encolar, el **motivo traducido** y el mensaje del servidor. **Sin polling ni websocket**: el enlace va a la cola, que ya existia. Y el motivo es un **codigo cerrado del dominio** (`PrintQueueOutcome::motivos()`), con un test que comprueba que la caja traduce **todos** los motivos: un motivo nuevo del dominio no puede aparecer crudo.

**El Z ensena el estado de sus trabajos**, no solo cuantas veces se imprimio. Y `CashDayController` **solo gana un dato**: la partida, el saldo en curso, el esperado y el contado quedan intactos, y hay un test que lo comprueba.

**El latido cuenta lo que el agente puede tomar**, y el numero sale de la **misma consulta que el reclamo**: los dos caminos no pueden separarse, porque si divergen el agente espera trabajo que no va a llegar o toma trabajo que no le dijeron. En el caso concreto del test (tres trabajos en cola en una tienda: uno a `lan_agent`, uno a `browser` y uno a `server_socket`, mas uno impreso y otro de otra tienda): `pending_jobs` **era 3 y ahora es 1**, que es lo que el long poll le da de verdad.

**Sin permisos nuevos** (el catalogo es cerrado y esta unidad no introduce ninguna accion nueva) y **sin tocar la matriz de roles**: el cajero y el contador siguen sin `printing.read`.

**Una correccion a la premisa del encargo**: el reclamo **no** filtra por el inventario del agente, y **es a proposito** (una impresora apagada es un aviso, no un rechazo: rechazarlo seria perder un ticket imprimible). Por eso el numero honesto es "encolados de destinos `lan_agent`" y el desajuste se sigue avisando en `warnings`.

**Suite**: 782 tests / 11 438 assertions, en verde (+12 tests, +165 assertions).

### Las tres deudas que deja

- **El cajero ve QUE el papel no salio y POR QUE, pero no ve el estado real de su ticket**: la cola es de `printing.read` y el cajero no lo tiene. Decision de negocio pendiente.
- **`print_jobs` no tiene FK a la venta**: el estado *duradero* del ticket no se puede enseñar en la ficha de la venta. Es una migracion.
- **Levantar una revocacion invalida el token anterior**: el agente tiene que volver a registrarse. El dialogo lo dice, pero quien lo quite deja de avisar.
### F3-03 — Se puede anular una venta, y el cajero ve sus tickets (PR #155)

No habia **ninguna** via para anular una venta: `SalesController` esta declarado de **SOLO LECTURA** y no habia ruta ni metodo. Y el dominio que faltaba estaba **escrito y probado, pero huerfano**: `FiscalIssuanceService::void()` y `DerivedDocumentService` **solo los invocaban los tests**.

**Una unidad atomica**: `POST /ventas/{sale}/anulacion` con `sales.void` y motivo obligatorio. Comprobante anulado, nota emitida, venta en `cancelled` y libro del cliente compensado, **todo en una transaccion**, y la nota **numerada dentro**: un fallo **no quema numeros**.

**Una venta con comprobante EMITIDO no se "desemite"**: se anula con una **nota de credito**, documento derivado con su correlativo en la **misma serie**, que referencia el original. Una venta **sin** comprobante emitido se anula **sin nota**: no habia nada que anular ante la autoridad.

**El libro del cliente conserva UNA regla**: la venta suma por el total, el cobro resta por lo aplicado, y la nota **resta por el total de la venta**. Con una venta de 58 y un cliente que paga 30: +58, −30, −58 → saldo **−30** (credit a favor) y deuda 0. El saldo a favor **ya estaba soportado** (`balance()` es la suma con signo, `due()` es `max(0, saldo)` y el docblock lo dice literal): lo que faltaba era el **metodo**, no la regla.

**El stock NO se repone** y la pantalla lo dice dos veces (en el dialogo y en la tarjeta): la mercaderia se queda fuera y el dinero se queda en el cajon. Y **la caja del dia no se toca**: una venta anulada sigue siendo caja.

**Y el cajero ve sus tickets.** Veia *que* el papel no salio y *por que*, y nunca veia si salio: la cola es de `printing.read`, que el cajero no tiene. Ahora hay `/impresion/mis-trabajos`, filtrado **en la base** por la tienda de la sesion y por el creador (mas los trabajos sin actor, que son del sistema), con un permiso **nuevo** `printing.own`: `printing.read` abre la cola de toda la tienda y comparte el modulo con la **configuracion** de impresion, y ese es el permiso de quien **administra** la tienda.

### El hallazgo que quito un boton

**No hay boton de reimprimir ni de reintentar**, porque **el dato NO distingue "no salio" de "salio y el reporte fallo"**: `markFailed()` acepta los dos origenes y deja la **misma fila** (el origen se borra), el controlador del agente **promueve a `printing` antes de fallar** (destruye el unico rastro) y `markPrinting` ocurre **ANTES** de escribir los bytes. Si `markPrinted()` falla **despues** de escribir, el `catch` marca el trabajo `failed` **con el papel ya fuera**. Un test construye los dos casos y **afirma que las dos filas son identicas**. Un boton que puede duplicar un ticket es peor que un boton que no existe.

**Suite**: 810 tests / 11 677 assertions, en verde.

### Lo que esta unidad deja a medias, y con nombre

- **El asiento de reversa NO se escribe**, y la razon es el **plan de cuentas**: no hay pasivo para el credito a favor. **Mientras tanto el libro del cliente y el libro contable DIFIEREN.** El tipo `refund` ya existe: falta la cuenta.
- **Dos decisiones de negocio sin tomar**: si anular una venta de un dia cerrado exige reabrirlo, y si el cajero puede anular su propia venta o solo el contador.
- El comprobante imprimible de la nota de credito (el papel diria "Factura") es un hueco del **dominio fiscal**.
- La **matriz de roles se aplica**, no se anade: el seeder borra lo que no esta en la matriz, asi que `printing.own` hay que mantenerlo en los dos sitios.
### F3-03 (ampliacion) — El cajero pide la anulacion, y un dia cerrado se reabre (PR #157)

Las dos decisiones del mantenedor sobre la anulacion, como unidad aparte.

**El cajero PIDE.** No anula: registra una solicitud con su motivo, la venta queda con una solicitud **pendiente**, y quien **puede** anular (el contador, con `sales.void`) ve la cola y anula con el endpoint **que ya existia**. **No hay estado "aprobada"**: la solicitud esta pendiente o esta hecha, y una solicitud que no se atiende espera.

La solicitud vive en **tres columnas de `sales`** (`void_requested_at`, `void_request_reason`, `void_requested_by`), en **una migracion aditiva y reversible**. No una tabla propia: una venta tiene **una** solicitud, sus tres datos son **de esa venta**, y una tabla aparte seria una segunda fuente de verdad sobre la misma venta.

El permiso es **nuevo** (`sales.void_request`) porque no hay nada que reusar: `sales.update` no existe en el catalogo, `sales.fiscal_retry` es el reintento de una emision fallida (no cambia el estado legal ni deja una peticion viva) y `cash_day.reopen` es del contador y del dia de caja.

**Un dia cerrado se reabre.** La comprobacion se **pregunta al dominio**: `CashRegisterService::statusFor()` resuelve la caja por su clave natural y devuelve `open`/`closed`/`null`, y la fecha es el `sale_date` **de la venta**, no el de hoy. **`CashDayController` no se toco.** Y el fallo ocurre **antes de la transaccion**: no hay venta anulada a medias, ni nota, ni evento fiscal, ni auditoria de una anulacion que no ocurrio, y el Z sellado sigue sellado.

⚠️ **Y la solicitud SI se puede registrar para una venta de un dia cerrado**: la guarda es de la anulacion, no de la peticion. La solicitud espera a que el dia se reabra.

**El motivo de la solicitud es el motivo de la anulacion**: lo que escribio el cajero es lo que dice la nota de credito, y si el contador discrepa, su texto queda en la auditoria (`voided_by_reason`). Un motivo que un supervisor puede reescribir no es un motivo.

**Suite**: 828 tests / 11 848 assertions, en verde.

### Lo que esta ampliacion deja abierto

- ⚠️ **La lectura de ventas no filtra por tienda (preexistente)**: `/ventas` y `/ventas/{id}` devuelven ventas de cualquier tienda. Es el **unico agujero de multitienda que queda abierto** y es una unidad propia.
- **Una solicitud no se puede rechazar ni cancelar**, y tampoco caduca: si el contador no esta de acuerdo, la solicitud se queda pendiente para siempre.
- El motivo del cajero no se puede reescribir (el del contador solo queda en la auditoria).
- El reorden 404/422 de la anulacion es un cambio de contrato observable.
### F3-03 (ampliacion II) — La solicitud se puede rechazar y cancelar, y el historial se conserva (PR #160)

Una solicitud de anulacion **no se podia rechazar ni cancelar, y no caducaba**: si el contador no estaba de acuerdo, se quedaba pendiente para siempre. Y el cajero no podia retirar la suya.

**Rechazar** (con `sales.void`, motivo obligatorio) · **cancelar la propia** (con `sales.void_request`, y **solo la propia**: el permiso abre la puerta, la fila dice de quien es) · **volver a pedir** tras un rechazo, con el motivo nuevo y **el historial conservado**.

**La solicitud pasa a una TABLA propia** (`sale_void_requests`, una fila por solicitud) y **las tres columnas de `sales` desaparecen**: con columnas solo cabia una peticion, y una venta con una rechazada y otra nueva es legal. La migracion copia las filas, **borra las columnas** (dejarlas seria una segunda fuente de verdad) y es **reversible**.

**El esquema prohibe los estados imposibles**: CHECKs (nunca dos decisiones a la vez, motivo no vacio) y un indice unico parcial (una peticion pendiente por venta), con la violacion traducida a un **422** y no a un 500. Y **"hecha" NO es un estado de la peticion**: es `sales.status`. Dos fuentes de verdad sobre el mismo hecho es como un sistema empieza a mentir.

**Lo que ve el cajero al rechazarsele**: el motivo de su peticion (el rechazo no la reescribe), el motivo del rechazo, quien lo rechazo, cuando, y que **la venta sigue en pie**. Debajo, el historial.

### La bomba de relojería que esta unidad destapo

La suite fallaba **entre las 00:00 y las 04:00 UTC**: los fixtures usaban la fecha de la **aplicacion** (UTC) donde debian usar la **fecha de negocio de la tienda** (`America/Caracas`, el dia anterior). **Produccion lo hacia bien**; los fixtures mentian. Y lo peor: la guarda del dia cerrado comparaba dos dias distintos, asi que el test pasaba **por el motivo equivocado** cuando las fechas coincidian.

**`main` estaba rojo** desde el merge del PR #157 (su CI corrio a las 21:00 UTC). El arreglo: los fixtures **resuelven la fecha por el dominio** y **el fixture resuelve la fecha, no el test**, para que un test ya no pueda nombrar la fecha equivocada.

**Y el testigo**: `test_la_fecha_de_negocio_es_la_de_la_tienda_y_no_la_del_servidor` **congela el reloj** y **mueve la zona del servidor a `Pacific/Kiritimati`**, porque mover solo la zona no basta (dos offsets distintos siempre coinciden en la fecha durante una parte del dia, y el test seria una loteria).

**Suite**: 851 tests / 12 098 assertions, en verde (antes: 844 y 3 fallando).
### La fuga de multitienda en la lectura de ventas (PR #162, issue #158)

`SalesController::index()` y `SalesController::show()` **no filtraban por tienda**: devolvian ventas de **cualquier** tienda. Un cajero de la tienda 1 abria la ficha de una venta de la tienda 2 y **la leia** (cliente, importes, pago, estado fiscal). Las escrituras si lo guardaban (`StoreAccess`), asi que era un agujero **de solo lectura**, y la propiedad `sale.void_request` lo heredaba.

**EL FILTRO NO ESTA EN LA PANTALLA, ESTA EN LA TABLA.** Un **scope global de Eloquent** sobre `Sale` (`app/Support/Pos/StoreScope.php`) aplica `whereIn(store_id, scopeIds())` a **toda** consulta: `SalesController` no lleva **ni un `where` de tienda**, asi que no hay nada que una pantalla futura pueda olvidar, y un `Sale::find()` de otra tienda **no puede** saltarselo por descuido. De regalo, **la lista y la ficha quedan con el MISMO criterio por construccion** (y la ficha ajena es un **404**, no un 403, que le confirmaria al cajero que la venta existe).

**El criterio es UNO**: `PosContext::scopeIds()`, el **ambito del ROL**, el mismo que ya usaban la caja, la cola de impresion, el POS y la cola de solicitudes. **No se toco**, porque ya resuelve el superusuario y el contador sin ambito (su rol no tiene filas en `role_store_scopes`) y tocarlo habria movido tambien la caja y el POS.

**Cinco tests de COMPORTAMIENTO, no un grep del codigo**: la lista no enseña las ventas de otra tienda; la ficha de otra tienda no existe; **el scope no deja leerla con `Sale::query()->find()`**; un rol sin ambito ve todas; el superusuario ve todas. Los tres primeros **fallaron antes** (la lista traia 2 ventas en vez de 1, la ficha ajena respondia 200, y el modelo la encontraba).

**Suite**: 856 tests / 12 163 assertions, en verde.

### Los hallazgos que esta unidad destapo

- ⚠️ **El ambito del rol superusuario se puede acotar** (`RoleAdministrationController::updateStores()` no lo excluye, si lo hace `updatePermissions()`), y `scopeIds()` lo recortaria a **todos** los consumidores, no solo a la lectura de ventas.
- **La lectura es mas ancha que la escritura**: una tienda en el ambito del rol pero sin vinculo `user_stores` es legible pero no escribible. Consecuencia del criterio impuesto, y **reduce** la exposicion.
- **El scope solo protege `Sale`**: `StoreScope` es generico (`store_id`), asi que adoptarlo en las demas tablas por tienda es **una linea por modelo**.
### F3-07 — Los gastos, los ingresos y la banca escriben su asiento (PR #165)

De los **siete** tipos de asiento, solo se escribian **tres** (`sale`, `sale_payment`, `opening_balance`). Los **cuatro que nunca se escribian** son `expense`, `bank_movement`, `refund` y `adjustment`: por eso los reportes de "ingresos y gastos" darian ceros.

**EL ROL `liability`.** El plan de cuentas tenia cinco roles y **ningun pasivo**, y esa era la razon de que F3-03 no pudiera escribir la reversa: el credito a favor del cliente no tenia cuenta y **los dos libros se contradecian**. Ahora el rol existe (opcional, como `equity`: su ausencia no impide cobrar) y la demostracion lo declara en `2100000`.

**LA REVERSA DE UNA VENTA ANULADA ES EL ESPEJO DEL ASIENTO DE LA VENTA CON EL EFECTIVO SUSTITUIDO POR EL PASIVO**: se anula el ingreso y el impuesto y se cancela la cartera, y la linea del efectivo **no revierte** — la sustituye el pasivo, por lo que el cliente entrego. **La caja del dia no cambia**, el Z sellado no cambia, y **los dos libros ahora dicen lo mismo**: el cliente tiene un credito de 30 (pago 30 de 58) y la tienda le debe exactamente 30.

**LA CAJA DEL DIA NO ES UNA CONVENCION QUE EL CODIGO RECUERDA: ES LA CUENTA.** Un gasto en efectivo acredita la cuenta con rol `cash` y el saldo en curso baja exactamente lo gastado; un gasto pagado **desde el banco** acredita la cuenta bancaria y **la caja no se mueve** (el dinero nunca estuvo en el cajon); un traspaso entre dos bancos tampoco, y el que toca la caja si. **La logica de `CashDay` no se toco.** Y un gasto en efectivo de un dia **sin caja abierta** no se registra.

**Las cuatro cuentas**: el gasto se carga en la cuenta de su categoria contra la que **lo financia**; el movimiento bancario es cuenta que recibe contra cuenta que cede; la **anulacion es el espejo** del asiento original (mismas lineas, debe y haber cambiados), asi que es exacta aunque la categoria cambie despues; y la reversa es el espejo de la venta con el efectivo hacia el pasivo.

**`expenses` es la FUENTE DE VERDAD del gasto** (el asiento es la consecuencia) y un gasto anulado **se marca, no se borra**. Los ingresos viven en una tabla propia, simetrica.

**Permisos**: 8 slugs (`expense.*`, `income.*`, `banking.*`). El **cajero registra** (el gasto que paga, el ingreso que entra, el deposito que lleva al banco) y el **contador anula**: la misma regla que ya existe con las ventas, *quien lo hizo el cajero no es quien lo deshace*.

**Suite**: 900 tests / 12 541 assertions, en verde.

### Lo que queda abierto, con nombre

- ⚠️ **El ingreso comparte tipo con el traspaso**: **F3-08 tiene que separar por cuenta o por `reference_type`**, no por tipo.
- La ficha de la venta no enseña la reversa (F3-08 o una unidad de la ficha).
- No hay cuentas de demostracion separadas para "credito a favor" y "deuda a proveedor".
### F3-08 — El motor de reportes (PR #167)

Diez reportes: ventas por periodo, por producto y por cajero · IVA por alicuota · PyG · libro de caja · aging de clientes · inventario valorado · arqueo · Z por periodo · exportacion.

**EL MOTOR ES UNA CAPA DE SOLO LECTURA** (`app/Domain/Reports/`), verificado con un grep de escrituras: **cero**.

**CADA REPORTE DICE DE DONDE SALE SU DATO**, porque dos de ellos parecen lo mismo y **no lo son**:
- **Ventas por periodo** (de `sales`) y **Z por periodo** (de `cash_closes`) **no son lo mismo**: las ventas son **hechos vivos** (corregir una venta cambia el reporte) y el Z es un **hecho sellado** (corregir una venta **no** cambia el Z de ayer, y el arqueo avisa si alguien lo toco);
- **IVA por alicuota** (de los **documentos**) y **PyG** (del **libro**) **no son lo mismo**: el IVA va al impuesto por pagar (pasivo) y **no es un ingreso**.

**El IVA sale de los documentos, nunca de las ventas.** Y las ventas sin comprobante **no se escapan ni se inventan**: el reporte fiscal trae su propio bloque `without_document` con **cuantas** son y **cuanto** valen; cuentan en el reporte de ventas y **no** en el fiscal, y el hueco se dice en voz alta.

**Los ingresos se separan POR CUENTA, nunca por `entry_type`**: el ingreso comparte `bank_movement` con el traspaso, y lo unico que los distingue es la contrapartida.

**La exportacion no anade dependencias**: el **CSV se escribe a mano** (RFC 4180) y el **"PDF" es imprimir desde el navegador** (el mecanismo del Z y el comprobante, sin duplicar diez tablas en un blade). El escritor **neutraliza la inyeccion de formula** (`=`, `+`, `-`, `@`) con un apostrofo, mirando el primer caracter no blanco; y los **importes NO se neutralizan**, porque son decimales validados y neutralizar un importe negativo lo volveria texto y el reporte dejaria de poderse sumar en la hoja.

**El ambito es UN criterio** (`scopeIds()`, el ambito del rol): las ventas se leen por el modelo, que ya lleva su alcance global, y el resto aplica el mismo criterio — dos filtros del mismo criterio son dos filtros que se pueden desincronizar. Y **los totales se calculan en memoria desde las filas**, asi que el agregado y las filas cuentan lo mismo **por construccion**.

**Permiso nuevo `report.export`**, aparte de `report.read`: leer un reporte es mirar una pantalla, exportarlo es **sacar los datos**, y el fichero se queda en el equipo de quien lo pide. Va al contador; el cajero no recibe ni `report.read` ni `report.export` (el mostrador cobra, no lleva la contabilidad).

**Suite**: 938 tests / 12 832 assertions, en verde.

### Lo que queda abierto, con nombre

- ⚠️ **Monedas mezcladas si el ambito cruza paises**: los totales suman y la moneda que se ensena es la de la **tienda activa**. Hoy el v2 es Venezuela-default, asi que no pasa, pero es una **suposicion, no una garantia**.
- **Sin paginacion** (a proposito: un agregado sobre una pagina no contaria lo mismo que las filas), asi que el payload puede dispararse con una cartera grande y el CSV se materializa entero en memoria.
- **Los tramos del aging no existen** (no hay regla escrita ni aqui ni en el legacy): el reporte da la antiguedad en dias y las cargas abiertas una a una.
- **El invento valorado es una foto** (no hay historico de valoraciones) y **las tres columnas comparativas del legacy no estan** (anclarlas a "ahora" seria mentir sobre el periodo pedido).
### El ambito de un rol de alcance global es un dato (PR #169, issue #163)

`RoleAdministrationController::updateStores()` **no excludia a los roles de alcance global**. Su hermano `updatePermissions()` si lo exclulia. Y eso importa mas de lo que parece: **`scopeIds()` es el criterio de ambito del rol y lo consumen TODOS** (la caja, el POS, la cola de impresion, la cola de tickets del cajero y el scope global de `Sale`), asi que **acotar el superusuario acotaba el sistema entero**.

**LA LISTA VIVE EN EL SEEDER, COMO CODIGO**: `PermissionSeeder::ROLES_DE_ALCANCE_GLOBAL` declara los dos (el superusuario y el contador: el catalogo sembrado dice que ninguno tiene ambito) y `esDeAlcanceGlobal()` consulta **ademas** el slug configurado de la instalacion (`auth.superuser_role_slug`), que puede ser otro, asi que una instalacion que renombre el superusuario sigue protegida. ⚠️ **Y el seeder es CODIGO, y el codigo no se edita en caliente**: nadie puede recortar la lista desde la aplicacion, asi que **la proteccion es por construccion**. Con un permiso o una tabla, quien tuviera `role.update` podria cambiarla y el recorte volveria.

`updateStores()` **copia el patron que ya existia**: no anade filas, **limpia** las que el rol tuviera (el mismo reset que usa `updatePermissions()`), audita la limpieza y responde **422 con el motivo**. Un rol **normal** se acota igual que antes.

**Y EL SEEDER TAMBIEN LIMPIA**: sin eso, un rol global con filas (el dano que dejo el agujero) seguiria recortado hasta que alguien abriera su pantalla — **el endpoint no es la unica via de escritura**.

**Suite**: 942 tests / 12 857 assertions, en verde.
### El rol `liability` es obligatorio (PR #171)

El plan **ya tenia** un pasivo obligatorio (`tax_payable`, el impuesto por pagar) y la cuenta del credito a favor (`2100000`) esta en el catalogo de la tienda sembrada. Y el argumento que mas pesa es **negativo**: **sin pasivo, una tienda COBRA PERFECTAMENTE pero NO PUEDE DESHACER una venta cobrada por error**, y eso es peor que no poder cobrar: el cajero se queda bloqueado con un error que nadie puede corregir.

**"OBLIGATORIO" SIGNIFICA "EL PLAN COMPLETO LO DECLARA", NO "SIN EL ROL LA TIENDA NO COBRA"**: por eso los dos conjuntos estan separados (`obligatorios()` = cinco, `delCobro()` = cuatro) y el camino del cobro sigue exigiendo solo los cuatro. **La F2-13b ("ninguna tienda deja de cobrar") esta intacta**, y un test lo dice en voz alta: una tienda sin cuenta de pasivo **sigue cobrando**.

**LA REVERSA NECESITA EL PASIVO CUANDO EL CLIENTE ENTREGO DINERO**, y la regla sale del **asiento**, no del medio de pago (la reversa sustituye la linea de efectivo). Pagada entera (58) **si**; pagada a medias (30 de 58) **si**, por los 30; **a credito (nada cobrado) NO** (su debe esta en la `receivable`, que es obligatoria); un pago de tipo `credit` **tampoco**. El 422 aplica solo a los casos que de verdad lo necesitan.

**LA COMPROBACION VA ANTES DE LA TRANSACCION**: si esperase al final, la nota de credito ya habria salido, y con ella el numero. Asi el rechazo no toca nada: ni venta, ni nota, ni reversa, ni serie, ni stock, ni caja.

**El mensaje dice COMO resolverlo**, y la via es real y probada: asignar el rol a una cuenta existente de tipo pasivo en el plan de cuentas (`2100000` ya esta ahi para todas las tiendas), y la anulacion sale.

**Y LA PANTALLA DEL PLAN DISTINGUE LOS DOS HUECOS**: sin eso decia "la caja no puede cobrar sin estos roles: Liability", que es **mentira**.

**Suite**: 949 tests / 12 936 assertions, en verde.
- **RESUELTO (2026-11-25): el rol `liability` es OBLIGATORIO** del plan completo, y la anulacion de una venta **cobrada** falla con **422** si la tienda no tiene cuenta de pasivo (la unidad "El rol liability es obligatorio", PR #171). El `warning` desaparecio: **una anulacion no se hace a medias**. Y la regla sale del **asiento**, no del medio de pago: la reversa sustituye la linea de efectivo, asi que hace falta pasivo cuando el cliente **entrego** dinero, y no cuando solo **debe**.
### F3-04 — Las compras, los proveedores y las devoluciones de mercaderia (PR #173)

El dominio estaba **huerfano**: `TransferService` y `LotReturner` existian, estaban probados y **solo los invocaban los tests**. Y las tablas ya estaban (`purchases`, `purchase_items`, `suppliers`, `supplier_stores`).

**UNA COMPRA NO ES UN GASTO**: su asiento es existencias contra deuda (DEBE inventario, HABER cuentas a pagar) y **no tiene ninguna linea de gasto** (un test lo comprueba). Cargarle un gasto seria mercaderia consumida el mismo dia que llega. Dos conjuntos cerrados nuevos: el rol **`inventory`** (el catalogo ya tenia `1300000 Inventario de mercaderia` **sin rol**, asi que ninguna tienda podia decir donde se asienta su stock) y el tipo de asiento **`purchase`**.

**LA DEUDA AL PROVEEDOR VIVE EN EL BRIDGE** (`supplier_stores.balance`), **derivada** de sus hechos, y el bridge es su cache. **El esquema no tiene libro de proveedores** (el mini-libro es de clientes) y **no se invento ninguno**.

**SIN PASIVO LA COMPRA NO SE BLOQUEA**: se escribe entera, el stock entra, la deuda se registra, y **lo que se avisa es la contabilidad** (`entry_written: false` + el aviso en la respuesta y en la auditoria). Es exactamente el criterio de F3-07, y la F2-13b esta intacta.

**LA DEVOLUCION AL CLIENTE REPONE EL LOTE EXACTO** (`LotReturner`, sin reimplementar: la mercaderia que vuelve es la misma que salio, y si volviera a otro lote el coste del stock dejaria de ser el coste real) y compensa el libro del cliente con el reintegro (su tipo propio, no un cobro). **El valor devuelto cancela primero la DEUDA (cartera) y el resto es credito a favor (pasivo)**: devolver 50 sobre una deuda de 40 deja 10 de credito; sin cliente, el dinero vuelve a la caja.

**El P0 #9 del legacy queda cerrado**: una compra **no se borra**, se anula (marcada, con su motivo y su responsable) o se devuelve, y la anulacion revierte el stock de **todas** sus lineas.

**Suite**: 927 tests / 12 949 assertions, en verde (la CI la corrio **entera en una tirada**).

### La deuda mas grande del repo, encontrada y NO inventada

**El repo NO dice como se reconoce el coste de las existencias**: el asiento de una venta **no tiene linea de coste** y el plan no tenia rol donde la venta acreditara el inventario. **La cuenta de inventario solo crece con compras y NO CUADRA con el stock**: la devolucion al cliente repone el lote pero no acredita las existencias. El **informe de inventario valorado (F3-08) mide el stock, no la cuenta**. Cerrarlo necesita una regla: **que cuenta se acredita al vender y cual se debita al reponer**.
### F3-05 — El cobro de cuotas (PR #175)

El dominio estaba **huerfano**: `InstallmentService` ya calculaba el plan de cuotas con el redondeo correcto y **solo lo invocaban los tests**. Y aqui se cierran **los tres P0 mas graves que quedaban del legacy**.

**UNA CUOTA SE COBRA COMO CUALQUIER COBRO**: no se reimplementa, se llama a `CustomerPaymentService::collect()`, el camino de siempre → el libro del cliente escribe su movimiento `payment` negativo con su `balance_after` y su cache refrescado, y el asiento es el **`sale_payment`** de la F2-01 (DEBE la cuenta de efectivo / HABER la cartera), en la tienda del cobro y con su fecha de negocio. **La venta a credito ya existe** (el checkout cobra con un medio de pago de tipo `credit`: eso es deuda, no dinero) → el plan **solo la calendariza**.

**LOS TRES P0, UNO POR UNO**:
- **#2** (el `UPDATE` sin `WHERE invoice_id` que actualizaba todas las filas): el cobro marca **una** cuota (`WHERE id = ? AND installment_plan_id = ?`) y **un** plan (`WHERE id = ? AND store_id = ?`); un test con dos planes de dos clientes comprueba que las demas cuotas siguen `pending`.
- **#3** (el `UPDATE` sin `store_id`): la cuota se localiza por su plan y el plan por la tienda del contexto → una cuota de otra tienda responde **422** y no escribe nada.
- **#4** (la cascada sobre 8 tablas sin transaccion): las seis escrituras van en **una transaccion**, y un test que la rompe a mitad comprueba que no queda ni la cuota cobrada ni el saldo descuadrado.

**El dinero de la cuota entra a la caja**, asi que el saldo en curso del dia sube por su importe, y **en efectivo exige caja ABIERTA** (el criterio de F3-07).

**El interes se reconoce AL CREAR EL PLAN** (un `adjustment` en el libro del cliente: el interes es ingreso de la tienda y deuda del cliente), que es la regla del legacy y la unica que deja **los dos libros de acuerdo**: sin ese asiento, al pagar las cuotas el cliente quedaria con un **credito a favor** por el interes que pago.

**Una venta, un plan** (el dominio lo comprueba y el esquema lo prohibe con un indice UNIQUE) y el estado **vencido se DERIVA al leer** (una fecha), no se escribe para mantenerlo al dia.

**Suite**: 980 tests, en verde (la CI la corrio **entera en una tirada**).

### Lo que queda abierto, con nombre

- ⚠️ **El plan NO comprueba el limite de credito**: el cobro no puede bloquearlo (baja la deuda), pero **el alta del plan no lo comprueba** y **el interes puede dejar al cliente por encima de su limite**. Decision declarada, a revisar.
- **El interes va a la cuenta de ingresos** (no hay rol de ingreso financiero) y **el cobro de cuota es EN EFECTIVO** (el tipo `sale_payment` debita la caja): sin tarjeta ni banco.
- ⚠️ **La asimetria del cobro**: el cobro **suelto** del cliente no exige caja abierta, el de cuota **si**.
- ⚠️ **`adjustment` significa ahora dos cosas** (el espejo de F3-07 y el interes de aqui): los distingue el `reference_type`, pero la regla de F3-07 ya no se cumple en todos los casos.
- **No hay pago parcial** ni anulacion de un plan, ni la devolucion de la mercaderia de una venta a plazos.
- ⚠️ **`CatalogHttpJourneyTest` depende de `token_csrf_de()` de otro fichero**: dependencia preexistente entre tests que rompe cualquier troceado.
### F3-06 — La contingencia en papel, y el QR que sigue siendo solo texto (PR #177)

El dominio estaba **huerfano**: `ContingencyService` y la tabla `fiscal_contingency_forms` existian y **solo los invocaban los tests**.

**LA REGLA VIENE DEL RESEARCH, NO DE LA CABEZA DE NADIE** (`research/senat-venezuela.md` T9, F1 art. 6 / SNAT/2024/000102 art. 16): el papel esta reservado **unica y exclusivamente** a contingencia, ante **ocho causales taxadas**; el numero del papel va precedido de la palabra *«contingencia»* (F2 art. 16.3); el sistema **registra** los talones con su numero de control y de documento inicial y final (F1 art. 27); y al cesar la contingencia se **registra la totalidad de los documentos fisicos** y se **remite en PDF al dia siguiente** (F1 art. 7). Las ocho causas **ya existian** como conjunto cerrado; esta unidad las hace **vinculantes** (obligatorias en la API, con CHECK en la base).

**QUE HACE EL SISTEMA CUANDO NO HAY UNA FALLA REAL**: ⚠️ **el software NO PUEDE PROBAR un corte de luz** → exige una causa tasada, **anota la evidencia que SI ve** (las ventas que quedaron en `fiscal_failed`: un hecho comprobable, no un veredicto) y **avisa pero no bloquea**, porque tres de las ocho causas **no presuponen una falla** y la norma no da forma software de verificarlas. ⚠️ **EL VEREDICTO ES DEL AUDITOR.**

**EL SISTEMA NO NUMERA EL PAPEL**: el talonario llega de la imprenta con sus numeros impresos y el sistema **declara el rango que trae**. No hay `UPDATE ... RETURNING` ni renumeracion: **los numeros del papel los consume la imprenta, no el POS**.

**EL QR SIGUE SIENDO TEXTO, Y ESO AHORA TIENE ALARMA**: el contenido ya existia y el comprobante lo imprime como texto; lo unico que "dibuja" un QR es el ESC/POS, que lo rasteriza **en la impresora termica**. `composer.json` **no declara ninguna libreria de QR** y anadirla es **decision del mantenedor** → **no se anadio ninguna**, y el hueco queda **escrito en codigo con un test que falla el dia que entre una libreria**. El QR **no es requisito legal**, y el papel de contingencia **no lleva QR** (no es un documento fiscal).

**Suite**: 995 tests / 13 591 assertions, en verde.

### Lo que queda abierto, con nombre

- El **QR como imagen** (sin dependencia nueva) · la **transmision de los PDF** y la **notificacion a la Gerencia Regional** (bloqueadas por el adaptador) · la **hoja es A4** y no sale por una termica de 80 mm · el **rango usado asume documentos consecutivos** · la **evidencia es una instantanea** · el **boton "Remit" falla el mismo dia** (la regla es D+1) · la **alarma del QR da falso positivo** si entra un paquete con "qr" en el nombre.
### F3-09 — La reserva y su traza son una sentencia, y el borrador ES el outbox (PR #179)

**EL CORRELATIVO ERA ATOMICO EN DOS SENTIDOS QUE NO LO ERAN**: `NumberSeries::reserve()` hacia el `UPDATE ... RETURNING` y el `INSERT` de la traza en **dos sentencias**, con la transaccion **delegada al llamante**. El checkout la envuelve, pero **el camino fiscal la podia llamar FUERA de transaccion** → **un fallo del `INSERT` quemaba el numero SIN dejar traza**. Se reprodujo: la serie pasaba a 101 y **no habia ninguna fila de traza** — un hueco *definitivo* en el libro de la numeracion.

Ahora es **una sola sentencia** (un `WITH` de PostgreSQL), asi que **el numero y su traza no se pueden separar**. Y **no se autocommittea dentro de T1**: el rollback de la venta **devuelve el numero** (dos tests lo dicen). El precio de la atomicidad, escrito en el docblock: **fuera** de la transaccion del llamante la reserva se autocommittea y el numero se quema **CON** su traza — que es lo unico garantizable, y es mejor que un numero quemado sin traza.

**EL OUTBOX ES EL BORRADOR, NO UNA TABLA NUEVA**: `fiscal_documents.status = 'draft'` **es** "una venta que espera su comprobante", y su cabecera **ya lleva el `reservation_id`** → el mensaje lleva la reserva y el reproductor la reutiliza. Una tabla aparte habria sido una **segunda verdad** del mismo hecho. **Ninguna migracion.** El mensaje se escribe **dentro de la transaccion de T1**, **despues de la reserva**, leyendo los mismos datos que T2 → si la venta se revierte, el mensaje se va con ella.

**UN REPRODUCTOR, NO DOS**: `ops:emit-fiscal` (el que ya existia y ya estaba programado cada cinco minutos) selecciona los dos casos con **un solo criterio**: la emision **fallo** (la venta esta en `fiscal_failed`) y el proceso **murio** (hay borrador y la venta no esta anulada). **Dos reproductores del mismo trabajo son el mismo trabajo hecho dos veces.** Y la segunda pasada **no emite otra vez**.

**EL TEST QUE REPRODUCE EL FALLO**: cobrar con el **dominio** (T1 entero) y **no emitir** es exactamente el estado en que queda la base cuando el proceso muere entre el commit y la emision. El reproductor la emite y el documento queda `issued` **con el MISMO numero** que se habia reservado, el correlativo no avanza, y hay **una sola** reserva y **una sola** asignacion de control.

Sin ruta nueva, sin permiso nuevo (el reproductor es una tarea del sistema) y **sin que crezca ningun conjunto cerrado**.

**Suite**: 988 tests, en verde (la CI la corrio **entera en una tirada**).

### Lo que queda abierto, con nombre

- ⚠️⚠️ **La venta que murio NO TIENE TICKET IMPRESO**: el ticket se encola tras T2, y el reproductor no lo encola (las de `fiscal_failed` ya lo tienen, o tendrian dos). **El hueco real: el reproductor no sabe si el ticket ya se encolo.**
- Una venta pendiente se ve como `not_emitted` (vocabulario cerrado): el operador no ve el trabajo pendiente.
- Si el interruptor se enciende tras un mes apagado, se emiten todas las ventas pendientes (avalanchas de recibos).
- ⚠️ **El troceado de la suite es fragil**: dos tests encuentran residuos de `audit_logs` del trozo anterior y `Audit + Database` se cuelga. Son fallos **preexistentes** (reproducidos en `main`) y **la CI los pasa porque corre la suite entera**.
### F3-10 — El registro del agente aísla las instalaciones, y el resultado se juzga por la custodia (PR #181)

Tres huecos del canal del agente LAN.

**EL REGISTRO NO ROBA EL TOKEN DE OTRO**: el `instance_id` es la **unica clave** y el nombre es una **etiqueta** (`print_agents.name` no tiene indice unico, al contrario que `print_targets`: el nombre nunca fue identidad). El mismo `instance_id` **reemplaza** la fila y el token viejo muere (el reinstalado); un `instance_id` **distinto** crea un **agente nuevo al lado** y **no toca al otro**; y un `agent_id` declarado que no cuadra responde **422 con `status:"conflict"`** sin escribir nada. El caso legitimo **esta en el repo**: "una instalacion es una fila" y el reinstalado **conserva** su `instance_id`.

**EL RESULTADO SE JUZGA POR DE QUIEN ES EL TRABAJO, Y LA CUSTODIA LA DEMUESTRAN LOS BYTES**: terminado → no-op; de otro agente → 422; **mio** → se aplica; **sin dueño** (lease vencido) → **lo reclama y lo cierra** el agente que lo imprimio, porque un no-op puro lo dejaria en la cola para siempre (el agente que lo imprimio no lo reimprime) → una cola que no resuelve y un papel posiblemente duplicado. Y **`payload_sha256` pasa a OBLIGATORIO**: sin el, cualquier agente de la tienda podria cerrar un trabajo ajeno (el research lo llama "suprimir impresion"), y el servidor verifica que el agente escribio **exactamente** el payload.

**LA REVOCACION ATA SOLO A SU INSTALACION Y TIENE UNA SEGUNDA PUERTA**: el nombre dejo de ser clave → una revocacion ya no secuestra a otra instalacion (hoy un agente revocado con el mismo nombre bloqueaba el registro de otro: un 403 perpetuo). Y la salida **no es solo la pantalla**: `ops:print-agent-revocation` hace lo mismo con la misma auditoria (actor = sistema), sin depender de que la app este viva, de la sesion ni del contexto de tienda. Al levantarla, el agente **vuelve solo** con un token nuevo.

**El registro tambien se audita** (`print_agent.registered`, con la IP y si reemplazo): el token que moria en un re-registro **no dejaba rastro**.

**Suite**: 1 014 tests, en verde (12 tests nuevos, rojo primero).

### Lo que queda abierto, con nombre

- ⚠️⚠️ **Carrera en el registro (un 500 real)**: dos registros simultaneos de la misma instalacion chocan con el indice unico → 500. El arreglo es un upsert atomico y **⚠️ SI ES TESTEABLE** (dos inserts seguidos). Queda con la via escrita.
- La custodia por hash (una reimpresion tiene los mismos bytes).
- El research dice `409` para el conflicto y la unidad usa `422`.
- La consola es una segunda puerta con acceso al servidor.
### F3-11 — La tienda activa se elige, y la configuracion por tienda tiene puerta (PR #183)

**LAS LISTAS SIGUEN EN EL AMBITO DEL ROL, y `StoreScope` (F3-04) NO se toca.** El selector fija **DONDE SE OPERA** (la caja, el cobro, el dia de negocio, la configuracion de la tienda); las listas y los reportes siguen filtrando por `scopeIds()`.

**Y el motivo esta en el repo, no en una opinion**: el docblock de `ROLES_DE_ALCANCE_GLOBAL` dice que escribir filas para los roles globales **recortaria "el alcance de la caja, del POS, de las colas de impresion Y DE LA LECTURA DE VENTAS"** → si el selector acotara las listas, ese comentario **mentiria**. Un test lo fija, y **el negocio lo necesita**: el contador de una cadena existe para supervisar **todas** las tiendas, y con la lista acotada tendria que cambiar de tienda para ver cada una — que es exactamente el defecto del legacy que el v2 vino a arreglar. El legacy **si** filtraba por el `store_id` de la sesion, pero **no tenia ambito de rol**: el ambito del rol es el sustituto deliberado de "la tienda activa" como mecanismo de aislamiento de la lectura.

**Y la consecuencia se asume**: una lista que abarca dos tiendas es una lista ilegible → **la lista de ventas gana la columna de la tienda**.

**EL SELECTOR**: la tienda activa vive en la **sesion** (`pos.active_store_id`, como el legacy con `$_SESSION['store_id']`) y **se valida en cada lectura**: un id escrito a mano, o de una sesion de alguien que ya no opera en esa tienda, **no mueve la caja**. El ambito es la **sesion, no el usuario global**: dos personas del mismo equipo pueden estar en tiendas distintas. Sin sesion no hay tienda activa (la consola usa la primera activa).

**DONDE SE PUEDE OPERAR**: los **vinculos** del usuario (activos) **INTERSECTADOS con el ambito del rol**; sin vinculos, las tiendas activas dentro del ambito (asi el superusuario y el contador alcanzan todas). **EL AMBITO MANDA SOBRE EL VINCULO.**

**LA CONFIGURACION TIENE PUERTA SOLO DONDE TIENE REGLA**: una columna tiene puerta si **el sistema la lee** y que escribir ya esta determinado. De las 17 columnas de `store_settings` el v2 lee **cuatro**, y ahora las cuatro tienen puerta (la zona horaria y la impresion automatica son nuevas). Las otras trece quedan **sin puerta a proposito**: un campo editable que no cambia nada es una trampa. Y `stores.fiscal_profile_id` **se lee y nadie lo edita**: hueco declarado, y **no tiene puerta** porque que pasa con las series y los documentos ya emitidos al cambiar el perfil fiscal de una tienda es una regla **fiscal**.

El permiso es **`store.select`**, no `store.update`: **elegir DONDE SE OPERA no es administrar la tienda**.

**Suite**: 1 027 tests, en verde.

### Lo que queda abierto, con nombre

- ⚠️⚠️ **Cambiar la zona horaria mueve el dia de negocio a mitad del dia**: las ventas ya escritas conservan su fecha y la guarda del dia cerrado compararia dos dias distintos. **El aviso no es una proteccion**: hace falta una regla (prohibirlo con ventas abiertas, o retroceder el dia de las afectadas) y es **de negocio**.
- `stores.fiscal_profile_id`: se lee y nadie lo edita (la regla es fiscal).
- La sesion se lee dentro del `PosContext` (un worker de cola consultaria `sessions`).
- El prop compartido cuesta 2 consultas por pagina.
- Si en el futuro las listas deben seguir a la tienda activa, el cambio esta escrito en los dos sitios **y rompe** un test y un docblock.
- La sesion es una: dos pestanas en tiendas distintas, no.
### F3-12 — El comprobante llega al cliente, y el papel no depende del QR (PR #185)

La entrega del comprobante al cliente: por **correo** y por **consulta publica** (el QR), con su **acuse**. Y la confusion mas cara del plan era una mentira: la entrega **NO dependia del adaptador del Portal**, depende de **donde se hospeda el comprobante**, y eso es decision nuestra. El adaptador sigue bloqueado; la entrega no.

**LA ENTREGA ES DEL EMISOR, NO DEL CANAL FISCAL**: `LocalPrinterProvider::deliver()` **SIGUE LANZANDO** (su docblock dice ahora quien entrega) y se reutilizan los VOs `DeliveryRecipient`/`DeliveryReceipt`/`ProviderStatus`. El canal local entrega el PAPEL (por `print_jobs`); el emisor entrega el DIGITAL.

**EL COMPROBANTE DIGITAL NO ES UN PDF EN DISCO**: se sirve el MISMO `ReceiptTemplate` que el ticket, en HTML (el precedente es de F3-08: "el PDF" es imprimir desde el navegador). Cero dependencias nuevas.

**LA CONSULTA PUBLICA ES UN TOKEN OPACO POR DOCUMENTO** (32 bytes aleatorios), no una URL firmada: una URL firmada caduca, y un comprobante que caduca es un comprobante que ya no se puede consultar (art. 18.9/18.10). El token vive en `fiscal_documents.public_token` y la URL en `qr_url`; la ruta `GET /comprobante/{token}` va SIN `auth` y SIN permiso, con `throttle`, y un token desconocido o un documento no emitido dan el **mismo 404**.

**LA REVISION ENCONTRO UN BLOQUEANTE QUE ERA MIO**: el primer contrato puso la URL de consulta en `qr_content`, y ese campo es el que viaja al payload ESC/POS → `EscposRenderer::verificarQr()` **LANZA** si el destino no declara `supports_qr` → el 100 % de los comprobantes llevaba QR → **una impresora termica SIN QR (el caso normal) DEJABA DE IMPRIMIR**: la venta se cobraba y no salia papel. El arreglo: **el QR DE CONSULTA ES OPCIONAL, el QR FISCAL NO**. `qr_content` vuelve a ser el QR que declara el perfil (la regla de F2-02 queda **restaurada**, no esquivada: el test recupera su nombre y sus dos casos), la URL vive en `qr_url`, y el QR del ticket se decide **donde se conoce el DESTINO**: el fiscal si lo hay (obligatorio: si no cabe, el renderer rechaza el ticket, que es lo correcto), y si no hay fiscal, la URL solo si el destino sabe hacer QR **y** la URL cabe en su limite.

**EL ACUSE ES UNA FILA POR DOCUMENTO Y CANAL, Y NO SE PUEDE RE-ARMAR**: el reclamo es atomico (`pending → sending`), el `UPDATE` que reencola esta **guardado por el estado de origen** (un `sent`/`sending` no se rearma y **no se despacha**: no hay segundo correo al cliente), y un `sending` **vencido** (lease de 5 minutos, como `print_jobs`) se vuelve a entregar: sin lease, el acuse era un callejon sin salida. El tope de intentos (5) deja el acuse **muerto y visible**, no reintentado en silencio.

**LA ENTREGA NO PUEDE FALLAR LA EMISION**: un fallo de la cola marcaba la venta `fiscal_failed` (mentira: el comprobante ya habia salido). El fallo no se propaga y el comprobante queda SIN ACUSE, que es justo lo que recoge `ops:deliver-receipts`.

**EL CORREO NO DICE `delivered`**: dice `sent` (aceptado por el transporte) y nunca `delivered` sin confirmacion real (el mailer por defecto es `log`). Y va a la **cola por DEFECTO**: una cola con nombre propio que nadie escucha es una cola donde las entregas no se envian nunca.

**Suite**: 1 053 tests, en verde. La CI los corrio entera en **6m30s**; en local la suite tarda **66 minutos**, y esa es la puerta de la unidad, no un cronometro: la suite completa es de la CI y en local basta la focalizada.

### Lo que queda abierto, con nombre

- ⚠️ **El lease cambia la entrega de "a lo mas una vez" a "al menos una vez"**: si el `markSent()` falla **despues** de que el correo salio, el acuse queda en `failed` y el reproductor lo reintenta → el cliente puede recibir el mismo comprobante dos veces. Y un trabajo que tarde mas de 5 minutos en enviar puede re-armarse mientras sigue vivo. Es el cambio clasico de un lease, y el codigo lo asume, pero **nadie escribio el riesgo de duplicado**.
- **El token de consulta se guarda EN CLARO** (`fiscal_documents.public_token`): es el credencial publico del enlace (como `password_reset_tokens.token`), pero una copia de la base expone los enlaces de consulta de todos los comprobantes de todos los clientes.
- **La URL se acuña con el `APP_URL` del momento y se congela**: si el host o el subdirectorio cambian, el papel ya impreso y los correos ya enviados quedan apuntando al host viejo, y no hay re-emision.
- **El reenvio a mano de un acuse muerto NO reinicia `attempts`**: consume uno de los intentos ya gastados → un `dead` re-armado tiene **un** intento, no cinco.
- **El acuse NO se ve en la UI**: el endpoint del reenvio devuelve `status`, `attempts` y `failure_reason`, pero la ficha de la venta los ignora: un acuse `dead` solo se ve en la salida de `ops:deliver-receipts`.
- **La pagina publica abre sesion** (grupo `web`): cada consulta anonima crea una cookie y una fila de sesion.
- **La entrega NO se audita** en `audit_logs`: ni el reenvio ni el fallo de la cola quedan en la auditoria de negocio (hueco consciente, como el reintento y la reimpresion).
- **El correo NO lleva adjunto** (no hay motor de PDF) y **no llega al consumidor final**, que no tiene correo.
- **El interruptor `FISCAL_DELIVERY_ENABLED` nace ENCENDIDO**, al reves que los otros tres: la entrega no es un canal fiscal y **un comprobante ya emitido tiene que llegar igual aunque la emision se apague**. Es una desviacion de la convencion del repo y se revisa con una variable de entorno, sin desplegar.
- **`receipt.deliver` va solo al cajero y al superusuario**: ni el contador ni el administrador de tienda lo tienen ("el contador no entrega nada, supervisa"). **Decision de negocio**, no tecnica.

### F3-13a — El catálogo es la base, y el idioma es de quien esta delante de la pantalla (PR #187)

La i18n del v2 empieza por el MOSTRADOR: el motor y las pantallas de la caja, las ventas y la caja del dia. El resto (el backoffice, los `errorMsg` de los controladores y los formatos de fecha de `number_formats`) es **F3-13b**.

**EL CATALOGO ES LA BASE, NO UN DIRECTORIO DE `lang/`**: `languages` y `language_translations` (M25) existian y no se sembraban ni se consultaban; el repo **no tiene** `lang/`, y `__('auth.failed')` del login mostraba **la clave en crudo** (un defecto vivo). El motor es **un servicio propio**, no el `__()` de Laravel: ese parte la clave en grupo e item, y aqui no hay ficheros que partir.

**EL IDIOMA ACTIVO ES DE QUIEN ESTA DELANTE DE LA PANTALLA**: `user_settings.language` → `languages.slug`; si no hay, `config('app.locale')`; y el anonimo, el por defecto. Cambiarlo es del usuario (su perfil), sin permiso nuevo, como la apariencia.

**LA CADENA DE RESPALDO ES EL IDIOMA ACTIVO, LUEGO LA FUENTE DEL CATALOGO, Y POR ULTIMO LA CLAVE**: `i18n.fallback_locale` (el ingles, la fuente) y **NO** `app.fallback_locale`: el respaldo del catalogo es una decision del modulo, no del `.env` de cada maquina. La clave visible y nunca vacia: una clave sin fila no es un error (`lang_value` es nullable, como en el legacy).

**EL FRONTEND RECIBE UN IDIOMA, NO DOS**: el catalogo viaja como prop compartida de Inertia (`i18n`) con el respaldo **ya resuelto**, y un `t()` con interpolacion `{nombre}`.

**EL COPY ES DATO, Y POR ESO NECESITA UN ESCANER**: cuando el copy pasa de codigo a dato, **nada lo ata** — si el seeder pierde `common.print.queued`, la caja enseña `common.print.queued` y **la suite sigue en VERDE**. El escaner ata el catalogo y el codigo en **las dos direcciones** (toda clave usada esta sembrada, toda clave sembrada la pide alguien) y ademas detecta la **clave calculada** (`t(variable)`), que se escapaba del escaner. Es un escaner, no una lista: crece solo cuando F3-13b extraiga mas pantallas. Y **no es vacio**: lleva un fixture con una clave ausente y una clave muerta, y el test comprueba que las ve en las dos direcciones.

**LO QUE LA REVISION ENCONTRO**: al mover el copy a dato, el test de la cadena de respaldo **no fijaba la regla que enunciaba** (forzaba `app.locale` e `i18n.fallback_locale` al mismo valor, asi que no podia distinguir un motor correcto de uno que usara `app.locale`). Ahora los separa en las dos direcciones, y un motor con el respaldo equivocado **falla**. Y el interruptor del idioma se tragaba el fallo de la escritura (un `try/finally` sin `catch` dejaba la pantalla con el idioma viejo y sin un solo mensaje).

**Suite**: 1 061 tests, en verde (la CI los corrio entera; en local la suite tarda 42-66 minutos, y por eso la de aqui es la focalizada).

### Lo que queda abierto, con nombre

- 🟡 **El catalogo entero viaja en cada pagina** (331 claves, 18 798 B de JSON, 5 132 B gzip por peticion): el contrato pide un idioma, no un filtrado por pagina.
- 🟡 **La cache queda vieja si alguien escribe en `language_translations` por SQL** (un `tinker`, una migracion futura): TTL de 3600 s y ningun aviso. `write()` es la unica via de escritura de la app, pero no la unica de la base.
- 🟡 **`cache_prefix`, `fallback_locale` y `cache_ttl` no estan en `.env.example`**: la maquina no los declara y no se ven.
- 🟡 **La interpolacion con `null` no es simetrica**: en TS sale `"null"`, en PHP una cadena vacia. Hoy no es alcanzable (el tipo TS no admite `null`).
- 🟡 **No hay administracion del catalogo**: hoy solo se cambia sembrando. No estaba en el alcance de F3-13 (que es sembrar y consultar).
- 🔴 **F3-13b**: el login (sus etiquetas), los 38 titulos de la barra lateral, los ajustes, los `errorMsg` de los 151 controladores, los formatos de fecha del renderer (`number_formats`) y el escaner de literales que cierra la red de copy a pelo.

### F3-13b — El servidor habla el catálogo, y el formato es una fila (PR #189)

La i18n del lado del servidor: los mensajes que el borde escribe al usuario y el formato de fecha y hora del comprobante. El backoffice (las pantallas) y el escaner de literales que cierra la red son **F3-13c**.

**EL MENSAJE DEL BORDE ES DATO**: los `errorMsg` de los controladores pasan al catalogo (97 claves mas, 429 en total). El contrato JSON **no cambia**: el campo sigue siendo `errorMsg` y el valor sigue siendo el mensaje, ahora en el idioma activo.

**EL ESCANER ENCONTRO LO QUE LA REVISION NO VEIA**: solo miraba `'errorMsg' => <literal>`, y el borde escribe mensajes de **siete** maneras (`errorMsg`, `abort`, `abort_if`, `throw new`, `message`, `error` y los heredocs). Decia **cero hallazgos con diez mensajes en castellano dentro**, y un test seguia afirmando el castellano de un mensaje que la API devolvia en el idioma del catalogo: **el mismo mensaje, en dos idiomas segun por donde se entre**. Ahora el escaner ve las siete formas (y encontro **cuatro** mas por su cuenta) y el fixture trae un caso de cada una.

**EL FORMATO ES UNA FILA, NO UN LITERAL**: `number_formats` declara la fecha y la hora que el codigo **aplica** (un formato de `date()`, no un patron de presentacion), y sale del **pais de la tienda** (`stores.country_id` → `number_formats.country_id`). El respaldo esta **escrito** (`d/m/Y`, `h.i.s`), no escondido. Y **el marcador sigue al reloj**: un formato de 12 h lo lleva, uno de 24 h no → la palanca es **un** cambio, no dos.

**LA FILA SEMBRADA ES LA SEDE DEL FORMATO FISCAL, Y AHORA UN TEST LA FIJA**: con el patron viejo (`DD/MM/YYYY`) el papel imprimiria `WedWed/NovNov/2026202620262026` y la suite seguiria en verde. El papel de Venezuela sigue imprimiendo `04/11/2026` y `03.12.04 p.m`: la mudanza fue **neutra**.

**Suite**: 1 070 tests, en verde.

### Lo que queda abierto, con nombre

- 🔴 **EL DOMINIO HABLA CODIGOS Y LA PRESENTACION HABLA PALABRAS**: los **47** `errorMsg` que reenvian `$fallo->getMessage()` siguen en castellano. El dominio lanza `RuntimeException` pelada en **101** sitios de `catch`, y traducirlos exige **excepciones tipadas con clave** en el dominio. Es otra unidad, y la direccion esta escrita.
- 🔴 **La hora 12 h / 24 h del papel**: el codigo imprime 12 h (`h.i.s` + a.m/p.m) y la providencia escribe `HH.MM.SS` con a.m/p.m. El texto es ambiguo y **esta unidad no lo cambia**: es regla FISCAL y la resuelve el mantenedor con el PSCE. La fila es ahora la palanca (`h.i.s` → `H:i:s`).
- 🟡 **El service locator `app(TranslationCatalog::class)` en 61 sitios**: ya era de la casa desde F3-13a (5 sitios) y esta unidad lo escalo x12. El resto del repo inyecta por constructor. Sin tocar 61 firmas, la forma barata de centralizarlo es un metodo en la clase base `Controller` (o un trait), y de paso el escaner veria una sola forma. No es un defecto de la unidad: es una decision de la casa que la unidad escala.
- 🟡 **Los 9 mensajes de `app/Console/Commands/`** (los comandos) tambien los ve el escaner y tambien son copy: fuera del alcance (el escaner mira `app/Http/**`).
- 🟡 **El catalogo no esta sembrado en la suite**: sembrar por test cuesta ~1 s y en un `beforeEach` global serian +17 min de suite, asi que cada test que comprueba un mensaje siembra lo que necesita. Lo que se paga es el **guard `not->toBe($clave)`**: sin catalogo, `trans()` devuelve la clave, y un test que compara con `trans()` pasa con el usuario viendo la clave en pantalla.
- 🟡 **La hora del Z sale en UTC crudo** (preexistente, no de esta unidad): el Z imprime el instante tal cual.
- 🟡 **Los `avisos` de la administracion** (que no son `errorMsg`) siguen en el codigo: es la misma deuda del dominio, otra vez.
- 🟡 **El contrato del sync legacy** tiene sus cadenas fijas (las lee el terminal) y no se traducen.

### F3-13c — El backoffice habla el catálogo, y un escáner ata el código al dato (PR #191)

La última parte de la i18n: las pantallas del backoffice (contabilidad, catálogo, crédito, clientes, fiscal, impresión, compras, reportes, roles, ajustes, usuarios, dashboard, welcome y las de auth con sus etiquetas) y el cromo compartido (los 38 títulos del menú, las cabeceras y las migajas). **1 007 literales** pasaron de código a dato. Con esto F3-13 queda **completa**.

**EL ESCÁNER DE LITERALES ES LA PIEZA QUE CIERRA LA RED**: ve **cuatro** formas de copy a pelo —el nodo de texto del JSX, el literal en un atributo de copy, el literal que se pasa a una `set…Error` y el literal en el `title`/`label`/`description` de un objeto de configuración (los títulos del menú viven ahí, no en un atributo)— y **solo** esas cuatro: la regla es una lista **POSITIVA** de(copy), no una lista negativa de(permitidos), así que los atributos técnicos y los del SVG **no pueden** dar falsos positivos.

**EL ESCÁNER NO ES VACÍO**: un fixture con un caso de cada forma y el test que prueba que las ve. Y encontró **dos bugs suyos** que el fixture no cazaba (no contaba la anidación de las etiquetas y no normalizaba el blanco de un texto de dos líneas): los dos están corregidos y probados.

**EL CONTENIDO DEL COMPROBANTE NO SE TRADUCE**: la denominación, el número de control y la frase del contribuyente formal son del **documento fiscal** y sus tokens son **datos del perfil** (art. 8). Solo el cromo del blade sale del catálogo. Y las marcas (`Laravel Starter Kit`, `Laracasts`) no son copy.

**EL TRADUCTOR ES UN GANCHO, Y ESO TIENE UN PRECIO**: el menú y las migajas se movieron dentro del componente, porque la regla de F3-13a (prohíbe `t(variable)`) no admite un traductor a nivel de módulo. Por eso `lib/api.ts` **no traduce** su mensaje de respaldo y deja el token técnico `HTTP 500`: no se saltó la regla, la obeyed.

### Lo que queda abierto, con nombre

- 🔴 **D9: LOS LITERALES DENTRO DE UNA EXPRESIÓN DE JAVASCRIPT** (`cond ? 'account' : 'accounts'`) NO LOS VIGILA EL ESCÁNER: distinguirlos de un token técnico en JS es adivinar. Los **se extrajeron** igualmente (el copy que ve la persona sale del catálogo), pero la puerta queda abierta. Es el hueco honesto del escáner.
- 🔴 **El dominio habla códigos y la presentación habla palabras**: los **47** `errorMsg` que reenvían `$fallo->getMessage()` siguen en castellano (el dominio lanza `RuntimeException` pelada en **101** sitios). Traducirlos exige excepciones tipadas con clave en el dominio.
- 🟡 **El service locator `app(TranslationCatalog::class)` en 61 sitios**: ya era de la casa desde F3-13a (5) y esta unidad lo escaló ×12. El resto del repo inyecta por constructor; la forma barata de centralizarlo es un método en la clase base `Controller`, y de paso el escáner vería una sola forma.
- 🟡 **Los 9 mensajes de `app/Console/Commands/`** (los comandos) también son copy y el escáner no los mira (su alcance es `app/Http/**` y `resources/js/**`).
- 🟡 **Los `avisos` de la administración** (que no son `errorMsg`) siguen en el código.
- 🟡 **La hora 12 h / 24 h del papel**: la fila es la palanca (`h.i.s` → `H:i:s`); es regla FISCAL y la resuelve el mantenedor con el PSCE.
- 🟡 **El catálogo no está sembrado en la suite**: sembrar por test cuesta ~1 s y en un `beforeEach` global serían +17 min de suite. Lo que se paga es el guard `not->toBe($clave)`: sin catálogo, `trans()` devuelve la clave.
- 🟡 **La fecha del Z sale en UTC crudo** (preexistente) · **`prettier --check` falla en 53 ficheros que ya estaban así en `main`**: el repo no está formateado y reformatar habría metido ruido en el diff.

### F3-14 — El corte con el legacy, preparado (PR #193)

La ultima unidad del change: no migra el historico (decidido el 2026-11-22) y **deja escrito lo que hace que el dia del corte sea mecanico**. Cuatro entregables: el checklist de los cuatro saldos, la guia de la ventana de solo lectura, el aviso al cliente y al contador, y el apagado del `sync.php` del legacy.

**EL CHECKLIST SE APOYA EN LOS REQUISITOS, NO EN LAS FILAS**: un checklist sobre las filas de `opening_balances` habria dicho "nada que hacer" el dia del corte (el v2 arranca en cero), y el corte habria pasado sin que nadie mirara un solo saldo. El requisito es la **UNION** de lo que el negocio tiene y lo que esta cargado: un saldo cargado y sin firmar es un saldo que hay que firmar. Los dos comandos (el checklist y la puerta del arranque) leen **la misma verdad**, no dos copias.

**LAS CIFRAS DEL LEGACY, VERIFICADAS UNA POR UNA** (esta tabla se comprobo contra el legacy, no de memoria): `stock` sale de `product_to_store.quantity_in_stock` (un CONTADOR, y el legacy lo descuadra: al borrar una factura el stock se devuelve a mano y sin transaccion); `customer_balance` sale de `customer_to_store.balance` + `.due`, **DOS columnas sin signo**, y en el v2 el saldo es **una cantidad con signo y de sentido contrario**: `v2 = due - balance`; `supplier_balance` sale de `supplier_to_store.balance` (con signo) y se acota a `max(0, ...)` porque el v2 no representa el anticipo; `cash` sale de `bank_account_to_store`, que **no tiene columna de saldo**: es `(deposit + transfer_from_other) - (withdraw + transfer_to_other)`.

**CARGAR Y FIRMAR SON COMANDOS, NO `tinker`**: `ops:import-opening-balances` (un CSV por tienda, o todo el fichero o nada) y `ops:certify-opening-balances` (que exige `--confirm`: una firma no se da por accidente, y NUNCA certifica un saldo que no esta cargado — certificar un cero es justo las dos verdades que el corte evita). El `--json` del checklist es **un JSON y nada mas**, y es la evidencia que se archiva con el acta.

**LA GUIA Y LA CARTA**: la guia dice que se puede y que no en la ventana de 30 dias, la regla de que no se mezclan bases, quien hace que, el guion del dia del corte paso a paso y la nota de evidencia del apagado (`SYNC_ENABLED=false` en el `.env` del maestro legacy → `sync.php` responde 403, verificado en `sync.php:33-35`; y `SYNCHRONIZATION=false` en cada terminal, verificado en `_inc/model/cron.php:246`). La carta la escribe el mantenedor y la envia el cliente.

### Lo que queda abierto, con nombre

- 🔴 **LA FIRMA ES EL ACTA, NO LA CARGA**: las cifras quedan en `opening_balances`, pero el estado OPERATIVO del v2 se deriva de hechos. La caja tiene camino (la partida del cajon) y la deuda del cliente tiene uno (el `adjustment` del mini-libro), pero **el STOCK no tiene ninguno** (un lote lo crea una compra o una transferencia) y **el credito a favor del cliente tampoco** (el `adjustment` suma el valor absoluto). **Sin eso, el v2 arranca con los saldos certificados y el estado operativo en cero.** Es el hueco mas grande que queda y el dia del corte lo necesita: cerrarlo exige decisiones de DOMINIO (a que valor entra el lote inicial; si el saldo con signo del cliente es un `adjustment` nuevo), que son del mantenedor.
- 🔴 **El `max(0, balance)` del proveedor no traslada el anticipo**: lo que el legacy pagado de mas no existe en el v2. Esta escrito en la tabla de procedencias, pero hay que decirlo en voz alta el dia del corte.
- 🟡 **La importacion no borra ni sobrescribe**: un duplicado se salta y se dice; corregir una cifra cargada es una DECISION, no un comando.
- 🟡 **Sin `--store`, el checklist imprime todas las tiendas activas**: la evidencia de una tienda sale de un JSON con todas. No se pidio un `--store` para el checklist.
- 🟡 **La ventana de 30 dias no tiene ninguna puerta tecnica en el legacy**: es una regla operativa (consultar, no vender) mas el apagado del `sync.php`. Y el `SYNC_LEGACY_ADAPTER_ENABLED` del v2 sigue apagado: el corte no depende de el.
- 🟡 **La firma necesita un usuario del v2** (`certified_by` es FK a `users`): quien firma tiene que tener su usuario creado y con acceso.

### F3-15 — Los saldos certificados LLEGAN al estado operativo (PR #195)

La unidad que faltaba para que el corte sea de verdad mecanico: **la firma es el ACTA, no la CARGA**. Las cifras quedaban en `opening_balances` y el v2 se deriva de hechos, y el **stock no tenia camino** (un lote lo crea una compra o una transferencia) ni **el credito a favor del cliente** (el `adjustment` del mini-libro suma el valor absoluto). Sin esto, el v2 **arranca con los saldos certificados y el estado operativo en cero**.

**LA CIFRA CERTIFICADA DEL STOCK SON DOS NUMEROS** (cantidad y valor), porque el legacy solo tiene el CONTADOR: no tiene valor del inventario, y el coste unitario sale de `valor / cantidad`. El `amount` de las otras tres familias es dinero, asi que el del stock paso a ser el VALOR y el stock gano su propia columna de CANTIDAD, con la coherencia del esquema (el stock la exige y las otras tres la prohiben, como los CHECK de `kind` que ya existian).

**EL LOTE DE APERTURA** lleva la cantidad y el coste unitario certificados, con un **`origin` INMUTABLE de nacimiento** (un lote sin origen no se puede auditar, y NO es un `status` mutable: ADR-0004). La inmutabilidad la vigila un **trigger de PostgreSQL**, como el de los eventos fiscales.

**EL MOVIMIENTO DE APERTURA** del mini-libro lleva el importe **con signo** (positivo = el cliente debe) y un tipo nuevo (`opening`): el `adjustment` suma el valor absoluto, y un ajuste no significa "saldo de apertura". Y el **asiento** replica el criterio del saldo de apertura de la caja (misma familia de cuenta, mismo "sin cuenta donde asentar no hay saldo"), con un indice unico que hace la idempotencia a nivel de base.

**EL DESFASE DEL ASIENTO SE DICE, NO SE REESCRIBE**: aplicado un saldo y certificado despues otro, el lote y el movimiento se escriben pero el asiento conserva el neto viejo → el estado operativo con una cifra y el libro contable con otra, **en silencio**. Eso es exactamente las "dos verdades" que la unidad existe para matar. Un asiento es un hecho, y corregirlo es una **decision del mantenedor** (un asiento de correccion, o rehacer el corte): el comando **compara, imprime las dos cifras y sale con codigo 1**.

### Lo que queda abierto, con nombre

- 🔴 **EL ASIENTO DE APERTURA NO SE REESCRIBE**: corregir el desfase queda escrito en la guia como decision del mantenedor. No hay mecanismo de asiento de correccion: inventarlo es dominio de otra unidad.
- 🔴 **EL SALDO DEL PROVEEDOR Y EL DE LA CUENTA BANCARIA NO TIENEN CAMINO al estado operativo**: no hay libro de proveedores y el saldo se deriva de los hechos. El comando lo dice y queda en el acta. (El stock y los clientes ya lo tienen.)
- 🔴 **EL `amount` DEL STOCK QUEDA EN CERO TRAS LA MIGRACION**: el legacy no tiene el valor del inventario, asi que hay que **recertificar** el stock antes de aplicar. La migracion lo dice en la nota del saldo.
- 🟡 **La correccion del redondeo del coste unitario** del lote (0.0001 por producto).
- 🟡 **El anticipo del proveedor** (el `max(0, ...)` ya esta escrito y es deuda).
- 🟡 **El contador del stock del legacy descuadra** (sin transaccion al borrar una factura): por eso el valor lo certifica la direccion financiera del cliente y no sale del legacy.
- 🟡 **Engram resuelve el proyecto por el cwd del servidor**, que en esta maquina es el legacy `pos_moderno`: un `mem_save` sin `project` explicito aterriza en el repo equivocado.

### F3-16 — El demo factura: el canal propio sembrado y la venta de prueba con su comprobante (PR #197)

**EL DIAGNOSTICO TENIA MATIZ**: los entornos de emision **si** estaban sembrados (5, uno por perfil). Lo que estaba roto eran los **banderas fijos** (`is_testing = true`, `is_production = false`): un despliegue en `production` **no resolvia canal** ("no hay canal por el que emitir"). Y el `ops:smoke-sale` ponia la emision **apagada a mano** → el checkout **nunca abria el outbox** → la venta reservaba el numero y **no dejaba borrador**: 4 ventas, 8 reservas, **0 documentos**. Sus comprobaciones dan verde porque **miran la reserva, no el comprobante**.

**LO QUE HACE**:
- Los seeders siembran el canal: el proveedor (tipo `printer`, el ROL DUAL) y el entorno con los **banderas del despliegue** que declara `fiscal.environment` (un interruptor de entorno invalido es un error en la siembra, no un "por defecto"), mas el **destino `lan_agent`** del demo con lo que el renderer consulta (perfil, CP850, 120 caracteres, QR si, 512 bytes) y `auto_print` encendido. Todo con `upsert` sobre claves naturales.
- La venta de prueba **SIGUE EL INTERRUPTOR** del despliegue, no un `false` a mano: con la emision encendida hace la anatomia COMPLETA, y en el MISMO orden que la caja (borrador dentro de T1 → T2 fuera de la transaccion → ticket encolado despues de T2).
- Sus comprobaciones **AFIRMAN EL COMPROBANTE**: el borrador existe, el documento queda emitido, su numero es **EL RESERVADO** (ni se quema ni se renumera: el documento lleva su `reservation_id`) y su numero de control tambien. Y el **ticket se encola** contra el unico destino activo, para que el agente LAN se pueda probar de extremo a extremo contra el demo.

**El harness**: `migrate:fresh --seed` en verde · `ops:smoke-sale` sale con **codigo 0** y nombra el comprobante emitido (`serie-0011`, control `00-00000001`, reserva #1) y el ticket encolado · `ops:opening-balances-checklist` sale con **codigo 1**, y **sale bien**: su codigo de salida **es el veredicto**, y el demo no tiene saldos certificados (certificar es un acto humano de la direccion financiera del cliente, y un saldo sembrado no puede venir certificado).

### Lo que queda abierto, con nombre

- 🔴 **EL CHECKLIST DEL CORTE NO VERDE EN EL DEMO**: falta el **acto** de la certificacion (cargar los saldos del legacy y firmarlos), no el codigo. Sin ese acto, el ensayo del corte con el demo no llega al verde.
- ⚠️ **EL COMPROBANTE VENEZOLANO NO CABE EN UNA TERMICA DE 42 CARACTERES**: la referencia de la providencia mide 119 caracteres y el papel la imprime con "Emitido conforme a" delante. El destino del demo declara **120** (como el doble de pruebas); el ancho real lo declara **la impresora de la tienda**, y el corte del papel es del mantenedor.
- **El destino del demo es de DEMOSTRACION**: su `printers` no es el de una impresora de verdad.
- **`PosFixture` NO siembra el destino del demo, a proposito**: las pruebas de impresion declaran sus propios destinos (el encolado no elige); meterlo rompia cinco pruebas por ambiguedad, no por verdad. Esta escrito en el fixture.
- **El destino `lan_agent` LLEVA endpoint** (`tcp://demo-impresora.local:9100`): lo exigia el CHECK `print_targets_endpoint_admitted`, y es una **declaracion que el servidor nunca marca** (el agente es quien conoce la impresora).

### F3-17 — El proveedor y la cuenta bancaria llegan al estado operativo (PR #199)

De las **cuatro** familias de saldos certificados, **dos no tenían camino**: el proveedor (su deuda es un saldo **DERIVADO** de las compras, sin libro: una cifra certificada se perdía en la siguiente compra) y la cuenta bancaria. Con esto, `sinCamino()` **desaparece**.

**EL LIBRO DEL PROVEEDOR**: movimientos por proveedor, como el de los clientes, con el importe **CON signo** (positivo = la tienda debe), y la derivación de `SupplierService::balance()` **lo suma**. Con eso la cifra certificada **sobrevive a la siguiente compra** y el cache del bridge (`supplier_stores.balance`/`due`) se refresca **desde la verdad**. El **anticipo** queda registrado con su signo y la deuda sigue siendo `max(0, saldo)`: un anticipo no es una deuda, pero tampoco es un error que no exista. **Esto revierte la decisión de F3-04** ("no hay libro de proveedores y no se inventa"): lo pide el contrato del mantenedor.

**EL ASIENTO**: la cuenta `liability` del plan lleva el **agregado** (como el `receivable` de los clientes) y la caja va a la cuenta `cash` de **cada cuenta bancaria**. **Y el contrato de la unidad se equivocaba**: decía que "la cuenta bancaria no tiene saldo propio" y pedía una entrada por tienda; es **falso** — `bank_account_stores.account_code` es la cuenta contable de la cuenta bancaria en esa tienda, y el movimiento bancario la mueve. La decisión cambió a **una entrada por cuenta de efectivo**, con la caja del plan como reserva cuando la cuenta no declara cuenta propia. **El hecho manda sobre el contrato.**

**APLICAR DOS VECES NO DUPLICA NADA**: la segunda aplicación dice `Aplicados: 0 | Ya aplicados: 1 / 1 / 1 / 2`, y el conteo no cambia (1 lote de apertura, 1 movimiento de cliente, 1 movimiento de proveedor, 5 asientos, 10 líneas). Y el desfase se sigue **diciendo** (código 1), sin reescribir el asiento: un asiento es un hecho.

### Lo que queda abierto, con nombre

- ⚠️ **El pago al proveedor AUN NO se registra como movimiento**: el enum del tipo del libro está cerrado en `opening`, así que el hueco (d) de F3-04 **sigue abierto** (cambia su razón, no su cierre).
- ⚠️ **El desfase del asiento**: se dice y sale con código 1; corregirlo sigue siendo una **decisión del mantenedor**.
- 🔴 **GitHub Actions CAIDO** (incidente abierto, "investigating - critical"): la CI de este PR **no pudo correr**, y no es por el PR. La puerta se cruzó **en local** (la suite entera, con PostgreSQL 17), y el PR lo dice.

### F3-18 — Un E2E del flujo del cajero, en un navegador de verdad (PR #201)

El repo **no tenia E2E**, y la CI ya habia cazado un defecto que **solo existia en el navegador**: el finder de Inertia buscaba `resource_path('js/Pages')` con P mayuscula y el repo tiene `resources/js/pages` en minuscula → **en Linux la aplicacion no renderizaba nada**. Un E2E del cajero es lo que convierte ese tipo de defecto en algo que se ve **antes** del go-live.

**Y EL E2E ENCONTRO UN P0 QUE LA SUITE DE PEST NO PUEDE VER POR CONSTRUCCION**: el token del CSRF salia del `meta` de la pagina, que es del **documento cargado**; una navegacion de Inertia cambia el cuerpo pero **no su `meta`**, y **entrar regenera la sesion y su token** → **toda escritura de la aplicacion recibia un 419** en cuanto el cajero se movia por ella (abrir la caja del dia, cobrar un cliente, registrar un gasto). Y **Laravel desactiva el middleware de CSRF en las pruebas** (`runningUnitTests()`), asi que la suite de Pest **no podia** verlo: solo un navegador lo ve. El token sale ahora de la **cookie `XSRF-TOKEN`** (que el servidor escribe en cada respuesta) y viaja en `X-XSRF-TOKEN`: la misma via que usa Inertia.

**EL E2E HABLA CON EL SERVIDOR DE VERDAD**: el `webServer` de Playwright levanta `php artisan serve` y espera a que responda, y el log del servidor real muestra las peticiones del navegador (`/caja/cobrar`, `/caja/dia/abrir`, `/ventas`, `/ventas/1`). Un mock no seria un E2E.

**LA CAJA DEL DIA ABIERTA ES LA PRECONDICION REAL, y el E2E la AFIRMA por las dos caras**: sin ella, el cobro **se rechaza** con su motivo (el defecto que aparecio al probar el F3-13); con ella, el cobro **entra**. Y se abre **por la pantalla**, que es el camino de verdad y ademas el que protege el arreglo del CSRF.

**LOS SELECTORES SON `data-testid`, NO TEXTO** (14, los minimos del flujo): el copy esta en el catalogo y el idioma por defecto es `es`, asi que un selector por texto es un selector **fragil y que cambia con el idioma**. Y el rechazo se compara con el **catalogo que entrego la aplicacion**, no con un texto escrito en el test.

**LA BASE DEL E2E ES SUYA** (`pos_moderno_v2_e2e`): el E2E **nunca** contra la base de desarrollo — si alguien lo corre en local y le borra la base de desarrollo, el E2E habria destrozado el trabajo del dia.

**LA CI** gana un job con los mismos servicios, `npx playwright install --with-deps chromium`, y **si falla se suben las trazas y las capturas** (que es donde se ve por que fallo).

**Suite**: 1 135 tests en verde; el E2E **verde dos veces seguidas** (y siete en total), y **sin esperas**: los plazos son condiciones, no descansos.

### Lo que queda abierto, con nombre

- 🔴 **LA CAJA NO TIENE ENLACE EN EL MENU**: se abre por URL (como un terminal). El enlace es una **decision de interfaz**, no del E2E.
- 🟡 El E2E corre **solo en Chromium** (recursos) y **solo con la emision ENCENDIDA**: el caso "emision apagada" lo cubre la suite de Pest, no el navegador.
- 🟡 El `meta csrf-token` de la blade **ya no lo usa nadie** (la app lee la cookie): se puede quitar en otra unidad.
- 🟡 La semilla del E2E **no deja una caja del dia abierta**: la abre el propio test (por eso la primera prueba puede afirmar el rechazo).
- 🟡 El `TRUNCATE` del test nuevo toca el mapa de traduccion (la semilla escribe filas con `legacy_column = '*'`): sin limpiarlas rompia el test del esquema de sync.

### F3-19 — El mostrador ofrece la caja del dia (PR #203)

El layout del mostrador es *"la pantalla COMPLETA, sin navegacion lateral"*: desde `/caja` **no se llegaba a la caja del dia**, y cuando el cobro se rechazaba con *"La caja del dia no esta abierta"* (el defecto que aparecio al probar el F3-13) el POS **pintaba el texto y nada mas**. El enlace existia, pero en el menu del backoffice: habia que un salto de ida y vuelta para abrir la caja con la que se cobra.

**LOS PROPS DE LA CAJA LO DICEN**: `register_open` (el dominio) y `can_open_register` (el Gate del servidor, con el permiso `cash_day.open`). No es un dato de adorno: es lo que permite que el mostrador **avise antes de cobrar**.

**EL AVISO, CON ENLACE**: cuando la caja del dia **no** esta abierta y el usuario **puede** abrirla, el mostrador muestra un aviso con un enlace a `/caja/dia`. Y si **no** puede abrirla (le falta el permiso), el aviso es solo texto, sin enlace: **un enlace que no lleva a ningun sitio es una trampa**. Dos claves de copy, no una: el aviso sale siempre, el enlace solo con permiso.

**Y EL E2E ABRE LA CAJA DESDE LA CAJA**: el helper deja de saltar por el menu del backoffice y abre la caja **desde el propio mostrador** (el aviso → el enlace → el formulario → abrir). El log del servidor real lo dice:

```
/caja → /caja/dia → /caja/dia/abrir → /caja/dia → /caja (sin aviso)
/caja/cobrar → RECHAZADO (sin caja)  ·  /caja/cobrar → ACEPTADO (201)
```

**Suite**: 1 140 tests en verde; el E2E en verde **tres veces**.

### Lo que queda abierto, con nombre

- 🟡 **EL AVISO NO DISTINGUE "NO ABIERTA" DE "CERRADA"**: un dia cerrado ensena el mismo aviso, y el enlace lleva a la pantalla del dia, donde no se puede abrir (reabrir es `cash_day.reopen`, otro permiso). El prop mas fino (`register_state`) es la mejora pendiente.
- 🟡 **EL E2E NO SABE SI EL CATALOGO DE SU BASE ES EL DEL CODIGO**: `isPrepared()` mira al cajero, al efectivo y al numero de cajas, **no al copy**. Anadir una clave al catalogo obliga a un `migrate:fresh --seed` a mano en local (la CI siembra siempre, asi que la CI no lo sufre). Se topo en flesh and blood: el E2E fallo con *"El catalogo no tiene la clave 'pos.register.notice'"*.
- 🟡 **EL CUERPO DE UN ISSUE O UN PR VIA EL ARNÉS DE POWERSHELL**: PowerShell 5.1 decodifica el stdout de un proceso con la pagina de codigos de la CONSOLA (437), no con UTF-8, y los acentos y el emoji viajan como `â` y `∡ƒôì`. El camino que funciona: **PHP escribe el JSON en un fichero** (`json_encode(..., JSON_UNESCAPED_UNICODE)`, el emoji inyectado como bytes) **y PowerShell postea los BYTES de ese fichero**; el read-back se compara en PHP. Los cuerpos de esta cadena se compararon byte a byte: identicos.

### F3-20 — El asiento de correccion: un hecho corregido es otro hecho (PR #205)

La deuda que F3-15/F3-17 dejaron escritas — *"corregirlo queda en la guia como decision del mantenedor"* — ya tiene decision: **un asiento es un hecho y no se reescribe; la correccion es un ASIENTO NUEVO**.

**EL ASIENTO DE CORRECCION LLEVA EL DELTA**: el tipo es **nuevo en el catalogo** (`ledger_entry_types` es una TABLA: se siembra una fila; no es un cambio de esquema), las lineas son **las mismas cuentas** con el delta, y el asiento **referencia** al que corrige (`reference_type='ledger_entry'`: el hecho que origina el movimiento es *el asiento que corrige*, y por eso la familia se puede sumar). La contrapartida **se lee de las lineas del asiento de apertura**, no del plan: el espejo es exacto aunque el plan cambie despues.

**UN COMANDO APARTE**: `ops:correct-opening-balances --store=<id> --reason="..." --confirm`. El aplicador **sigue siendo idempotente** (lo aplicado, aplicado) y el comando de correccion es el que hace el delta. **La correccion pide MOTIVO**, como la anulacion y la reapertura: una correccion sin motivo es un cambio de hecho sin explicacion.

**LA FAMILIA SE MIDE POR LA SUMA** (el asiento de apertura + sus correcciones) sobre la **cuenta ancla**, y **con signo**: la comparacion de `main` era por importes (magnitudes), asi que una familia cuyo neto pasaba de +150 a -150 era **invisible**. Despues de corregir, el desfase es CERO y el comando de comprobacion sale con codigo 0.

**El ciclo completo, en el harness**: aplicar → certificar un saldo mas → el comando dice *"los asientos suman 30.0000 y la linea neta es 37.0000"*, dice **como** corregirlo y sale con **codigo 1** → la correccion escribe el delta con su motivo → **codigo 0**, y el libro cuadra (30.0000 + 7.0000 = 37.0000 = la linea neta certificada).

### Lo que queda abierto, con nombre

- 🔴 **EL ESTADO OPERATIVO DE UN SALDO TARDIO NO SE AJUSTA**: el lote de apertura y el movimiento del mini-libro son **UNO por par (tienda, entidad)**, asi que un saldo certificado despues para una entidad **que ya tiene su hecho** se dice "ya aplicado" y **no se toca**: el lote conserva la cantidad y el valor viejos. Esta unidad cierra el desfase del **LIBRO CONTABLE**, no el del **ESTADO OPERATIVO**. Son **dos desplazamientos distintos**, y quien mide tiene que mirar los lotes y los mini-libros, no solo los asientos.
- 🟡 **UN PLAN INCOMPLETO HACE FALLAR LA APLICACION** (tambien la previsualizacion): la comprobacion del desfase necesita la cuenta ancla, y sin ella no hay cifra que comparar.
- 🟡 **LA GUIA TENIA DOS FILAS MENTIRAS** (§4.8: "NO hay camino" para el proveedor y la cuenta bancaria): la F3-17 ya lo habia cerrado y la guia seguia diciendo lo contrario.
- 🟡 **EL HARNESS APAGA LA TIENDA DE DEMOSTRACION**: trae 12 requisitos sin certificar por diseño (certificar es un acto humano) y la puerta del arranque mide las tiendas **activas**.

### F3-21 — El dominio habla codigos (PR #207)

El dominio lanzaba `RuntimeException` **pelada** (y **no habia ni una clase de excepcion en la aplicacion**: 412 `throw`, 102 `catch`), con la frase en castellano **dentro del codigo**. El borde la reenviaba tal cual al `errorMsg` del 422: el usuario leia **castellano compilado**, que no se traduce, no se revisa y no se busca.

**EL DOMINIO HABLA CODIGOS**: una clase base (`DomainException`) con un **codigo estable** (`domain.cash_day.ya_abierta`) y sus **parametros**, y **la frase no vive en el dominio** (vive en el catalogo, que es donde vive todo el copy desde el F3-13). El **respaldo** es un diagnostico, no copy: `[domain.cash_day.ya_abierta] store=7 date=2026-12-03`.

**LA RESOLUCION ESTA EN UN SOLO SITIO** (`DomainErrorResolver`, en `app/Support/Domain/`, no en `app/Http/`: lo usan tambien la cola de impresion y los comandos, y un `app/Print` que dependa de `app/Http` seria una inversion de capas). Los 47 sitios delegan en el.

**EL `catch` TIPADO VA ANTES DEL GENERICO** en los 96 del borde y los 7 de los comandos: con el orden equivocado la excepcion tipada cae en la generica y el codigo se pierde. Un escaner lo vigila.

**Y UN CODIGO NO SEMBRADO SALE COMO CODIGO** (visible, nunca vacio) y el escaner lo avisa.

**Suite**: 1 159 tests en verde.

### Lo que queda abierto, con nombre

- 🔴 **EL MOTIVO DEL FALLO FISCAL SIGUE EN CASTELLANO** (`fiscal.message` y la auditoria de `fiscal_issuance_failed`): el corredor de emision atrapa `Throwable` y copia el mensaje; `FiscalIssuanceCoordinator`, `FiscalProviderResolver` y `LocalPrinterProvider` **no** estan convertidas. **Lo ve el cajero.**
- 🔴 **LAS CLASES DE DOMINIO QUE NO LLEGAN A LOS 47 `errorMsg`** (compras, gastos, ingresos, banca, cuotas, devoluciones, contingencias, transferencias, saldos de apertura) siguen con su frase en el codigo: para esos caminos no son copy de interfaz. Conversion pendiente de otra unidad.
- 🟡 **EL CATALOGO NO ESTA SEMBRADO EN LA SUITE** (deuda de F3-13b, sigue viva): por eso las pruebas que afirman el mensaje **siembran el catalogo** en su `beforeEach`. Sin esa siembra, la CI (que siembra la base) y el run local (que no) darian cosas distintas — y la primera CI de esta unidad salio ROJA por eso, y se arreglo en un segundo commit del MISMO PR.

### F3-22 — El saldo tardio tambien llega al estado operativo (PR #209)

Habia **DOS desplazamientos distintos** y solo se cerraba uno. Si tras aplicar los saldos certificados **se certificaba uno mas**, el comando decia "ya aplicado" y **no tocaba nada**: el lote de apertura y el movimiento del mini-libro son **UNO por par (tienda, entidad)**, asi que el lote conservaba la cantidad y el valor viejos → **el stock quedaba corto y el cliente no podia vender lo que tenia**. La F3-20 arreglo el desfase del **LIBRO CONTABLE**; este, el del **ESTADO OPERATIVO**.

**LA CERTIFICACION ES LA UNIDAD DE APLICACION**: el lote y los dos mini-libros llevan la **referencia** a la certificacion que los produjo (`opening_balance_id`, FK real) y la idempotencia se apoya en la base por **(tienda, entidad, certificacion)**. Sin esa referencia el aplicador no sabe **que aplico**, y la idempotencia se cae.

**LA ENTIDAD TARDE LLEGA COMO OTRO HECHO, NUNCA COMO UNA MODIFICACION**: un lote de apertura **mas** o un movimiento de mini-libro **mas**. Un lote es un hecho: el FIFO lo consume y `available` es una columna GENERADA, y tocar las cantidades de un lote ya consumido corrompe el inventario valorado.

**LA CORRECCION ES ATOMICA ENTRE EL ESTADO OPERATIVO Y EL LIBRO**: el comando escribe **el hecho Y el asiento de correccion** en la **misma transaccion** — o entra el estado operativo y el libro, o no entra ninguno. Un estado operativo corregido con un libro sin corregir es **la mitad de la verdad**.

**Y EL AVISO DISTINGUE LOS DOS DESPLAZAMIENTOS** (el del estado operativo y el del libro) y dice como se corrige cada uno. Los **dos deltas coinciden**: 77.0000 = 7.0000 + 70.0000.

**Suite**: 1 168 tests en verde.

### Lo que queda abierto, con nombre

- 🟡 **CAMBIAR LAS CIFRAS DE UNA CERTIFICACION YA APLICADA NO TIENE CAMINO**: el comando lo dice, pero el camino es una **decision del mantenedor** (una certificacion no se re-certifica y la carga no sobrescribe).
- 🟡 **EL APLICADOR NO AUDITA**: la correccion anota `opening_balance.applied`, pero el aplicador, que escribe el lote y el movimiento en la primera corrida, no deja rastro en `audit_logs`.
- 🟡 **LA PUERTA DEL ARRANQUE NO MIRA EL ESTADO OPERATIVO**: `ops:check-opening-balances` comprueba las certificaciones, no que los hechos esten al dia.
- 🟡 Sigue en pie el **redondeo del coste unitario del lote** (0,0001 por producto) de la F3-15: por eso la comparacion con la certificacion va por la cantidad.

### F3-23 — La guia de despliegue, y un comando que comprueba que el despliegue esta listo (PR #211)

El README decia, en una linea, "Lo que falta para verlo en produccion": un VirtualHost, el build, la base migrada y sembrada, el `APP_KEY`, el **trabajador de la cola** y el **planificador**. Eso es una lista de pendientes, **no una guia**: quien la siga no sabe en que orden, con que comprobacion, ni que trampas hay.

**LA GUIA** (`docs/guia-de-despliegue.md`): los requisitos (PHP 8.2+ con sus extensiones, **PostgreSQL 17 — no SQLite**, Redis 7, Node para el build, un servidor web con TLS) · la instalacion paso a paso · la configuracion (las claves del `.env` que importan y **por que**) · los **servicios que tienen que correr** (el web, el trabajador de la cola, el planificador) · el agente LAN (enlazado, y con el hecho de que su canal **exige TLS**) · el corte con el legacy (enlazado) · la verificacion · el rollback. Y **enlaza** las otras guias en vez de repetirlas.

**Y UN COMANDO QUE COMPRUEBA EL DESPLIEGUE** (`ops:check-deployment`, 19 comprobaciones): sale con codigo 0 si esta listo y **nombra lo que falta** si no (los comprobantes son el codigo de salida, como en `ops:check-opening-balances`).

**LAS TRAMPAS, ESCRITAS**: el `APP_URL` (de el salen el **QR** y el enlace publico de la entrega: uno mal puesto es un QR que no lleva a ninguna parte) · el `APP_KEY` (cambiarlo invalida sesiones y cookies) · el horario del **servidor** (la fecha de negocio la resuelve la **tienda**, que es dato) · la cola sin trabajador (los correos de la entrega y los trabajos de impresion **no salen**) · el planificador sin correr (no se barrean leases, no se emite lo pendiente, no se entrega) · el manifiesto (sin el, las paginas no renderizan) · el agente (su canal exige TLS y su certificado tiene que ser valido para ese nombre: el agente **no** desactiva la validacion, nunca) · `storage` escribible · `MAIL_MAILER=log` **no envia correo** (el acuse diria "sent" sin que nadie lo recibiera).

**Y LOS INTERRUPTORES AVISAN, NO FALLAN**: encenderlos es decision de una persona, no de un script. Y el comando **no finge**: del trabajador y del planificador solo dice que estan **configurados** y como se arrancan; de que esten vivos no puede saber, y no lo afirma.

**La guia CORRIGE al README**: `bcmath` y `curl` no son requisitos (son recomendaciones) y la extension PECL `redis` no hace falta (la app usa `predis`).

### Lo que queda abierto, con nombre

- 🔴 **EL COMANDO NO VE LOS PROCESOS VIVOS**: el trabajador de la cola y el cron del planificador los mira el operador (`systemctl`, `crontab`).
- 🔴 **EL CERTIFICADO TLS ES DEL AGENTE**: que sea valido para el nombre, y que el agente no desactive la validacion, lo dice la guia; desde el servidor no se puede comprobar.
- 🟡 **LA BASE SEMBRADA NO SE COMPRUEBA**: «hay al menos una tienda» fallaria en una base recien migrada sin sembrar. El requisito es `migrate --seed`, y esta documentado.
- 🟡 **UNA URL DE PRODUCCION MAL ESCRITA (una errata) NO SE DETECTA**: el comando solo reconoce el valor de ejemplo y la forma de la URL.

### F3-24 — El motivo del fallo fiscal, en codigo (PR #213)

Es el **unico texto en castellano que VE EL USUARIO**. Las clases fiscales lanzaban `RuntimeException` con la frase en el codigo (`"El perfil fiscal X no tiene ningun entorno de emision"`), el corredor de emision atrapa `Throwable` y **re-lanza el original**, y ese mensaje viaja por la API al POS, que lo pinta tal cual. El cajero leia castellano compilado, en una aplicacion cuya i18n es **el catalogo**.

**EL `catch (Throwable)` VA DETRAS DEL `catch (DomainException)`**: el generico es mas ancho que cualquier excepcion, y lo que se re-lanza es **la tipada** (un envoltorio perderia el codigo). Y lo que no es del dominio se envuelve en `domain.fiscal.fallo_inesperado`, para que el motivo que ve la persona sea **siempre texto de catalogo**.

**LO QUE VE EL CAJERO ES EL TEXTO DEL CATALOGO**: la API responde el `errorMsg` **resuelto** (el POS no se toca: ya lo pintaba) y el catalogo crece en los dos idiomas.

**LA AUDITORIA GUARDA EL CODIGO, NO LA FRASE**: el `fiscal_issuance_failed` registra el codigo y sus parametros —una auditoria es un registro de maquina, y un texto en castellano dentro de un `jsonb` no se puede consultar— y la venta **no** lleva el motivo en ninguna columna: el motivo es el codigo.

**Y SE CONVIRTIERON DIEZ CLASES, NO CUATRO**: el contrato nombraba cuatro, pero el camino de la emision llama a otras que seguian con la frase (`FiscalIssuanceService`, `ControlNumberGenerator`, `FiscalDocumentParties`, `PublicReceiptToken`, `SaleFiscalStatus`, `StoreFiscalProfileResolver`). Sin ellas, el cajero seguia leyendo castellano compilado **por otra puerta**.

**El escaner mira el DOMINIO ENTERO**, no una lista, y solo los `catch (Throwable)` que **propagan** el fallo (los que se tragan a proposito —la entrega, el marcado, la auditoria— no son hallazgos).

**Suite**: verde (los tres jobs de la CI).

### Lo que queda abierto, con nombre

- 🔴 **LAS CLASES FISCALES QUE NO LLEGAN AL `errorMsg` SIGUEN CON SU FRASE**: la contingencia, las notas de credito, el outbox, la plantilla del comprobante, la entrega (fuera de alcance por decision), la resolucion de credenciales (la consola) y la regla del consumidor final. **35 `throw` con literal** en total (2 ya en ingles). Es copy de otra pantalla: conversion de otra unidad.
- 🟡 **EL `detail` DEL FALLO QUE NO ES DEL DOMINIO ES TEXTO LIBRE**: viaja en los parametros y **no lo ve la persona** (la frase del catalogo no lo usa). Es un diagnostico, no copy, pero no se puede consultar como el codigo.
- 🟡 **LAS FILAS DE AUDITORIA ANTERIORES NO TIENEN CODIGO**: la pantalla de la venta las lee y **no enseña motivo** (la verdad: no hay frase que enseñar).
- 🟡 **EL FALLO FISCAL NO ES UN 422**: el cobro responde **201** con `fiscal.message`. Es deliberado (un fallo fiscal no puede hacer perder una venta) y no se toca el contrato de la API.

### F3-25 — D9: el escaner vigila el copy de las expresiones, y el coste del catalogo queda medido (PR #215)

Dos cosas que el repo nombro y que no viginaba nadie. (a) **D9**: el escaner de la interfaz veia el copy de los **atributos** del JSX, pero no el de las **expresiones**: un literal de copy en un objeto de JavaScript (`{ label: 'Cuentas por cobrar' }`) no lo veia nadie y volvia sin avisar. (b) **El coste del catalogo**: el catalogo entero viajaba en el prop compartido de Inertia en **cada pagina**, y **crecia con cada unidad** que anadia claves: nadie lo media y nadie lo vigilaba.

**EL ESCANER VE AHORA EL COPY DE LOS OBJETOS**: la **misma lista positiva** de props de copy que ya usaba para el JSX, pero tambien en los **objetos y arrays** de JavaScript. La regla que lo hace preciso: **en una prop de copy, un literal es un hallazgo** (el valor tiene que venir de `t(...)` o de una variable; una variable no se puede juzgar). Verificado: `{ label: 'Cuentas por cobrar' }` → **1 hallazgo** con fichero y linea; `{ type: 'active', method: 'GET' }` → **0**.

**Y LAS EXPRESIONES CONDICIONALES NO SE JUZGAN**: distinguir un literal de copy de un token tecnico dentro de un `cond ? 'a' : 'b'` es **adivinar**, y adivinar en un escaner es peor que no mirar (un `GET`/`POST` o un `active`/`inactive` son tokens, no copy). El limite queda **escrito** en el escaner y fijado por su test.

**Y LA MEDICION DIJO QUE EL COSTE SI ERA RELEVANTE**: el catalogo entero pagaba **23 052 B con gzip en cada pagina** (el **68 %** de la pagina del mostrador, que pesaba 34 098 B). Se partio **por el prefijo de la clave** (`common.`, `pos.`, `sales.`, `fiscal.`, `domain.`…), que ya existia: el prop compartido lleva el `common.*` y cada area viaja en `GET /i18n/{locale}/{area}`, con `ETag` y `Cache-Control`. **El copy paso de 23 052 a 2 424 B con gzip por pagina (−88 %), y la pagina de 34 098 a 13 489 B.** Las areas se declaran **en un solo sitio** (`resources/js/lib/i18n-areas.json`), que leen el navegador y el escaner.

**Y EL TECHO, CON SU MOTIVO**: 100 000 B de JSON · 25 000 B con gzip · **5 000 B en la pagina del mostrador** (el margen sobre lo que mide hoy es del 77 %). El techo es un test: el catalogo no puede crecer en silencio.

**Y EL CONTRATO DE LA F3-13a CAMBIO** (el catalogo ya no viaja entero, sino por area; sigue siendo **un idioma**) y quedo **escrito** en la guia y en el `AGENTS.md`, porque es un cambio de un contrato del mantenedor.

### Lo que queda abierto, con nombre

- 🔴 **EL SSR NO PIDE LOS PAQUETES**: `resources/js/ssr.jsx` renderizaria sin el copy de las areas. No se arregla aqui porque **no hay `bootstrap/ssr.js`** y la CI no construye esa entrada; queda escrito en el propio fichero.
- 🟡 **EL `common` SIGUE VIAJANDO EN LA PROP COMPARTIDA**: paga 2 424 B con gzip por pagina (el JSON de la prop se escapa en el HTML: cada comilla son 6 bytes). Servirlo como un area mas, con cache, dejaria la pagina en 11 065 B: son ~10 lineas.
- 🟡 **LA MEDICION DEL CATALOGO DEPENDE DEL IDIOMA**: el techo se comprueba en `en` y en `es` (el espanol pesa 1 552 B mas de JSON); un idioma mas largo tendria que revisar el techo.
- 🟡 **EL CAMBIO DE IDIOMA RECARGA LA PAGINA ENTERA**: es lo que exige la cache por idioma (el idioma va en la URL).
- ⚠️ **UNA MEDICION QUE CASI ME ENGANA**: la primera salio contaminada por el script de Ziggy (`BladeRouteGenerator::$generated` es un *flag estatico*: la primera pagina de un proceso lleva el script entero, ~20 KB mas) y el delta salia 9 358 en vez de 2 424. Hay que **resetear el flag antes de cada render**: esta en el test, y es la razon de que la cifra argumentada sea la buena y no la primera.

### F3-26 — El catalogo se siembra UNA VEZ en la suite, y la CI y el local dicen lo MISMO (PR #218)

Hoy, cada prueba que afirma un mensaje **siembra el catalogo en su `beforeEach`** (unas 380 filas x 2 idiomas por prueba). La CI **siembra la base** y el run local **no**: por eso la primera CI de la F3-21 salio **ROJA** (la prueba veía el codigo en local y el texto en la CI), y por eso el resultado de una prueba **dependia de como se ejecuto**. Eso no es una garantia: es una loteria.

**LA SIEMBRA VA EN EL PASO DE MIGRACION, NO EN UN `beforeEach`**: `Tests\TestCase` declara su sembrador, y el `migrate:fresh` que **ya** hacia `RefreshDatabase` corre con el: el catalogo queda **CONFIRMADO fuera de la transaccion** que envuelve cada prueba, **una vez por suite**. Sin conexion nueva, sin cirugia de traits, sin tienda de demostracion.

**Y LAS PRUEBAS QUE BORRAN LA BASE LO RECUPERAN**: las que vuelven a migrar y las que hacen `TRUNCATE` (el arnes de concurrencia) tienen que **volver a tener el catalogo**, y la vuelta vive **donde el borrado** (esos puntos van sin transaccion envolvente, asi que la vuelta queda confirmada).

**44 SIEMRAS POR PRUEBA QUITADAS**, en 27 ficheros ✅.

**Y QUEDA FIJADO QUE LA SUITE TIENE CATALOGO**: una prueba lo afirma, para que la diferencia entre la CI y el local **no pueda volver**.

**Suite**: el job `ci` en verde (la suite completa).

### Lo que queda abierto, con nombre

- 🟡 **EL MAPA DE TRADUCCION DEL SYNC NO ESTA SIEMPRE COMPLETO**: las pruebas del sync borran el mapa y escriben el suyo (3 filas); el mapa completo vuelve cuando el arnes o los tests de instalacion lo devuelven. El **catalogo del copy si esta siempre completo**.
- 🔴 **EL JOB `e2e` DE LA CI ESTA ROJO EN `main`**: `Error: El catalogo no tiene la clave 'pos.register.notice'` — **identico** en `main` y en este PR (deuda de la particion por area de la F3-25). El job `ci` de `main` estaba verde; el de este PR, verde.
- 🟡 **EL CAMINO POR HTTP TIENE 17 BASES PROPIAS**: cada servidor levanta y siembra la suya (~0,5 s cada una).
- 🟡 **TRES PRUEBAS PASABAN POR ACCIDENTE** (sin catalogo sembrado): una afirmaba el codigo en crudo, otra tropezaba con el `*` de la fila de tabla al caminar el mapa sembrado, y las que siembran para ver el texto. Las tres **afirman hoy** lo que el borde dice de verdad.

### El job `e2e` de la CI, ROJO en `main`, arreglado en su propio PR (PR #220)

La regla de la cadena es que **una unidad con la puerta en rojo se arregla en su propio PR**, y el rojo no se hereda. El job `e2e` estaba rojo en `main` (y **identico** en el PR #218) con `Error: El catalogo no tiene la clave 'pos.register.notice'`.

**LA CAUSA NO ERA LA BASE: ERA LA VIA.** La base del E2E **tenia el catalogo completo** (2 230 filas, la clave en `en` y en `es`). El fallo salia de `e2e/support/till.ts:150`, que leia el copy de **`props.i18n.translations`**; y desde la F3-25 (la particion por area) la prop compartida lleva **solo el `common.*`** → las claves `pos.*` no estan ahi. El navegador **ya pedia** `/i18n/es/pos`: **el E2E miraba en el sitio equivocado**.

**Y EL AGUJERO HONESTO QUE LA F3-25 DEJO ESCRITO**: `e2e/support/database.ts:147` → `isPrepared()` miraba el cajero, el efectivo y el numero de cajas y **daba el catalogo por bueno**.

**AHORA LA PUERTA ES HONESTA**: el E2E lee el copy **por el area, por el mismo recurso que pide el navegador** (si lo leyera por la base, compararia consigo mismo: leerlo por la pantalla es lo que **prueba a la aplicacion**) · y **comprueba que el catalogo de su base es el del codigo**, nombrando la clave que falta **con su area** y **como se arregla**:

```
[e2e] El catalogo de la base del E2E esta atrasado: faltan 1 clave(s) del catalogo del codigo (idioma 'es'). Se vuelve a sembrar.
[e2e]   - pos.register.notice (area 'pos')
```

Y si tras sembrar **sigue** faltando, el E2E **falla** diciendo que falta y como arreglarlo ✅ (no con un error generico ✅).

**Suite**: el job `ci` verde · el E2E verde **dos veces seguidas** ✅.

### Lo que queda abierto, con nombre

- 🟡 **`DeploymentReadiness` NO comprueba el catalogo**: una instalacion real con el catalogo atrasado sigue sin avisar. La clase ya sirve: es plug-and-play en la lista de comprobaciones.
- 🟡 **La comparacion es del catalogo RESUELTO** (idioma + respaldo): una clave que solo existe en el idioma de respaldo **no** se reporta como ausente (por diseño: la aplicacion si puede servirla).
- 🟡 **El E2E sigue cubriendo solo el area `pos`**: `cash` y `sales` se pintan en pantalla pero no se comparan con el catalogo.
- 🟡 **La preparacion cuesta un `tinker` extra** (~3-5 s) y el estado se lee con una **marca**, no con "el ultimo `{`": con objetos anidados ese truco partia el JSON ✅ (se detecto porque el mensaje salia como "no se pudo leer").
- 🔴 **EL `e2e` NO COMPRUEBA TODAS LAS AREAS**: el area `pos` es la que el flujo del cajero necesita ✅; las demas se pintan pero no se comparan ✅.

### F3-28 — El dominio habla codigos, ENTERO: las 35 frases que quedaban (PR #222)

Al dominio le quedaban **35 `throw` con una frase en castellano dentro** (2 ya en ingles). El criterio para convertirlos **no es "todo lo del dominio"**, sino **quien lee el texto**: una frase que una persona puede leer **en una pantalla** es **copy** y vive en el **catalogo**; una frase que **solo ve el operador en la consola** (o en el log) es un **diagnostico** y se queda, como el `detail` del que ya se sirve `domain.fiscal.fallo_inesperado`.

**EL RECUENTO, PARTIDO**: **25 de copy de pantalla** y **10 de diagnostico de operador**, nombradas una por una ✅ y **con el criterio escrito en el docblock de cada clase** (`@frases copy` / `@frases diagnostico`) ✅. Y el escaner lo comprueba: **una declaracion que no coincide con lo que la clase hace es un hallazgo** ✅.

**Y LA LISTA POSITIVA VIVE EN UN SOLO SITIO, Y EN LA APP**: `DomainErrorCode::diagnosticos()` la declara el propio codigo que la usa ✅; el borde (para enseñar el codigo y su `detail`) y el escaner la leen de ahi ✅.

**EL DIAGNOSTICO SE RESUELVE COMO EL CODIGO Y SU `detail`** (el `detail` es texto libre y **no se traduce**: traducirlo perderia el dato ✅), y el copy sigue saliendo del catalogo ✅.

**Y EL TEXTO DEL COMPROBANTE FISCAL NO ES COPY**: las plantillas (`ReceiptTemplate`, `ContingencyFormTemplate`) imprimen el documento y sus tokens son **datos del perfil** (F1 art. 8) → diagnostico ✅. La entrega en segundo plano → diagnostico ✅. La resolucion de credenciales (la consola) → diagnostico ✅.

### Lo que queda abierto, con nombre

- 📌 **LAS 114 FRASES DE LAS OTRAS 28 CLASES DEL DOMINIO SIGUEN EN EL CODIGO** (contabilidad 55, credito 18, inventario 9, compras 22, reportes 2, ventas 8). **Motivo**: el techo del catalogo (una puerta de la CI, fuera de alcance) no admite sus ~70 filas (149 filas ⇒ 105 607 B > 100 000 B). **Estan declaradas** en `DomainLiteralScanner::PENDIENTES`, con su motivo, y el escaner vigila que no crezcan.
- 📌 **EL ESCANER DEL DOMINIO SOLO MUEVE LA FRASE DE LAS CLASES DECLARADAS**: tiene dientes sobre las 10 clases convertidas y sobre cualquier clase nueva, pero las 28 pendientes son una lista conocida. El recorte solo baja cuando se conviertan.
- 📌 **LOS TESTS DE AISLAMIENTO PREEXISTENTES** (verificados en `main`): (a) `CatalogHttpJourneyTest` usa `token_csrf_de()`, que solo existe en `PosHttpJourneyTest` → ese fichero solo falla si corre sin el del POS; (b) `tests/Feature/I18n` antes de `tests/Feature/Accounting` en el mismo proceso → `accounts_code_unique` en los tests de saldos de apertura. En la CI no se sufre porque `Accounting` corre antes que `I18n` (alfabetico).
- 📌 **EL CATALOGO DE LA BASE DE PRUEBAS QUEDA ATRASADO HASTA UN `migrate:fresh`**: anadir claves obliga a migrar de nuevo en local; la CI siembra siempre.

**Suite**: verde (498 tests en la focalizada; los 2 fallos de aislamiento son preexistentes e identicos en `main`).

### F3-29 — Las 114 frases del dominio, y el techo que media la cosa equivocada (PR #224)

Al dominio le quedaban **114 `throw` con una frase en castellano** en **28 clases**, declaradas en `DomainLiteralScanner::PENDIENTES` con su motivo: *el techo del catalogo no admitia sus ~70 filas* (149 filas ⇒ 105 607 B > 100 000 B). **Ese motivo ya no vale**: con la particion por area de la F3-25 **el catalogo entero NO viaja por pagina** — lo que viaja es el `common.*` en el prop compartido y el **bote de un area** por recurso.

**EL RECUENTO, PARTIDO**: **82 de copy de pantalla** y **32 de diagnostico de operador**, y **el criterio se aplico FRASE POR FRASE, no clase por clase** ✅ (por eso el `LedgerWriter` entero es diagnostico —son los invariantes del libro—, el saldo de apertura es diagnostico —se aplica desde la consola— y el `TransferService` es diagnostico —es dominio huerfano: no tiene pantalla—). Cuatro clases quedaron **con mezcla** y declaran las dos listas ✅.

**EL TECHO SE MUEVE A DONDE MIDE**: el techo viejo (el catalogo entero) **media una suma que ya no viaja por ningun sitio** ✅ → se sustituye por **un techo POR AREA** (la mas grande: `domain`, 32 215 B de JSON y 7 088 con gzip; techos: 40 000 y 10 000) ✅, y **el techo del copy de la pagina del mostrador se queda** (5 000 B) ✅.

**Y LA CONVERSION NO CAMBIA LO QUE PAGA EL CAJERO**: la pagina del mostrador pasa de 2 441 a 2 468 B con gzip —la diferencia (27 B) es **ruido del render**— y el `common.*` de la prop compartida es **byte a byte el mismo** (243 claves, 2 319 B gzip) ✅. El area `domain`, que es la que crece, **no la descarga ninguna pagina** ✅ (lo afirma un test nuevo).

**EL ESCANER SE FORTALECIO**: `PENDIENTES` **vacia**, inventario por `throw` (una clase con mezcla cuenta en las dos columnas) y **tres hallazgos nuevos** (`diagnostico-en-clase-de-copy`, `copy-en-clase-de-diagnostico`, `frase-sin-criterio`) ✅. Y **encontró y corrigio un bug suyo**: leia la frase de un `throw` hasta el final del fichero (la cadena interpolada no se cerraba en su comilla) ✅.

**Suite**: verde (778 pruebas en la focalizada; la completa la corre la CI).

### Lo que queda abierto, con nombre

- 📌 **LA PANTALLA DE TRANSFERENCIAS ENTRE ALMACENES**: sus 5 frases son diagnostico y seran copy el dia que exista.
- 📌 **LOS DIAGNOSTICOS TIENEN FILA EN EL CATALOGO** (como los de la F3-28) aunque su texto no se traduzca: el escaner de codigos exige que todo codigo declarado este sembrado.
- 📌 **UNA CLASE CON MEZCLA CUENTA EN LAS DOS COLUMNAS** del inventario del escaner (y el escaner distingue las dos ✅).

### F3-30 — El pedido en espera en la caja (PR #226)

La caja del v2 tiene registro, presupuesto, cliente, pagos y stock ✅, pero le faltaba **el pedido en espera**: el cliente deja la compra a medias ("vuelvo en un momento"), el cajero la aparta, y la recupera cuando vuelve. El legacy lo tenia (`holding_info`/`holding_item`/`holding_price`) ✅. Es una de las dos piezas que el POS del v2 no tenia (la otra son las **tarjetas de regalo** ✅).

**APARTAR NO ES VENDER**: un pedido en espera **no** reserva stock, **no** toca la caja, **no** crea documento y **no** es una venta ✅ (su unico efecto es guardar el carrito con su cliente ✅). Verificado: ventas 1/1 · asientos 1/1 · reservas 2/2 · stock 9.0000/9.0000 ✅.

**EL PRECIO QUEDA CONGELADO AL APARTAR** (como en el legacy ✅) y al recuperar se **avisa** si el precio actual es otro ✅: cobrar a un precio viejo **sin avisar** es un problema del cajero, no del sistema ✅. El harness lo enseña: *"estaba a 25.0000 y ahora esta a 30.0000"* ✅, y el cobro sale a **25.0000** ✅ (el congelado ✅).

**RECUPERAR NO BORRA**: el pedido pasa a `resumed` y **sigue recuperable** ✅, y volver a apartar **actualiza ese mismo pedido** (una compra a medias tiene UN pedido ✅). Razon: si el navegador se cae entre recuperar y cobrar, **un pedido borrado es un pedido perdido**; un pedido pendiente es mejor ✅ — el mismo criterio del "ticket duplicado", al reves ✅.

**LA CADUCIDAD ES UNA FECHA DERIVADA, NO UN BARREDOR**: el dia de negocio en que se aparta y el siguiente (`pos.holding_expiry_days = 1`) ✅ — "vuelvo en un momento" y "vuelvo manana" son los casos reales ✅; a los dos dias es basura ✅.

**Y `pos.holding` ES PERMISO EXPLICITO** (en el catalogo ✅ y en la matriz del cajero ✅), no una derivacion del Gate: el Gate y la lista de la UI son dos caminos ✅, y derivar en uno solo desincroniza el boton de la puerta ✅. "Quien puede cobrar puede apartar" se cumple en la matriz y lo afirma un test ✅.

**Y LA TRADA MUERTA DE LA M15 SE BORRA** (`held_orders` + `_items` + `_totals`): era la misma idea con la forma del legacy y **ningun codigo** la usaba ✅. Dos esquemas para una idea, y solo uno con codigo, son una trampa ✅.

**Suite**: verde (1 025 pruebas en local; la CI corrienta la entera ✅).

### Lo que queda abierto, con nombre

- 📌 **El E2E NO CUBRE EL PEDIDO EN ESPERA**: el flujo de Playwright no llega a apartar.
- 📌 **La AUDITORIA NO REGISTRA EL APARTAR NI EL RECUPERAR**: solo el cobro deja rastro (`sale.created`).
- 📌 **NO HAY PANTALLA DE HISTORIAL**: los pedidos cobrados y descartados se salen de la vista; solo se ven los vivos.
- 📌 **El precio congelado NO se revisa al cobrar**: si el cajero cobra a un precio viejo sin ver el aviso, el sistema no lo impide (el aviso es de la pantalla).

### F3-31 — La cotizacion en la caja (PR #228)

La caja del v2 tenia presupuesto (el carrito) ✅ y **pedido en espera** ✅, pero no **cotizacion**: un documento para el cliente con lo que se le ofrece, su numero, su fecha de validez, y que **se convierte en venta cuando se acepta**. El legacy lo tenia (`quotation_info` con `is_order=0`, convertido desde la caja) ✅. Es la pieza que falta para un comercio de servicios.

**LA COTIZACION ES UN DOCUMENTO COMERCIAL, NO FISCAL**: su numero va en **su propia serie** (un rol nuevo en `fiscal_series.series_role`) → **NO consume el correlativo fiscal** ✅ (una cotizacion que nadie acepta no puede quemar un numero fiscal ✅). Y las tablas son **nuevas** (`quotations` + `quotation_items`): **no se porta** la `quotation_info` del legacy con su `is_order=0` ✅ (una idea, un esquema ✅).

**LA COTIZACION ES UN COMPROMISO DE PRECIO**: sus precios se congelan y **se cobran tal cual** ✅ → el aviso al cajero dice **"a nombre de la cotizacion"** ✅, y NO "el precio cambio" ✅.

**Y LA DIFERENCIA DE FONDO CON SU HERMANA**: **la cotizacion congela un compromiso y el pedido en espera congela una cortesia** ✅ → por eso los avisos **no pueden ser el mismo texto** ✅ (compartirlo habria sido la forma facil de tener dos verdades ✅).

**LA CONVERSION ES EL COBRO, NO UN ACTO PROPIO**: `POST /caja/cobrar` con `quotation_id` ✅ → por eso convertir exige `sales.create` **sin inventar un permiso** ✅ (una cotizacion convertida **es** una venta ✅) y solo hay **una** verdad que escribe la venta ✅. Y el navegador manda lo que quiera: **las lineas las toma el dominio** ✅ (las de la cotizacion ✅), asi que el precio comprometido no se negocia desde el otro lado ✅.

**EL DOMINIO COMPRUEBA EL PAPEL DE LA SERIE ANTES DE RESERVAR** (`series_role = 'quotation'`): sin esa guarda, una cotizacion quemaria el correlativo fiscal ✅. Y la **referencia es el numero de su serie** (`COT-000001`), no el id de la fila: el numero es lo que el cliente ve ✅, y el par `(series_id, number)` es la identidad ✅, con su `UNIQUE` ✅.

**Y LA COTIZACION NO GUARDA TOTALES**: el total es el del motor ✅ (como el presupuesto ✅). Una tabla de totales seria una segunda verdad ✅ — y la trada muerta de la M17 (que la tenia ✅) se fue con ella ✅.

**Suite**: verde (298 pruebas en la focalizada; el resto por grupos ✅).

### Lo que queda abierto, con nombre

- 🔴 **LA COTIZACION NO CONGELA LA TASA**: el total lo calcula el motor al leerla y al cobrar, asi que un cambio de tasa vigente entre la emision y la aceptacion hace que los dos totales difieran. Lo congelado es el **precio** (que es el compromiso); congelar la tasa seria una segunda verdad frente al motor.
- 🔴 **LA COTIZACION NO TIENE PANTALLA PROPIA**: vive en la caja. No hay backoffice de cotizaciones **ni PDF para el cliente** (el legacy tenia `quotation_view.php` y mPDF ✅).
- 🔴 **NO SE PUEDE CANCELAR**: el estado es `issued` o `accepted`; el legacy tenia `canceled`. Quien no la acepta la deja vencer.
- 📌 **LA TRADA MUERTA DE LOS PEDIDOS SIGUE AHORA** (`orders` + `_items` + `_totals` de la M17): es el modulo de pedidos, roto, y es otra unidad ✅.
- 📌 **NO HAY PANTALLA DE HISTORIAL** (una cotizacion cobrada solo se ve en su venta) · **la auditoria no registra la emision de la cotizacion** (solo la venta deja rastro) · **el E2E no cubre la cotizacion** (el flujo de Playwright no llega a cotizar).
- 📌 **LA REFERENCIA DEL LEGACY ERA MEDIA VERDAD**: su `?qref=` esta **muerto** (`admin/quotation.php` y `admin/order.php` enlazan a `pos.php?qref=`, pero `admin/pos.php` nunca lee `qref`) y el legacy **no tiene fecha de validez** en la cotizacion: la "fecha de validez" del contrato es una regla **nueva** ✅.

### F3-32 — El catalogo se sirve entero por area, y la puerta que lo vigila (PR #230)

Cerrar **tres** deudas que nacieron juntas, todas del mismo tema — **como se entrega el catalogo y como se vigila que lo que llega sea lo que el codigo dice** ✅.

**EL `common` SALE DEL PROP COMPARTIDO**: hoy el prop llevaba el `common.*` entero (243 claves, 7 720 B de JSON) y **se escapa dentro del HTML** (cada comilla son 6 bytes ✅) → la pagina del mostrador pagaba **2 465 B con gzip** por el copy comun ✅. Ahora el `common` **se sirve como un area mas** (`GET /i18n/{locale}/common` ✅, con `ETag` y `Cache-Control` ✅) y el prop compartido **no lleva ni una clave** ✅. La pagina pide el area **antes de pintar** ✅: el copy **no puede aparecer como clave ni un instante** ✅ (una pantalla con las etiquetas en crudo es peor que una pantalla un poco mas lenta ✅).

**La medicion, antes y despues**: la pagina del mostrador pasa de **13 663 a 11 201 B con gzip** ✅, y el copy que viaja en ella de **2 465 B a CERO** ✅. El `common` no pesa menos (7 720 B de JSON): pesa **menos veces** ✅.

**EL SSR MUERTO SE ELIMINA** (no se construye, no se sirve, y ademas renderizaria **sin el copy** ✅ — un punto de entrada que pinta sin el texto es una trampa ✅). Se lleva su entrada de Vite, su script `build:ssr` y su ignore de ESLint ✅, y el motivo queda escrito ✅ (si algún dia vuelve a hacer falta SSR, un punto de entrada tiene que pedir los paquetes **antes** de renderizar, con URL absoluta, y vivir en `bootstrap/` ✅).

**Y `ops:check-deployment` COMPRUEBA EL CATALOGO**: la instalacion real tiene que avisar si **su** catalogo **es** el del codigo ✅ (hoy no lo comprueba ✅). Y mira **todos los idiomas del codigo**, no solo el activo ✅ (el ingles es la fuente, y una instalacion que sirve en un idioma sin copy no esta lista ✅).

**Y EL E2E AFIRMA QUE LA PANTALLA NO MUESTRA NI UNA CLAVE** (`expect(crudas).toEqual([])` ✅): compara el texto de la pantalla contra el catalogo que la aplicacion entrego, area por area ✅.

**Suite**: verde (90 pruebas en la focalizada ✅; la CI corre la entera ✅).

### Lo que queda abierto, con nombre

- 🔴 **EL CATALOGO CACHEADO NO SABE DE QUE BASE ES**: la clave de Redis (`i18n.catalogo.<locale>`) no lleva el nombre de la base, asi que la de desarrollo y la `_e2e` se pisan ✅ → dio **422 claves faltantes FALSAS** hasta hacer `cache:clear` ✅. En produccion hay una sola base y no muerde ✅, pero en local y en el E2E puede ✅. **No se ha tocado**: cambiar la clave de cache es otra unidad ✅.
- 🟡 **LA BASE DE DESARROLLO LOCAL ESTA ATRASADA** (le faltan 3 migraciones, las de la F3-31 ✅): preexistente ✅, y la puerta nueva lo dice **con su nombre** ✅ — que es justo para lo que existe ✅.
- 🟡 **El techo de la pagina mide CERO**: ahora es una *promesa* (una pagina nunca lleva mas de 5 KB de copy en su HTML ✅), no una fotografia ✅. El diente real es la regla nueva (la prop sin copy ✅).
- 🟡 **El E2E SIGUE CUBRIENDO SOLO EL `pos` Y EL `common`**: la afirmacion de "sin claves" mira las areas que declara la pantalla ✅; las demas (cash, sales, accounting…) no se comparan ✅.
- ⚠️ **`npm run format:check` YA ESTABA ROJO EN `main`** (53 ficheros ✅): no es puerta ✅.

### F3-33 — El aislamiento de la suite: que la CI este verde por CIERTO, no por el orden alfabetico (PR #232)

Hoy la suite **solo es verde por el orden alfabetico** de los directorios, y eso es una **bomba de relojería**
✅ (la F3-29 y la F3-31 lo dejaron escrito ✅). Dos fallos concretos, **verificados identicos en `main`** ✅: (a)
`CatalogHttpJourneyTest` usa la funcion `token_csrf_de()`, que **solo existe** en `PosHttpJourneyTest` → si el
primero corre sin el segundo, revienta ✅; (b) `tests/Feature/I18n` antes de `tests/Feature/Accounting` en el
mismo proceso → `accounts_code_unique` en los tests de saldos de apertura (que **confirman** filas ✅). En la CI
no se sufre porque `Accounting` corre **antes** que `I18n` (alfabetico ✅) — o sea: **nadie lo decidio, paso** ✅.

**EL AYUDANTE COMPARTIDO VIVE DONDE LOS AYUDANTES COMPARTIDOS**: `token_csrf_de()` pasa a `tests/Support/` ✅.
Un ayudante que solo existe porque otro fichero estaba antes es un **accidente**, no un contrato ✅.

**Y NINGUNA PRUEBA DEPENDE DEL ORDEN**: el fallo venia de que los tests de saldos de apertura **confirmaban**
filas que los tests del catalogo **contaban** ✅. Y **que se vea**: la suite corre ahora en **DOS ordenes**
(`phpunit.xml` y `phpunit.inverso.xml` ✅) y **los dos estan verdes**, con los **mismos 1 238 ficheros**
(`--list-tests` identico ✅). El segundo orden es **otro fichero de configuracion** porque PHPUnit no acepta el
mismo fichero en dos `<testsuite>` (lo avisa y lo descarta ✅).

**Y LA PUERTA LO DICE**: la CI corre **los dos ordenes**, en secuencia ✅.

**Suite**: verde en los dos ordenes (1 238 pruebas en cada uno ✅).

### Lo que queda abierto, con nombre

- 📌 **EL SEGUNDO ORDEN ES OTRO FICHERO DE CONFIGURACION** (con el `<php>` duplicado a proposito ✅), y **PHPUnit no encuentra las pruebas de Pest con `<file>`** (la clase se genera en runtime ✅): los 3 ficheros sueltos de `tests/Feature` se movieron a `tests/Feature/Paginas/` ✅. El nombre `Paginas` es una **categoria mia**, no del repo ✅.
- 📌 **PROPUESTA si el tiempo moleste**: matriz con una base por orden → el reloj de pared no se duplica ✅, pero exige que `pgsql_b` siga a `DB_DATABASE` (hoy esta clavado a un literal ✅).
- 📌 **`tests/Feature/Sales/SaleVoidReversalTest.php` declara `escenario_de_la_reversa()` MUERTA** ✅.
- 📌 **`PosHttpServer::stop()` NO MATA el hijo `php -S`** (cada journey test filtra un servidor ✅, y quedo un `artisan serve` huerfano de marzo ✅).
- 📌 **`tests/Feature/Ops/BackupRestoreTest.php` (6 pruebas) no corrio en local**: esta maquina no tiene `pg_dump`/`pg_restore` ✅. Es un limite del ENTORNO, igual en los dos ordenes ✅, y no de esta unidad ✅ (en la CI corre ✅).

### F3-34 — Las tarjetas de regalo: vender, recargar y pagar con ellas (PR #234)

Las tablas **ya estaban** (la M15 ✅: `gift_cards` y `gift_card_topups` ✅) pero **no habia modelo, ni dominio, ni caja**: existian y el negocio no las podia usar ✅. Y son justo lo que un comercio usa para **marketing y campanas promocionales** ✅.

**LA VERDAD DE LA TARJETA ES SU LIBRO DE MOVIMIENTOS** y `balance` es la cache ✅: `gift_card_topups` **se renombra y se amplia** → `gift_card_ledger_entries` es el libro (issued/topup/spent/cancelled ✅, con el signo en el importe ✅). *Una tabla llamada "recargas" que registra gastos es una mentira por el nombre* ✅.

**EL SALDO DE LA TARJETA ES UN PASIVO DE LA TIENDA**, no efectivo ✅ → **vender y recargar son VENTAS** (el DEBE es de la caja ✅) y **pagar con la tarjeta NO mueve el efectivo** ✅ (su dinero ya esta en la gaveta desde que se vendio ✅): lo que baja es el pasivo y lo que sube es el ingreso ✅. Por eso el checkout separa **`cobrado()`** (lo que salda la venta ✅) de **`enCaja()`** (lo que entra en el cajon ✅).

**Y EL PASIVO DE LAS TARJETAS TIENE SU PROPIA CUENTA**: el rol `liability` es el de los **proveedores** ✅ → las tarjetas necesitan el suyo ✅ (el rol nuevo `gift_card_liability` ✅, **enum de Postgres** ✅, no un varchar con un CHECK ✅), con su cuenta `2120000` ✅.

**LA PROMOCION (marketing)**: el saldo concedido puede ser **mayor** que lo pagado ✅ (la diferencia es la promocion ✅, y el esquema ya lo permitia: `value` es lo pagado y `balance` es lo concedido ✅) → y esa diferencia es un **GASTO de la tienda** (marketing ✅) y **NO** un descuento ✅ (el descuento ya baja el ingreso ✅, y aqui haria que el pasivo no cuadrase con el ingreso ✅). **Y CUADRA**: cobrado 80 + promocion 20 = 100 = el pasivo ✅.

**UNA TARJETA NO SE BORRA: SE CANCELA** ✅ (el estado ya existia ✅) → el defecto del legacy (*"al borrar una tarjeta se generan **dos retiros** y se borran las recargas → el saldo en caja no reconcilia con la tarjeta" ✅) es **estructuralmente imposible** aqui ✅.

**Y LA TARJETA PUEDE SER ANONIMA** ✅ (`customer_id` es nullable ✅): su libro es el suyo ✅, **no** el del cliente ✅ (el saldo de una tarjeta **no** es el credito del cliente ✅, y si compartieran libro, el titular podria gastarlo como credito ✅).

**Suite**: verde (la CI la corrio entera en los dos ordenes ✅).

### Lo que queda abierto, con nombre

- 🔴 **LA VENTA DE UNA TARJETA NO EMITE COMPROBANTE FISCAL**: la tarjeta es un instrumento, no mercaderia. **La decision es del mantenedor y del reglamento** ✅.
- 🟡 **LA CADUCIDAD NO MUEVE EL DINERO POR SI SOLA**: una tarjeta caducada conserva su saldo hasta que alguien la **cancela** (la cancelacion es la operacion que escribe el destino ✅). La caducidad es una fecha y se deriva ✅.
- 🟡 **LA RECARGA NO RENUEVA LA CADUCIDAD** (el legacy si lo hacia ✅).
- 🟡 **LA CANCELACION COMPARTE EL PERMISO DE VENDER**: con tres permisos, cancelar no es "poner valor" ni "gastarlo"; si el mantenedor la quiere como supervision, hace falta un cuarto ✅.
- 🟡 **LA PROMOCION NO ES UN GASTO REGISTRADO**: el contador la ve en el libro y en la cuenta de marketing ✅, no en la pantalla de gastos ✅.
- 🟡 **LA CAJA NO COBRA CON DOS MEDIOS DE PAGO A LA VEZ** (el dominio si lo admite ✅; la pantalla tiene un selector ✅).
- 🟡 **NO HAY BACKOFFICE DE TARJETAS** ✅ (cerrado por la F3-44 ✅✅) ni **E2E del cajero por las tarjetas** ✅ (el PDF del saldo ✅ ya existe ✅ desde la F3-40 ✅✅).

### F3-35 — El CORTE, ENSAYABLE: las cifras del legacy se sacan con un script y el dia se ejecuta (PR #236)

**LA GUIA DEL CORTE DECIA QUE CERTIFICAR, PERO NO HABIA CON QUE SACARLO**: cada quien extraia las cifras a mano ✅ y el guion del dia se tecleaba ✅. Ahora **las cuatro familias salen con un script** ✅ (el stock ✅, los clientes ✅, los proveedores ✅, las cuentas bancarias ✅) y **el dia entero es ejecutable** ✅.

**Y EL CSV QUE SALE ES EL QUE EL IMPORT ACEPTA**: el mismo esquema ✅ (`kind,entity_code,quantity,amount,as_of` ✅ — **cinco columnas, no cuatro** ✅: el contrato lo decia mal ✅), las mismas reglas de signo ✅ y el mismo formato decimal ✅ → el dia **no tiene un paso manual** ✅.

**LA ARITMETICA LA HACE EL V2, NO EL SQL DEL LEGACY**: las columnas del legacy son `UNSIGNED` ✅ y en su motor (MariaDB 10.4 ✅) **`due - balance` de un cliente con 697 de credito devuelve `0.0000`** ✅ — un cero silencioso ✅, y un cero es **CERTIFICAR UN CERO** ✅. Las columnas crudas viajan y la resta la hace el dominio ✅, con `BigDecimal` ✅.

**Y LO QUE EL LEGACY NO TIENE, NO SE INVENTA**: el legacy **no tiene el valor del stock** ✅ → el importe va **vacio** ✅ (nunca cero ✅) y el comando **sale con codigo 1** ✅ hasta que la direccion financiera certifique el valor ✅.

**EL DIA DA UN VEREDICTO, NO UN LOG**: *el corte puede hacerse* ✅ o *esto es lo que falta* ✅ (que certificaciones faltan ✅, que interruptores no estan como el dia los quiere ✅) — y **los interruptores que el dia NO quiere tambien avisan** ✅ (la emision fiscal apagada ✅, el sync del legacy encendido ✅, el adaptador encendido ✅).

**Y EL ENSAYO ES IDEMPOTENTE**: el segundo ensayo importa **0** y salta las 15 ✅ → el dia se puede repetir ✅ sin duplicar nada ✅.

**Y EL DESFASE FALSO SE ARREGLO AQUI** (⚠️ fuera del nucleo de la unidad ✅, en su propio commit ✅): `OpeningBalanceFamilies` **invertia el signo del neto** ✅ y el libro lo mide con su signo ✅ → **toda familia con credito a favor salia "DESFIASADO"** ✅, y en el corte con el legacy eso es **lo NORMAL** ✅. Sin arreglarlo, el ensayo se podia hacer **una vez** ✅ y la segunda mentia ✅.

### Lo que queda abierto, con nombre

- 🔴 **EL IDENTIFICATIVO QUE VIAJA NO ES UN DOCUMENTO FISCAL**: el legacy no lo tiene ✅ → viaja el `customer_id`/`sup_id` ✅ y el catalogo del v2 tiene que llevar esa correspondencia en el `tax_id` ✅: **es del mantenedor** ✅.
- 🔴 **LA FIRMA DEL ENSAYO NO ES LA DE LA DIRECCION FINANCIERA**: en el ensayo firma el usuario del mantenedor ✅; el dia de verdad firma el cliente ✅.
- 🟡 **EL ENSAYO EXIGE QUE EL CATALOGO DEL V2 SEA EL DEL LEGACY**: cualquier producto con existencias o cuenta bancaria de mas es un saldo sin certificar ✅ y **bloquea** la comprobacion ✅ (y tiene razon ✅).
- 🟡 **LA CI NO TIENE MySQL**: las consultas se prueban con un espejo del legacy en PostgreSQL ✅ (en **otra sesion** ✅, o la transaccion de `RefreshDatabase` lo esconde ✅) y el arnes contra el MySQL real ✅.
- 🟡 **NADA IMPIDE ENSAYAR CONTRA PRODUCCION**: la guarda es `--confirm` ✅ y que el comando imprima la base ✅; no hay un candado mas ✅.
- 🟡 **EL ENSAYO NO MIGRO EL HISTORICO** ✅ (no es de esta unidad ✅) y el apagado del `sync.php` del legacy sigue siendo un paso manual con evidencia fechada ✅.
- ⚠️ **ENTORNO (esta maquina)**: Postgres y Redis escuchan **solo en IPv6** ✅ → el `.env` local va con `DB_HOST=localhost` ✅ (con `127.0.0.1` expira ✅). **No es un defecto del codigo** ✅: con `127.0.0.1` las pruebas de `ops:check-deployment` salian rojas por **timeout de conexion** ✅, no por el despliegue ✅.

### F3-36 — El CATALOGO DEL LEGACY: los productos y sus precios pasan al v2 (PR #238)

**NO HABIA NINGUN CAMINO PARA EL CATALOGO**: los `ops:` tenian los saldos ✅, la fiscalidad ✅ y las impresoras ✅, pero **nada traia los productos** ✅ → el dia del corte, el POS **no tenia que vender** ✅ (y una cantidad de stock sin el producto al que pertenece no es nada ✅).

**Y EL CATALOGO Y EL STOCK SON DOS IMPORTACIONES DISTINTAS, Y NINGUNA ESCRIBE EN EL TERRENO DE LA OTRA**: el catalogo trae las **definiciones** (el producto ✅, su categoria ✅, su marca ✅, su unidad ✅, su impuesto ✅ y sus **PRECIOS** ✅) y el stock lo trae **la importacion de los saldos** ✅ → el catalogo **nunca escribe existencias** ✅ (y hay una prueba que lo comprueba ✅).

**Y LA IDENTIFICACION ES POR CODIGO, NO POR ID**: el legacy identifica por id ✅ (la `category` de un producto es un id ✅) y el v2 por codigo ✅ → la extraccion **resuelve los codigos** ✅ y la importacion **resuelve o crea** ✅ → **importarlo dos veces no duplica nada** ✅ (0 creados, 0 actualizados, 0 errores ✅).

**EL CATALOGO PROPIO DE LA APLICACION NO SE COPIA: SE TRADUCE**: el legacy siembra sus categorias de gasto ✅, sus ingresos ✅ y sus formas de pago ✅ **en INGLES** ✅ y el v2 las tiene **en ESPANOL** ✅ → las equivalencias son **DATO sembrado** ✅ (como el `legacy_translation_map` ✅: la decision es del mantenedor ✅, no un `if` en el codigo ✅) → "Compra de Productos" → "Compras de mercaderia" ✅, "Contra entrega" → "Efectivo" ✅, "Tarjeta de regalo" → "Tarjeta de regalo" ✅.

**Y LO QUE NO HAY EQUIVALENCIA SE DICE EN VOZ ALTA, NO SE COPIA**: **23 filas** del catalogo propio del legacy (14 categorias de gasto ✅, 8 ingresos ✅ y el medio de pago "VISA" ✅) **no se copian** ✅ → el mantenedor las crea en espanol ✅ y declara la equivalencia ✅ (un nombre ingles en la interfaz es un defecto ✅).

**Y EL IMPUESTO NO COINCIDE**: el legacy aplica el GGX al **18%** ✅ y el v2 cobra el **16%** ✅ → la equivalencia la declara el mantenedor ✅ y el desajuste **se avisa por producto** ✅.

**Y EL ENSAYO LO COMPRUEBA**: sin catalogo cargado, el veredicto dice *"sin productos, el stock no tiene a quien colgar, y el POS no tiene que vender"* ✅; con el catalogo cargado, *"el corte puede hacerse"* ✅ → y el guion de la guia tiene ya **dos** importaciones ✅, **en orden** ✅ (el catalogo primero ✅).

### Lo que queda abierto, con nombre

- 🔴 **EL IMPUESTO DEL LEGACY NO COINCIDE CON EL DEL v2** (18% vs 16%): hay que verlo **antes del corte** ✅ (la equivalencia la declara el mantenedor ✅).
- 🔴 **23 FILAS DEL CATALOGO PROPIO DEL LEGACY SIN EQUIVALENCIA** (14 categorias de gasto ✅, 8 ingresos ✅ y el medio de pago "VISA" ✅): el mantenedor las crea en espanol ✅ y declara la equivalencia ✅.
- 🟡 **LOS VINCULOS POR TIENDA DE CATEGORIAS, MARCAS Y UNIDADES NO SE CREAN** (el legacy tiene `category_to_store`/`brand_to_store`/`unit_to_store` con su `status` ✅): nada en `app/` los lee ✅ → una categoria que el legacy tenia **apagada** en esa tienda entra igual ✅.
- 🟡 **LAS CAJAS DEL LEGACY NO VIENEN** (`box_to_store` ✅): el v2 tiene `boxes` ✅ y `products.box_id` ✅, pero no estaban en el contrato ✅.
- 🟡 **LA TIENDA DE DEMONSTRACION MOLESTA A LA COMPROBACION** (preexistente de la F3-35 ✅).
- 🟡 **LOS IDENTIFICATIVOS DEL CLIENTE Y DEL PROVEEDOR SIGUEN SIENDO DEL MANTENEDOR** ✅ (el legacy no tiene documento fiscal ✅).
- ⚠️ **ENTORNO**: el `phpunit.xml` versionado **fuerza** `DB_HOST=127.0.0.1` ✅ y esta maquina solo escucha en IPv6 ✅ → en local se corre con `phpunit.local.xml` ✅ (una copia con `localhost` ✅, en `.git/info/exclude` ✅). **No es un defecto del codigo** ✅.

### F3-37 — El BACKOFFICE DE LAS COTIZACIONES: la cotizacion se ve, se consulta y sale de la tienda (PR #240)

**UNA COTIZACION QUE NO SE VE, NO EXISTE**: la cotizacion existia ✅ (la F3-31 ✅) pero **no habia donde verla** ✅ → se emitia, se le daba al cliente **a mano** ✅ y se perdia ✅. Ahora hay **lista** ✅ (con su estado ✅, su fecha ✅, su cliente ✅ y su importe ✅ — el del motor ✅), **filtros** ✅ por estado ✅ y por cliente ✅, y la **ficha** ✅ (sus lineas ✅, sus totales ✅, sus impuestos ✅, su caducidad ✅ y si **se vendio** ✅).

**Y EL PDF: LA COTIZACION TIENE QUE PODER SALIR DE LA TIENDA**: un **documento** para el cliente ✅ → por la **misma cola** del comprobante ✅ (bytes congelados ✅, `document_kind=quotation` ✅), **no un segundo sistema de impresion** ✅.

**Y UNA COTIZACION EMITIDA NO SE CAMBIA** (es la misma regla que las ventas ✅: un hecho corregido es otro hecho ✅): `PUT`/`PATCH` → **405** ✅ y la unica escritura es la **cancelacion** ✅ (marca ✅, pide motivo ✅, no borra ✅, no devuelve el numero ✅, es terminal ✅).

**Y CADA USARIO SOLO VE SU TIENDA**: la cotizacion de otra tienda es **404** ✅.

**Y EL E2E LO CUBRE**: `e2e/quotation-flow.spec.ts` ✅ → la caja emite ✅, la lista la muestra ✅ y el papel sale **con su contenido** ✅ (no que el fichero existe ✅).

**Y EL ARNÉS ENCONTRO UN DEFECTO REAL QUE LA PRUEBA DEL REPO NO VEIA**: la caducidad **memorizaba el dia de la tienda** ✅ y el enrutador **guarda la instancia del controlador** entre peticiones ✅ → la lista seguia diciendo "vigente" con el reloj ya movido ✅. La prueba del repo pasaba **solo por el orden de las peticiones** ✅: un verde que no es verde ✅. Ahora la comparacion es **pura** ✅ (dos fechas, una respuesta ✅) y el reloj lo resuelve el controlador **una vez por peticion** ✅.

**Y EL E2E ENCONTRO UN BUG DE INTERFAZ**: el papel se abria con el `Link` de Inertia ✅, que intercepta el clic y se rompe ✅ (el papel **no** es una pagina de Inertia ✅) → ahora es un `<a target="_blank">` ✅, como el comprobante fiscal ✅.

**Y EL CONTRATO Y EL REPO SE CONTRADECIAN EN LA CADUCIDAD**: el contrato decia que una caducada no se puede convertir ✅ y la F3-31 tiene una prueba **verde con nombre propio** que dice lo contrario ✅ → **manda el repo** ✅ (la caducidad **avisa**, no bloquea ✅) y no se toco esa regla ✅.

### Lo que queda abierto, con nombre

- 🟡 **LA COTIZACION NO SE ENTREGA POR CORREO**: el papel sale ✅ y la cola imprime ✅, pero el correo (que es de la F3-12 ✅) no esta pedido ✅.
- 🟡 **EL PAPEL IMPRESO VA EN INGLES** (como el comprobante fiscal ✅): la **interfaz** va en espanol ✅; el papel es una **decision de negocio** ✅.
- 🟡 **LA LISTA PIERDE LOS FILTROS AL PAGINAR** (el `router.get` de la pagina no los lleva ✅).
- 🟡 **LA COTIZACION NO CONGELA LA TASA** (heredada de la F3-31 ✅).
- 🟡 **NO HAY REIMPRESION DE UNA COTIZACION** (`PrintJobReprinter` cubre el comprobante y el Z ✅, no esto ✅).

### F3-38 — Las CAMPAÑAS DE TARJETAS: un lote para una promocion, que se sigue (PR #242)

**LA TARJETA SE VENDIA DE UNA EN UNA**: una tienda que quiere una campana (Navidad ✅, fidelizacion ✅) tenia que **emitir las tarjetas una a una** ✅ y **no tenia ninguna idea de como le fue** ✅. Ahora una campana es un **lote declarado** ✅ (su nombre ✅, cuantas tarjetas ✅, el saldo que concede ✅, la caducidad ✅ y **la categoria donde se carga su promocion** ✅) → y **emite las tarjetas** ✅ (un codigo por tarjeta ✅, en el libro de cada una ✅).

**Y EMITIR UNA TARJETA NO ES VENDERLA**: al emitir **no entra dinero** ✅, **no nace ningun pasivo** ✅ (la promesa de la tienda empieza cuando se **vende** ✅) y la tarjeta nace con **su saldo en cero** ✅ y su estado `issued` ✅ (asi no se puede usar como forma de pago ✅). Y si la emision concediera el saldo, **el sumatorio de las tarjetas no cuadraria con el pasivo de la tienda** ✅.

**Y LA PROMOCION SE CARGA EN LA CATEGORIA QUE DECLARA LA CAMPAÑA** ✅ (no en la constante global ✅) → dos campanas distintas pueden cargar a cuentas distintas ✅ (la global `GASTO-PROMOCION-TARJETAS` queda para las tarjetas sueltas ✅).

**Y EL LIBRO SE LEE CON SUMAS**: el saldo es la **suma** de los movimientos ✅, lo pagado la suma de lo pagado ✅ y la promocion la suma de las promociones ✅ → da igual si la emision y la venta son **un** movimiento ✅ (la F3-34 ✅) o **dos** ✅ (la campana ✅, con el caso nuevo `sold` ✅) → los dos caminos dan las mismas cifras ✅.

**Y LA CAMPAÑA SE SIGUE**: 100 emitidas ✅, 1 vendida ✅, 99 pendientes ✅, 80 de dinero ✅ y 20 de promocion ✅ → con su pantalla ✅ (la lista ✅ y la ficha ✅) → y **la hoja de codigos para imprimir** ✅ (una campana sin los codigos que imprimir no es una campana ✅). Y **vender dos veces la misma tarjeta se rechaza** ✅ (422 ✅, con su motivo ✅).

**Y DE PASO, LA CLAVE DE CACHE DEL CATALOGO DE TRADUCCIONES**: era `i18n.catalogo.<locale>` ✅ **sin el nombre de la base** ✅ → en un almacen compartido (el Redis del desarrollo y el del E2E son el mismo ✅) **las dos bases se pisan** ✅ y el E2E da claves faltantes **falsas** ✅ → ahora la clave lleva el nombre de la base ✅ (y el nombre viene de la **conexion** ✅, no de un literal ✅) → esta en **su propio commit** ✅ ✅.

### Lo que queda abierto, con nombre

- 🔸 **EL PERMISO DE LAS CAMPAÑAS NO SEPARA DECLARAR DE VER**: con uno solo (`gift_card.campaign` ✅, del cajero ✅) **el contador no ve las campanas** ✅ → una unidad posterior puede partirlo ✅ como las cotizaciones ✅.
- 🔸 **EL DIALOGO DE LA CAJA NO VENDE TARJETAS DE CAMPAÑA**: la venta sale de la **ficha** de la campana ✅.
- 🔸 **LA RECARGA DE UNA TARJETA DE CAMPAÑA CARGA LA PROMOCION EN LA CATEGORIA GLOBAL** (la F3-34 no se toca ✅).
- 🔸 **LA LISTA DE CAMPAÑAS NO PAGINA** (las tarjetas de la ficha si ✅).
- 🔸 **LA HOJA DE CODIGOS SALE EN INGLES** (el papel es **decision de negocio** ✅, como el comprobante y la cotizacion ✅).
- 🔸 **LA TARJETA DE CAMPAÑA NO ADMITE CLIENTE** (es anonima ✅).
- ⚠️ **EL CONTRATO DE LA UNIDAD DECIA `GC-` + 9 Y EL CODIGO GENERA `GC-` + 10**: se reutilizo el generador de la F3-34 ✅ (un solo formato ✅, una sola credencial ✅) en vez de crear un formato paralelo ✅.
- ⚠️ **CODEGRAPH ESTA ROTO EN ESTA MAQUINA** (`disk I/O error` en `codegraph_explore` ✅): se leyo con las herramientas de fichero ✅, sin fallbacks silenciosos ✅.

### F3-39 — Las TRANSFERENCIAS ENTRE ALMACENES: el stock se mueve, y se ve (PR #244)

**LAS TABLAS ESTABAN, EL DOMINIO NO**: las transferencias tienen su esquema ✅ (la M29 ✅ y la de los consumos de lote ✅) pero **no habia dominio ni pantalla** ✅ → el stock **no se podia mover** entre el almacen y el mostrador ✅.

**Y UNA TRANSFERENCIA MUEVE STOCK, NO DINERO**: el stock **sale** del origen ✅ y **llega** al destino ✅, y **el libro no se toca** ✅ → **no es un ingreso** ✅ ni **un gasto** ✅ ni **una compra** ✅ (el legacy **multiplicaba una compra por cada articulo** ✅ → el listado de compras se reventaba ✅, el P0 #17 ✅ → aqui hay **una sola cabecera** y N lineas ✅). Y la decision del libro **no es de memoria**: la sostiene una prueba ✅ que dice lo que la transferencia **no** hace **y** lo que si ✅.

**Y LA CONTABILIDAD, CON CUATRO HECHOS**: (1) el libro es de **una tienda por asiento** ✅ (`ledger_entries.store_id` ✅) → un movimiento entre dos cuentas de dos tiendas **no cabe** en un asiento de una sola tienda ✅; (2) **no hay cuenta de mercaderia en transito** ✅ ni rol que la sea ✅ → asentar exigiria una cuenta nueva y **DOS** asientos ✅ = **decision de contabilidad** ✅; (3) la verdad del stock son los **lotes** ✅ (y el inventario valorado los lee ✅, nunca el cache ✅); y (4) cuando las dos tiendas **comparten la cuenta de inventario** ✅ el saldo **no cambia** ✅ → un asiento seria **movimiento de papel** ✅. Y cuando las dos tiendas tienen **cuentas distintas** ✅, el traslado **no queda en el libro y eso se avisa** ✅ (`transfers.contabilidad_cuentas_distintas` ✅) **sin bloquear el hecho** ✅ (el criterio de la F3-07 ✅).

**Y EL STOCK SE MUEVE EN DOS TIEMPOS, QUE ES LA VERDAD DE UNA TRANSFERENCIA**: `draft` ✅ → `in_transit` ✅ → `received` ✅ → al confirmar, el stock **sale del origen** ✅ y **todavia no ha llegado** ✅; al recibir, **llega** ✅ y **nace el lote de destino** ✅ con **el mismo coste** ✅ (la riqueza de la tienda no cambia con el traslado ✅). Y el stock sale de un **lote concreto** ✅ (no "del mas antiguo" ✅ como hacia el legacy ✅) → y el **coste de la linea es el del lote de salida** ✅ (no el precio de venta ✅).

**Y EL NUMERO ES DEL v2**: `TR-000148` ✅, con la **secuencia de PostgreSQL** ✅ (`nextval` ✅, atomica ✅) → no viene del legacy ✅ y **no se repite** ✅ (los huecos no son problema ✅: no es un correlativo fiscal ✅).

**Y LA FICHA DEL PRODUCTO EN EL DESTINO NACE COPIANDO LA DEL ORIGEN** (la regla del legacy ✅): sin ella, el stock que llega seria **invisible** ✅.

**Y LOS CINCO FALLOS**: confirmar dos veces ✅, recibir dos veces ✅, recibir lo que no esta en transito ✅, mover mas de lo que hay ✅ e irse a si misma ✅ → todos con su codigo ✅.

### Lo que queda abierto, con nombre

- 🔴 **EL STOCK EN TRANSITO NO TIENE LOTE NI CUENTA**: mientras viaja **no esta en ninguna capa ni en ningun asiento** ✅, y su valor **falta** del inventario durante el camino ✅ → una cadena que quiera valorarlo necesita un rol `inventory_in_transit` ✅ (enum de Postgres ✅) + una cuenta ✅ + **DOS** asientos ✅ (el libro guarda una tienda por asiento ✅): **es decision de la contabilidad y del mantenedor** ✅.
- 🟡 **LA PANTALLA DE LAS TRANSFERENCIAS NO ESTA EN EL MENU LATERAL** (se llega por URL ✅, como las campanas ✅ y las cotizaciones ✅).
- 🟡 **LA FICHA NO TIENE BOTON DE ANULAR** (solo la lista ✅) y **la lista no pagina** ✅ (los 50 traslados mas recientes ✅).
- 🟡 **EL ALTA CARGA 200 PRODUCTOS Y 200 LOTES COMO TOPE** ✅: un producto cuyo lote caiga fuera del tope no se puede elegir desde la pantalla ✅.
- 🟡 **EL COSTE DE LA LINEA NO SE VE EN EL SELECTOR DE LOTE** ✅.
- 🟡 **EL ROLLOUT DE LOS PERMISOS**: `transfer.read` + `transfer.create` al mostrador ✅ y `transfer.read` al contador ✅.
- 🟡 **LA CANCELACION SOLO DESDE BORRADOR** ✅: con el stock en camino, devolver la mercaderia al origen es **otra operacion** ✅ (y otra unidad ✅).
- ⚠️ **ENTORNO**: Docker Desktop **no estaba corriendo** ✅ (sin el no hay Postgres ✅) y **`public/build/assets` estaba corrupto a nivel NTFS** ✅ ("el archivo o directorio esta danado" ✅): **mover** funciona ✅, **borrar** no ✅ → se aparto a `storage/build_corrupto` ✅ (ignorado por git ✅) y vite reconstruyo limpio ✅ → **es una averia del disco D:** ✅, no del codigo ✅.

### F3-40 — El PAPEL DEL SALDO DE LA TARJETA: el documento que el cliente se lleva (PR #246)

**NO HABIA NINGUN PAPEL QUE LE MOSTRARA EL SALDO A QUIEN LLEVA LA TARJETA** → el cajero **no podia dar un comprobante de saldo** ✅ (y el legacy **si** lo hacia ✅: imprimia la tarjeta con el saldo ✅, la caducidad ✅ y el **codigo de barras** ✅ que el cajero **escaneba** ✅).

**Y EL PAPEL ES UNA FOTOGRAFIA, NO UN PAPEL QUE PAGA**: su verdad es el **libro** ✅ (la suma de los movimientos ✅, no el cache ✅) → el papel **no mueve** el saldo ✅ (movimientos 5 → 5 ✅, el cache igual ✅) → y dice **la fecha del dia de la TIENDA** ✅ a la que esa fotografia esta hecha ✅ (un papel viejo que parece vigente es un engaño ✅).

**Y NO PARECE UN COMPROBANTE FISCAL**: ni serie ✅, ni numero fiscal ✅, ni QR fiscal ✅ → y la prueba es de las que importan: **con la emision fiscal ENCENDIDA** ✅, la venta de mercaderia dejo comprobante ✅ (serie `serie-0011` ✅, control `00-00000001` ✅) y **la de tarjeta no** ✅ (0 → 0 ✅) ✅.

**Y EL CODIGO DE BARRAS ES PROPIO, SIN DEPENDENCIA**: el generador del legacy es una libreria de terceros **vendorizada** ✅ → **su licencia no es nuestra** ✅ → aqui el **code 39** (ANSI MH10.8M ✅) esta implementado ✅ con su tabla de la especificacion ✅, la zona quieta de diez elementos ✅, la proporcion 2:1 ✅ y un SVG ✅ → **cero paquetes nuevos** ✅. Y lo que se imprime **se decodifica** ✅: el oraculo de la prueba (`Code39Decoder` ✅) tiene **su propia copia** de la tabla ✅ → el test es **independiente** ✅, no un espejo ✅.

**Y EL CAJERO PUEDE ESCANEARLA**: el papel lleva el codigo en grande ✅ y con codigo de barras ✅ → el escaner va como teclado ✅ → **pagar con el numero escaneado** ✅ deja el saldo en 82.7200 ✅.

**Y LA TARJETA ANONIMA NO NOMBRA A NADIE** ✅ (la tienda no lo sabe ✅) → y una **caducada** ✅ lo dice ✅ **y conserva su saldo** ✅ (hasta que se cancela ✅ — la F3-34 ✅).

**Y EL PAPEL NO ES UN ARRAY**: es una clase **de solo lectura** ✅ → porque un array se puede cambiar en cualquier sitio ✅ y el papel dejaria de decir lo que dice hoy ✅ (una foto es una foto ✅).

### Lo que queda abierto, con nombre

- 🟡 **EL PAPEL NO ENTRA EN LA BANDEJA DE IMPRESION**: se imprime desde el navegador ✅ (otra pestana ✅) → no hay destino de impresion ✅ ni `print_jobs` ✅ y **no queda rastro** de que se dio un papel ✅.
- 🔸 **NO HAY REIMPRESION** desde la cola ✅ (`PrintJobReprinter` cubre el comprobante y el Z ✅, no esto ✅): se reimprime desde el navegador ✅.
- 🔸 **EL PAPEL DICE EL ESTADO CRUDO** (`active` ✅, `cancelled` ✅) y **las CIFRAS DEL LIBRO NO LLEVAN MONEDA** ✅ (solo el saldo la dice al lado ✅).
- 🔸 **EL CAMPO `value` DE LA TARJETA ES LO PAGADO**, no lo concedido ✅: nombre heredado de la F3-34 ✅ → el papel lo desambigua ✅, la API y la tabla no ✅.
- ⚠️ **ENTORNO**: `storage/build_corrupto/assets_viejo` esta **corrupto a nivel NTFS** en el disco D: ✅ y **no se puede borrar ni mover** ✅ (`rd` ✅, `Move-Item` ✅ y `robocopy /MIR` ✅ fallan ✅) → hacia que `eslint .` **se cayese antes de ejecutar** ✅ → se arreglo **ignorando `storage/`** en `eslint.config.js` ✅ (una linea ✅, en su propio commit ✅; `storage/` esta git-ignored ✅ y no tiene JS ✅). **El disco D: necesita un `chkdsk`** ✅.

### F3-41 — El ESTADO OPERATIVO DE LOS SALDOS: la firma es el acta, no la carga (PR #248)

**LA FIRMA DEJA EL ACTA, Y EL ACTA NO ES LA CARGA**: las cifras quedan en `opening_balances` ✅ → pero el estado **operativo** del v2 (el stock ✅ = los lotes ✅, la deuda del cliente ✅ = su mini-libro ✅) **se deriva de hechos** ✅ → y cuando la certificacion **se corrige** ✅ y **se vuelve a firmar** ✅ con otras cifras ✅ → el **libro** se corregia ✅ (asiento nuevo ✅, la F3-20 ✅) y el **estado operativo se quedaba con la cifra vieja** ✅ → **DOS VERDADES** ✅.

**Y EL HECHO DE UNA CERTIFICACION ES LA SUMA DE SUS HECHOS** ✅ (la apertura ✅ y sus ajustes ✅) → sin eso, la certificacion corregida pareceria desfasada cuando ya esta aplicada ✅.

**Y EL AJUSTE LLEGA AL MINI-LIBRO CON SU SIGNO, EN LA MISMA TRANSACCION** que el asiento de correccion ✅ → **o entra el estado operativo y el libro, o no entra ninguno** ✅ → y el **delta es la idempotencia** ✅ (si es cero ✅, no se escribe nada ✅ → la correccion se puede correr dos veces ✅) → y se **audita** ✅ (`opening_balance.adjusted` ✅).

**Y EL COMANDO QUE APLICA DICE EL POR QUE, POR FAMILIA**: *"la certificacion dice importe 150.0000 y su hecho dice 100.0000: el ESTADO OPERATIVO quedo DESFIASADO"* ✅ → porque una cifra que esta en el acta y no en el mini-libro **es una deuda que no se puede cobrar** ✅, y una que no esta en los lotes **es un stock que no se puede vender** ✅.

**Y EL CHECK DE COHERENCIA ES DE LA BASE**: un hecho de apertura **lleva** su certificacion ✅ y un hecho que no es de apertura **no la lleva** ✅ → y los CHECKs se levantan **`NOT VALID`** a proposito ✅ (las filas que ya habia se traspasan ✅ y una fila huerfana **no puede impedir el despliegue** ✅ ✅).

**Y EL ENUNCIADO DE LA UNIDAD ERA INEXACTO (y el subagente lo dijo sin rodeos)**: el **credito a favor con su signo ya andaba** ✅ (desde la F3-15 ✅ la apertura tiene tipo propio ✅ → un acreedor queda en **-40** ✅) y el **saldo tardio ya lo cerraba** la F3-22 ✅ → el hueco real era la **re-certificacion** ✅. Y el `abs()` que señalaba el enunciado ✅ es hoy el de `registerSale` ✅ (el enunciado estaba escrito contra otro estado del repo ✅).

**Y NO HAY NADA QUE MIGRAR**: lo miro en la base ✅ → `customer_ledger_entries` **no tiene ni un** movimiento `adjustment` ✅ ni una apertura escrita con `abs()` ✅ → **la migracion no hacia falta** ✅. Y el `abs()` de `registerAdjustment` ✅ es el guard de una regla deliberada ✅ (*cada tipo de movimiento tiene UN sentido* ✅): su unico escritor es el plan de cuotas ✅ (el interes ✅, siempre positivo ✅).

### Lo que queda abierto, con nombre

- ⚠️ **EL LOTE DE APERTURA NO SE PUEDE REBAJAR** → el ajuste del estado operativo del **stock** no existe ✅: un lote es lo que **entro** ✅ (el `origin` es un dato inmutable de nacimiento ✅, ADR-0004 ✅) y `available >= 0` prohibe lo negativo ✅ → rebajarlo es un **consumo de correccion** ✅, y el consumo es del FIFO ✅ → **la siguiente unidad** ✅. Los comandos lo **dicen** ✅ (la certificacion del stock sigue DESFIASADA ✅).
- ⚠️ **EL AJUSTE DEL LIBRO DEL PROVEEDOR** no existe ✅ (su libro ya esta desde la F3-17 ✅) → la siguiente unidad ✅, junto con el del banco ✅.
- ⚠️ **UN CREDITO A FAVOR NO SE PUEDE COBRAR**: el cobro resta ✅ y el credito tambien resta ✅ → compensar un acreedor necesita **otro tipo de movimiento** ✅, que no existe ✅ → lo dejo nombrado y con su prueba ✅ (el modelo vigente ✅), **no** lo arreglo de contrabando ✅.
- ⚠️ **LA RE-CERTIFICACION ES UN `UPDATE` DE LA CARGA** ✅ (el acta es uno por par ✅): el procedimiento de quien puede corregir la carga y con que firma es **del mantenedor** ✅.

### F3-42 — El VALOR DEL STOCK Y LOS AJUSTES QUE FALTAN (proveedor y banco) (PR #250)

**EL ENUNCIADO ESTABA PARCIALMENTE DESFASADO, Y SE VERIFICO ANTES DE ESCRIBIR**: el **lote ya llevaba el valor** ✅ (desde la F3-15 ✅: el `unit_cost` ✅ sale del valor certificado ÷ cantidad ✅ → 25.0000 ✅ → el inventario valorado decia 250.0000 ✅) · la **cuenta bancaria ya se corrigia** ✅ (desde la F3-20 ✅: **no tiene mini-libro** ✅ → su estado operativo **ES** el libro ✅) · el **anticipo ya no se trasladaba** ✅ y ya se decia ✅ (el `max(0, balance)` ✅) · y la **tolerancia del redondeo** ya andaba ✅ (`TOLERANCIA_DEL_COSTE` ✅) → lo que faltaba de verdad era: **el STOCK** ✅ (su correccion no llegaba al almacen ✅) y el **PROVEEDOR** ✅ (su libro no tenia ajuste ✅).

**Y CORREGIR EL STOCK ES UN CONSUMO, NO UN REBAJO**: un lote **no se toca** ✅ (10 recibidas ✅ / 2 consumidas ✅ / 8 disponibles ✅) → lo que baja **se consume** del FIFO ✅ y **deja su traza** ✅ en `opening_balance_lot_consumptions` ✅ → y la traza **no es un adorno** ✅: sin ella, la correccion **se confunde con una VENTA** ✅ (que tambien consume el lote ✅) y la certificacion pareceria desfasada despues de vender ✅ → por eso la medida del estado operativo resta **el consumo de la correccion** ✅, no el de la venta ✅.

**Y EL PROVEEDOR RECIBE EL MISMO TRATAMIENTO QUE EL CLIENTE**: `opening_adjustment` ✅ (tipo propio ✅), el delta **con su signo** ✅, con su certificacion ✅, en la **misma transaccion** que el asiento ✅, auditado ✅ (`opening_balance.adjusted` ✅, ahora **con su unidad** ✅) e idempotente por el delta ✅.

**Y EL POSTGRES OBLIGA A DOS MIGRACIONES**: el enum no admite el valor nuevo en la misma transaccion que lo añade (`unsafe use of new value` ✅) → el `ALTER TYPE ... ADD VALUE` ✅ va en una ✅ y el `CHECK` ✅ que lo nombra ✅ en otra ✅ → y los CHECKs se levantan **`NOT VALID`** ✅ (una fila huerfana no puede impedir el despliegue ✅).

**Y EL DELTA DICE SU UNIDAD**: `-2.0000 unidades` ✅ (el stock ✅) o `+50.0000 importe` ✅ (el proveedor ✅) → un numero sin unidad **no dice lo que es** ✅.

**Y LA IDEMPOTENCIA**: se puede corregir dos veces ✅ → la segunda **no escribe nada** ✅ ("No hay nada que corregir" ✅).

### Lo que queda abierto, con nombre

- ⚠️ **LA CERTIFICACION CORREGIDA AL ALTA NO TIENE CAMINO**: el acta dice mas unidades de las que hay ✅ y **añadir stock es otro hecho** ✅ (un lote nuevo ✅, la regla de la F3-22 ✅) → la certificacion se queda desfasada ✅ y el comando **lo dice** ✅.
- ⚠️ **LA CERTIFICACION QUE CAMBIA DE VALOR SIN CAMBIAR DE UNIDADES**: el coste unitario de un lote ✅ es un dato de su **nacimiento** ✅ y no se reescribe ✅ → tambien se queda desfasada ✅, y se dice ✅.
- ⚠️ **LA CORRECCION DEL STOCK FALLA SI EL ALMACEN NO DA** ✅: si ya se vendo mas de lo que el acta corrige ✅, el consumo no cabe ✅ y **no entra ni el consumo ni el asiento** ✅ (misma transaccion ✅) → se dice "stock insuficiente" ✅.
- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** ✅: un enum de PostgreSQL no pierde valores ✅ (`DROP VALUE` no existe ✅) → la vuelta atras es **manual** ✅ y solo vale con la base sin ajustes ✅.

### F3-43 — Los ENLACES DEL MENU LATERAL: ninguna pantalla es huerfana (PR #252)

**HAY CUATRO PANTALLAS QUE EXISTEN, SE USAN Y NO ESTABAN EN EL MENU** ✅ (las cotizaciones ✅ de la F3-37 ✅, las campanas ✅ de la F3-38 ✅, las transferencias ✅ de la F3-39 ✅ y las tarjetas ✅ de la F3-34 ✅) → todas se llegaban **por URL** ✅ → quien no supiera la URL, **no llegaba** ✅.

**Y EL MENU DICE LO QUE PUEDES HACER**: una entrada ✅ solo aparece si el usuario tiene su permiso ✅ → y el permiso de las campanas ✅ **se parte** ✅ (la F3-38 ✅ lo dejo escrito ✅): `gift_card.campaign.read` ✅ (ver) y `gift_card.campaign.declare` ✅ (declarar ✅ ✅) → el **contador** ve las campanas ✅ → y la entrada de **campañas** la cierra la de **declarar** ✅ (por eso el contador no la ve ✅, sin negarle la lectura ✅ ✅) → **la deuda de la F3-38 queda cerrada** ✅.

**Y LOS ENLACES APUNTAN A SU RUTA POR SU NOMBRE** (Ziggy ✅), **nunca** a una URL escrita a mano ✅ → y el **activo se marca por la ruta** ✅ (sin la consulta ✅ → asi una lista con filtros ✅ ya marca su seccion ✅).

**Y EL COPY DE LAS ENTRADAS VIENE DEL CATALOGO** → las 4 claves nuevas ✅ son del area **`common`** ✅ (porque el menu ✅ es un componente de **todas** las pantallas ✅ y una clave de otra area no llegaria a las que no la declaran ✅ ✅).

**Y LA CAJA (el mostrador) NO ES UN ENLACE DEL MENU, Y NUNCA LO FUE**: el mostrador ✅ tiene **su propio layout** ✅ (`pos-layout.tsx` ✅: *"la pantalla COMPLETA, sin navegación lateral"* ✅) → es **un terminal** ✅ → y **no se quito nada** ✅ (no estaba ✅ ✅).

**Y UNA REGLA EJECUTABLE NUEVA**: el `MenuScanner` ✅ vigila ✅ (la URL a mano ✅, la ruta que no existe ✅, el permiso que **no protege** su ruta ✅, el copy fuera del `common` ✅ y **que la entrada no abra un JSON** ✅) → con su fixture ✅ para **probar que el escaner ve** ✅.

### Lo que queda abierto, con nombre

- 🔴 **LA ENTRADA DE "TARJETAS DE REGALO" ABRE UN RECURSO JSON**: el v2 **no tiene backoffice** de las tarjetas sueltas ✅ (la deuda de la F3-34 ✅) → la entrada apunta a la **ruta que existe** ✅ (`caja/tarjetas` ✅) y **responde JSON** ✅ → quien pincha ve un JSON crudo ✅ → **la pantalla de las tarjetas sueltas es la unidad siguiente** ✅ (PR #254 ✅).
- 🟡 **NO HAY E2E DEL MENU**: la marca del enlace activo ✅ se afirma como **relacion de rutas** ✅ (la ficha cuelga de la entrada de su seccion ✅), no en el DOM ✅.

### F3-44 — El BACKOFFICE DE LAS TARJETAS SUELTAS: la pantalla que faltaba (PR #254)

**UNA ENTRADA DEL MENU QUE ABRE UN JSON ES UN DEFECTO, Y SE ARREGLA**: la F3-43 ✅ metio la entrada de "Tarjetas de regalo" ✅ → y la ruta ✅ (`caja/tarjetas` ✅) respondia **JSON** ✅ → quien pincha ve un JSON crudo ✅ → y el test ✅ lo daba por bueno ✅ (comprobaba **HTTP 200** ✅ → **un verde que no es verde** ✅ ✅).

**Y LA PRUEBA AFIRMA LO QUE EL USUARIO VE**: no que la ruta responde 200 ✅ → que hay una **pantalla** ✅ (se afirma el **componente de Inertia** ✅: `quotations/index` ✅, `giftcards/index` ✅, `inventory/transfers` ✅, `giftcards/cards` ✅ → *un recurso JSON tambien responde 200* ✅ ✅) → y el escaner ✅ mira el **tipo de retorno** del metodo de la ruta ✅ (`Inertia\Response` ✅) → y la regla **prohibe** que una entrada abra un JSON ✅.

**Y LA PANTALLA DE LAS TARJETAS**: la lista ✅ (el codigo ✅, el **saldo** ✅, la caducidad ✅, el estado ✅ y si es **anonima** ✅ o de quien es ✅) → y el saldo que muestra ✅ es **la SUMA de los movimientos** ✅ (no el cache ✅ → la prueba **falsea el cache a proposito** ✅ ✅) → y una tarjeta **anonima** ✅ **no nombra a nadie** ✅ → y **las tarjetas de otra tienda no se ven** ✅ → y el permiso ✅ abre y cierra su puerta ✅.

**Y EL BACKOFFICE ES DE SOLO LECTURA**: vender ✅, recargar ✅ y cancelar ✅ siguen siendo **del mostrador** ✅.

### Lo que queda abierto, con nombre

- 🟡 **LA DEUDA DE LA F3-34 HAY QUE CORREGIRLA**: decia *"no hay backoffice de tarjetas **ni PDF con el saldo**"* ✅ → y el **PDF ya existe** ✅ desde la F3-40 ✅ → ahora la deuda es solo *"no hay backoffice"* ✅ → y esta unidad la **cierra** ✅.
- 🟡 **NO HAY E2E DEL MENU** (heredado ✅ de la F3-43 ✅).

### F3-45 — La CAJA DEL DIA: "no abierta" NO es "cerrada" (PR #256)

**EL AVISO NO DISTINGUIA UNA COSA DE OTRA**: un dia **que nunca se abrio** ✅ y un dia **que ya se cerro** ✅ **enseñaban lo mismo** ✅ → y el enlace llevaba a la pantalla del dia ✅, donde en el primero **se puede abrir** ✅ y en el segundo **no** ✅ (reabrir es `cash_day.reopen` ✅, **otro permiso** ✅) → **un aviso que promete una accion que el usuario no puede hacer es una trampa** ✅ ✅.

**Y EL ESTADO VIAJA COMO UN PROP FINO** ✅ (`register_state` ✅) con los **tres** valores ✅ (`not_opened` ✅ / `open` ✅ / `closed` ✅ ✅) → y **las dos pantallas lo leen de un contrato compartido** ✅ (`resources/js/lib/cash-day.ts` ✅ ✅): la pantalla **no lo deduce, lo lee** ✅ ✅ → y el **dominio** ✅ (que **ya tenia** los tres ✅✅) lo dice ✅.

**Y EL AVISO CAMBIA SEGUN EL CASO** ✅: el dia **no abierto** ✅ **invita a abrirlo** ✅ → el dia **cerrado** ✅ **dice que no se puede** ✅ y quien lo reabriera **necesita `cash_day.reopen`** ✅ ✅ → y un usuario **sin ese permiso** ✅✅ **no ve** una accion que no tiene ✅✅ ✅.

**Y UN ESTADO QUE LA BASE NO ADMITE ES UN DIA QUE NO ESTA ABIERTO** ✅ (la lectura mas sola ✅ — la que no promete ✅ ✅).

**Y EL COBRO SIGUE RECHAZANDOSE** ✅ cuando la caja no esta abierta ✅ (esa regla **no se toca** ✅ ✅) → y el E2E ✅✅ lo sigue afirmando ✅✅.

### Lo que queda abierto, con nombre

- 🟡 **EL E2E AFIRMA LOS TRES ESTADOS POR HTTP Y POR NAVEGADOR** ✅✅, pero la marca del enlace activo ✅ se afirma como relacion de rutas ✅ (heredado ✅ de la F3-43 ✅ ✅).
- 🟡 **LA PANTALLA DEL DIA Y LA DEL MOSTRADOR** leen el mismo contrato ✅✅, pero la **pantalla del dia** ✅ no distingue todavia ✅✅ entre "cerrada" ✅ y "reabierta" ✅✅ (el aviso ✅ del mostrador ✅ si ✅ ✅).

### F3-46 — El BACKOFFICE DE LAS TRANSFERENCIAS: el stock se mueve entre almacenes, y se ve (PR #258)

**LA LISTA DECIA POCO Y NO PAGABA**: el limite de 50 traslados ✅ ✅ era una **pantalla** ✅ ✅, no la lista ✅ ✅ → y cada fila ahora dice ✅ su numero ✅ ✅, sus dos almacenes ✅ ✅, su fecha ✅ ✅, su estado ✅ ✅ y **su importe** ✅ ✅ (el valor de la mercaderia ✅ ✅ — el mismo que dice el inventario valorado ✅ ✅ ✅ ✅).

**Y LA FICHA DICE SI LLEGO** ✅ ✅ → un traslado **en transito** ✅ ✅ es un stock que **no esta en ningun sitio** ✅ ✅ (ni en el origen ✅ ni en el destino ✅ ✅) y su valor **falta** del inventario ✅ ✅ ✅ ✅ → y la ficha lo dice ✅ ✅ → porque un traslado en transito **sin explicar** ✅ ✅ parece un stock perdido ✅ ✅ ✅ ✅.

**Y EL VALOR DEL STOCK EN CAMINO ES DOMINIO** ✅ ✅ (`TransferTransit` ✅ ✅), no una deduccion de la pantalla ✅ ✅ → si no, la ficha ✅ ✅ y el inventario valorado ✅ ✅ dirian **dos cifras** ✅ ✅ ✅ ✅.

**Y EL COSTE DE LA LINEA SE VE EN EL SELECTOR DE LOTE** ✅ ✅ (el del lote de salida ✅ ✅, no el precio de venta ✅ ✅) → y la ficha tiene su **anular** ✅ ✅ (solo desde borrador ✅ ✅ ✅ ✅, con su motivo ✅ ✅, y **no se borra** ✅ ✅ ✅ ✅) → con el stock ya en camino ✅ ✅ ✅ ✅, devolver la mercaderia al origen ✅ ✅ es **otra operacion** ✅ ✅ ✅ ✅.

**Y LA CANCELACION ES UNA SOLA COSA** ✅ ✅ (la lista ✅ ✅ y la ficha ✅ ✅ cancelan **lo mismo** ✅ ✅: un texto repetido ✅ ✅ son dos verdades ✅ ✅ ✅ ✅) → y el borrador ✅ ✅ que decia *"el stock llego"* ✅ ✅ ✅ ✅ (una **mentira** ✅ ✅ ✅ ✅) ahora es **neutro** ✅ ✅.

### Lo que queda abierto, con nombre

- 🔴 **EL STOCK EN TRANSITO SIGUE SIN CUENTA NI ROL** ✅ ✅ (la 4.4 ✅ ✅ ✅ ✅ ✅): su valor **falta** del inventario ✅ ✅ ✅ ✅ → hacen falta un rol `inventory_in_transit` ✅ ✅ + una cuenta ✅ ✅ + **DOS** asientos ✅ ✅ ✅ ✅ → **decision de contabilidad y del mantenedor** ✅ ✅ ✅ ✅.
- 🟡 **LA SUITE COMPLETA** ✅ ✅ es de la CI ✅ ✅ (no se corrio entera en local ✅ ✅ ✅ ✅).
- 🟡 **EL E2E NECESITA EL BUILD AL DIA** ✅ ✅ (los `data-testid` ✅ ✅ viven en el bundle ✅ ✅ ✅ ✅).
- 🔸 **D3 Y D4 NO TUVIERON EL ROJO PRIMERO** ✅ ✅ (su ruta ✅ ✅ y su prop ✅ ✅ ya existian ✅ ✅ de la F3-39 ✅ ✅ ✅ ✅) → se compenso con el E2E ✅ ✅ ✅ ✅ y **se demostro que no es vacio** ✅ ✅ ✅ ✅: quitando el coste del selector ✅ ✅ el E2E **cae en rojo** ✅ ✅ (`Expected substring: "Bs. 1.20"` ✅ ✅ vs `"1 · 17.0000 · 1.2000"` ✅ ✅ ✅ ✅) ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅.

### F3-47 — El STOCK EN TRANSITO CON CUENTA Y ROL: lo que viaja ya vale, y vale en el libro (PR #260)

**UN TRASLADO EN TRANSITO ERA UN STOCK QUE NO ESTABA EN NINGUNA CUENTA** ✅ ✅: no en el origen ✅ ✅, ni en el destino ✅ ✅, y **su valor faltaba** del inventario ✅ ✅ ✅ ✅ → ahora **la mercaderia que viaja tiene cuenta** ✅ ✅ ✅ ✅ (el rol nuevo `inventory_in_transit` ✅ ✅ ✅ ✅, un valor **nuevo** del enum de Postgres ✅ ✅ ✅ ✅ ✅ — como el `gift_card_liability` ✅ ✅ de la F3-34 ✅ ✅ ✅ ✅ ✅) ✅.

**Y LA CONTABILIDAD SON DOS ASIENTOS, UNO POR TIENDA** ✅ ✅ ✅ ✅ (el libro ✅ ✅ guarda **una tienda por asiento** ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ → un movimiento entre dos cuentas de dos tiendas ✅ ✅ **no cabe** ✅ ✅ ✅ ✅) ✅ → al **confirmar** ✅ ✅, el asiento del **ORIGEN** ✅ ✅ (DEBE: mercaderia en transito ✅ ✅ / HABER: inventario del origen ✅ ✅ ✅ ✅) ✅ → al **recibir** ✅ ✅, el del **DESTINO** ✅ ✅ (DEBE: inventario del destino ✅ ✅ ✅ ✅ / HABER: mercaderia en transito ✅ ✅ ✅ ✅) ✅ → y **cada uno cuadra por dentro** ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ ✅.

**Y LA CADENA NETA A CERO** ✅ ✅: la cuenta en transito queda **+30,0000** en el libro del origen ✅ ✅ y **−30,0000** en el del destino ✅ ✅ → la suma de los dos es **0,0000** ✅ ✅ → la partida doble esta repartida ✅ ✅ ✅ ✅ (cada tienda contabiliza su lado ✅ ✅ ✅ ✅) ✅ → y la cuenta **se vacia** ✅ ✅ cuando el traslado llega ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅.

**Y EL NUMERO DE CUENTA SIGUE UN CRITERIO** ✅ ✅: **`1310000`** ✅ ✅ (mercaderia en transito ✅ ✅ ✅ ✅) ✅ ✅ → el **siguiente codigo libre del grupo 13** ✅ ✅ ✅ ✅ → el **mismo criterio** ✅ ✅ ✅ ✅ con el que la F3-34 ✅ ✅ tomo `2120000` ✅ ✅ ✅ ✅ (el siguiente libre del grupo 21 ✅ ✅) ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ ✅.

**Y EL AVISO VIEJO SE RETIRA** ✅ ✅ ✅ ✅: *"las dos tiendas tienen cuentas distintas"* ✅ ✅ ✅ ✅ **ya no es cierto** ✅ ✅ ✅ ✅ (con cuentas distintas ✅ ✅ cada tienda asienta **su lado** ✅ ✅ ✅ ✅) ✅ → el nuevo dice cuando a una tienda **le falta** la cuenta ✅ ✅ ✅ ✅ → y **el hecho no se bloquea** ✅ ✅ ✅ ✅ (el stock se mueve ✅ ✅ ✅ ✅ y se avisa ✅ ✅ ✅ ✅: el criterio de la F3-07 ✅ ✅ ✅ ✅ ✅) ✅.

### Lo que queda abierto, con nombre

- 🔴 **NINGUN INFORME MUESTRA EL VALOR EN CAMINO** ✅ ✅: el libro ✅ ✅ ya lo dice ✅ ✅ (la cuenta `1310000` ✅ ✅ ✅ ✅) ✅ → pero el **inventario valorado** ✅ ✅ ✅ ✅ **sigue sin** contar el stock en camino ✅ ✅ ✅ ✅ → y **no hay** informe que enseñe la cuenta en transito ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ → el unico que lo ve ✅ ✅ es el backoffice ✅ ✅ (la ficha del traslado ✅ ✅ ✅ ✅) ✅ ✅ ✅ ✅.
- ⚠️ **DOS TIENDAS CON CUENTAS DE TRANSITO DISTINTAS NO NETEAN LA CADENA A CERO** ✅ ✅ ✅ ✅: cada libro local ✅ ✅ esta bien ✅ ✅ ✅ ✅ → pero el "en camino" ✅ ✅ de la cadena ✅ ✅ queda **partido** ✅ ✅ ✅ ✅ → es configuracion ✅ ✅ ✅ ✅, no un defecto ✅ ✅ ✅ ✅ → y **nadie lo avisa** ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ ✅ ✅.
- ⚠️ **LA DEVOLUCION DE LA MERCADERIA EN CAMINO AL ORIGEN NO EXISTE** ✅ ✅ ✅ ✅: con el stock en camino ✅ ✅ ✅ ✅ no se puede anular ✅ ✅ ✅ ✅ (solo desde borrador ✅ ✅ ✅ ✅) → devolverla ✅ ✅ es **otra operacion** ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅.
- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** ✅ ✅ ✅ ✅ (un enum de Postgres ✅ ✅ ✅ ✅ no tiene `DROP VALUE` ✅ ✅ ✅ ✅) → la vuelta atras del rol ✅ ✅ ✅ ✅ es **manual** ✅ ✅ ✅ ✅ ✅ (y solo vale con la base sin asientos de traslado ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ ✅) ✅ → misma deuda que la F3-42 ✅ ✅ ✅ ✅ ✅✅ ✅ ✅ ✅ ✅ ✅ ✅.

### F3-48 — El VALOR EN CAMINO SE INFORMA: lo que viaja ya no es invisible (PR #262)

**EL LIBRO YA LO DECIA Y NADIE LO VEIA**: desde la F3-47 la mercaderia en transito tiene cuenta (`1310000`) y rol, y se asienta en DOS asientos (uno por tienda) — pero **ningun informe lo ensenaba** y el **inventario valorado no la contaba**: el unico sitio donde se veia era la ficha del traslado.

**Y LA CIFRA ES DEL DOMINIO** (`TransferService::transitOf()` suma `transit()`): la ficha, el inventario valorado y el informe nuevo leen **la misma** — dos pantallas con dos cifras serian dos verdades, y el E2E lo afirma comparandolas.

**Y EL VALOR EN CAMINO ES UNA LINEA PROPIA**: el valor de los lotes **no se infla en silencio**; el total que lo incluye **dice que lo incluye**.

**Y EL INFORME DEL TRANSITO EXPLICA, NO SOLO ENSENA**: saldo por tienda, neto de la cadena y, cuando no netea, los **motivos que puede probar** (`stock_on_the_road`, `different_accounts`, `store_without_account`, `partial_scope`) — y `netted` exige neto cero **Y** cada cuenta cerrada por dentro. El neto cruza tiendas con el **`ReportScope` que ya existe**: ningun permiso nuevo.

### Lo que queda abierto, con nombre

- ⚠️ **LA DEVOLUCION DE LA MERCADERIA EN CAMINO AL ORIGEN NO EXISTE** (heredado de la F3-46): con el stock en camino no se puede anular; devolverla es **otra operacion**.
- ⚠️ **DOS TIENDAS CON CUENTAS DE TRANSITO DISTINTAS** ya no pasan desapercibidas (el informe lo explica), pero **nadie lo avisa en la configuracion**: es configuracion, no un defecto.
- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** (heredado de la F3-42 y la F3-47): la vuelta atras del rol sigue siendo **manual**.
- 🟡 **EL ROJO PRIMERO NO SE PUEDE AFIRMAR**: el subagente murio por el limite de tokens del plan y no dejo constancia; el **verde** si esta verificado (7 tests / 49 aserciones, E2E 4, `pint`, `lint`, `typecheck`, `build`, y la CI en los tres jobs).

### F3-49 — LA DEVOLUCION DE LA MERCADERIA EN CAMINO AL ORIGEN: lo que viaja puede volver (PR #264)

**UN TRASLADO EN CAMINO NO TENIA SALIDA**: solo se anulaba desde BORRADOR, y con el stock ya en camino la mercaderia se quedaba en ningun sitio para siempre. La unica salida era `cancelled`, que **miente** (anular es "nunca salio") y no devuelve nada.

**Y DEVOLVER NO ES ANULAR**: el estado es `returned`, y son dos hechos distintos. El stock vuelve al **LOTE EXACTO del que salio** (lo dice la traza), el consumo y la traza **no se borran**, y **no nace ningun lote nuevo**. Una linea sin traza no se puede devolver: no hay a que lote reponerla, y la operacion entera se revierte.

**Y EL LIBRO NO SE REESCRIBE**: el asiento de la salida se queda escrito, y la vuelta escribe **OTRO** en el origen (DEBE inventario / HABER mercaderia en transito). La cuenta `1310000` del origen vuelve a **cero**, y el destino no tiene ningun asiento que revertir porque nunca recibio.

**Y ES UNA SOLA TRANSACCION, CON MOTIVO, Y SOLO EN TRANSITO**: stock, libro, estado y motivo, o nada. Un borrador no se devuelve (eso es anular) y un traslado recibido tampoco (se devuelve con la operacion del destino). El permiso es el de la anulacion: `transfer.create`.

### Lo que queda abierto, con nombre

- ⚠️ **DOS TIENDAS CON CUENTAS DE TRANSITO DISTINTAS** siguen sin avisarse en la configuracion (lo explica el informe del transito, F3-48): es configuracion, no un defecto.
- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** (heredado de la F3-42 y la F3-47): la vuelta atras del rol `inventory_in_transit` sigue siendo **manual**.
- 🟡 **LA DEVOLUCION NO TIENE E2E PROPIO**: el recorrido en navegador no esta escrito (el E2E del flujo de las transferencias sigue verde, 4 passed, pero no devuelve un traslado). Lo cubren los tests de Feature por HTTP.
- 🟡 **EL INVENTARIO DE FRASES DEL DOMINIO CRECIO A 241** (200 copy + 41 diagnostico): tres `throw` nuevos, los tres de copy. El escaner cuenta cada `throw` con codigo, no solo los literales.

### F3-50 — EL E2E DE LA DEVOLUCION AL ORIGEN: el recorrido que faltaba (PR #266)

**LA OPERACION ESTABA CERRADA Y SU RECORRIDO NO**: la F3-49 devuelve la mercaderia en camino al origen, pero nada lo probaba en una PAGINA. Los tests de Feature lo afirman por HTTP, y un boton deshabilitado sin motivo, o una ficha que no dice donde esta el stock, solo se ven en un navegador.

**Y EL RECORRIDO AFIRMA LO QUE VE LA PERSONA**: declarar, despachar y devolver. Sin motivo, el boton de confirmar NO confirma. Con motivo, la ficha dice que la mercaderia **volvio**, el bloque del valor en camino **desaparece** y el motivo **queda escrito**. Y ni una clave en crudo.

**Y UN ERROR DE PROCESO, DICHO**: el test se subio por error DIRECTO a `main` (`a38bf0b`) y se revirtio (`b805962`) antes de abrir el PR. La cadena exige un PR por unidad, y el PR #266 lo devolvio a su sitio.

### Lo que queda abierto, con nombre

- ⚠️ **DOS TIENDAS CON CUENTAS DE TRANSITO DISTINTAS** siguen sin avisarse en la configuracion (lo explica el informe del transito, F3-48).
- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** (heredado de la F3-42 y la F3-47): la vuelta atras del rol `inventory_in_transit` sigue siendo manual.
- 🟡 **LA ISSUE #255 (F3-45) SIGUE ABIERTA** aunque su PR #256 esta fusionado.
- 🟡 **EL "SIGUIENTE" DEL APPLY-PROGRESS Y EL `AGENTS.md` ESTAN DESFASADOS**: dicen que la Fase 3 va 11-12 de 14 cuando ya va por la F3-50.

### F3-51 — LA COTIZACION SE ENTREGA POR CORREO: el aviso con el enlace a su papel (PR #268)

**LA OFERTA SALIA DE LA TIENDA Y NO LLEGABA AL CLIENTE**: el papel y la cola de impresion ya estaban (F3-37), pero la cotizacion no se podia ENVIAR. Una oferta que nadie recibe es una oferta que nadie puede aceptar.

**Y EL CORREO LLEVA EL ENLACE, NO UN ADJUNTO**: no hay motor de PDF (el PDF es el navegador imprimiendo), y un adjunto seria un fichero que nadie puede generar. Es el mismo criterio que el correo del comprobante (F3-12).

**Y EL ENLACE ES UNA URL FIRMADA Y TEMPORAL**: el cliente no tiene sesion ni permiso, y la FIRMA es su credencial. Caduca, y sin la firma no se abre nada. Y el contenido es EL MISMO que el de la puerta de la tienda: un papel con dos puertas no puede tener dos contenidos.

**Y LAS CIFRAS DEL CORREO SON LAS DEL PAPEL**: las lee el mismo motor (`QuotationTemplate`), no una aritmetica aparte. Y SIN CORREO DEL CLIENTE NO SE ENVIA, y UNA CANCELADA TAMPOCO: la regla vive en el servidor, no solo en el boton.

### Lo que queda abierto, con nombre

- ⚠️ **DOS TIENDAS CON CUENTAS DE TRANSITO DISTINTAS** siguen sin avisarse en la configuracion (lo explica el informe del transito, F3-48).
- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** (heredado de la F3-42 y la F3-47): la vuelta atras del rol `inventory_in_transit` sigue siendo manual.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE NI REINTENTOS**: se envia una vez, en el momento. La maquinaria de acuse, lease y reintentos es la de los documentos fiscales (F3-12), y la cotizacion no es un documento fiscal.

### F3-52 — LA CADENA DE TRANSITO EN LA CONFIGURACION: el plan de cuentas avisa cuando esta partida (PR #270)

**LA CADENA PARTIDA SOLO SE VEIA EN EL INFORME**: dos tiendas con cuentas de transito distintas dejan el "en camino" PARTIDO y ninguna de las dos cuentas cierra. El informe del transito lo EXPLICA (F3-48), pero es donde se mira cuando ya ha pasado: en la CONFIGURACION no se avisaba de nada.

**Y LA REGLA VIVE EN EL DOMINIO** (`ChartOfAccounts::transitChain()`): la pantalla no deduce si la cadena esta partida. Y el aviso DICE QUE CUENTA USA CADA TIENDA: un aviso que solo dice "algo va mal" no se puede arreglar.

**Y ES UN AVISO, NO UN BLOQUEO**: es configuracion, no un defecto. La asignacion se sigue permitiendo, y el aviso se va solo cuando las tiendas vuelven a usar la misma cuenta (se recarga al cambiar un rol).

### Lo que queda abierto, con nombre

- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** (heredado de la F3-42 y la F3-47): la vuelta atras del rol `inventory_in_transit` sigue siendo manual.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE NI REINTENTOS**: se envia una vez, en el momento. La maquinaria de acuse, lease y reintentos es la de los documentos fiscales (F3-12), y la cotizacion no es un documento fiscal.

### F3-53 — EL CORREO DE LA COTIZACION SE ENCOLA: un fallo del correo no pierde la entrega (PR #272)

**EL CORREO SE ENVIABA DENTRO DE LA PETICION**: si el correo fallaba, la entrega se perdia, y la respuesta decia "enviado" cuando no se habia enviado nada. Una respuesta que miente es peor que no tener respuesta: el cajero no puede detectarlo.

**Y AHORA SE ENCOLA**: un fallo del correo NO pierde la entrega (la cola reintenta y el fallo queda visible), y la peticion no espera al correo. La respuesta dice lo que paso de verdad: **202** con `queued: true`, y la auditoria registra `quotation.email_queued`.

**Y EL COPY NO MIENTE**: la pantalla dice que la cotizacion VA CAMINO del correo, no que se envio.

**Y EL ACUSE SIGUE SIENDO DE LOS DOCUMENTOS FISCALES**: la maquinaria de acuse, lease y reintentos (F3-12) es legal, y una cotizacion no es un documento fiscal. No se le inventa la misma maquinaria.

### Lo que queda abierto, con nombre

- ⚠️ **EL `down()` DEL ENUM NO QUITA EL VALOR** (heredado de la F3-42 y la F3-47): la vuelta atras del rol `inventory_in_transit` sigue siendo manual.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-54 — LA VUELTA ATRAS DE UN ROL DE ENUM: se niega si tiene asientos, y retira el rol cuando no los tiene (PR #274)

**EL ROLLBACK MENTIA**: las cinco migraciones que anaden un valor al enum `account_role` tenian un `down()` que NO HACIA NADA. PostgreSQL no tiene `DROP VALUE`, y una migracion que solo anade un valor no tiene nada mas que deshacer — pero el rollback "tenia exito" sin cambiar nada, y las tiendas se quedaban con un rol que el codigo revertido ya no conoce.

**Y LO QUE SI SE PUEDE DESHACER ES EL ROL**: la vuelta atras SE NIEGA si el rol tiene asientos (retirarlo dejaria movimientos huerfanos, y un rollback que deja la base peor es peor que no tener rollback), y RETIRA el rol de las tiendas cuando no los tiene. El valor del enum se queda, y se dice por que.

**Y ES UNA REGLA DE CLASE**: las cinco migraciones comparten el trait `EnumRoleRollback`, y no cinco copias que se quedan viejas.

### Lo que queda abierto, con nombre

- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-55 — LA FICHA DE LA VENTA DICE SI SU DIA ESTA CERRADO, y ofrece el camino para reabrirlo (PR #276)

**EL SERVIDOR DECIA QUE NO, Y LA PANTALLA NO DECIA POR DONDE SEGUIR**: una venta de un dia cerrado no se anula sin reabrir ese dia (el Z sellado es el cierre HECHO), y el servidor ya lo dice con un 422. Pero la ficha lo dejaba ahi: un callejon sin salida.

**Y AHORA LA FICHA LO DICE Y OFRECE EL CAMINO**: el estado del dia lo lee el DOMINIO (`CashRegisterService::statusFor()`), no la pantalla, y el aviso lleva el enlace al dia de la caja a quien puede reabrirlo. SIN el permiso, el aviso es solo texto: un enlace que no lleva a ningun sitio es una trampa (el criterio de la F3-19).

**Y CON EL DIA ABIERTO NO HAY AVISO**: un aviso que aparece cuando no hay nada que avisar es un aviso que nadie lee.

### Lo que queda abierto, con nombre

- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-56 — EL REINTENTO Y LA REIMPRESION DEJAN CONSTANCIA EN LA AUDITORIA (PR #278)

**LA AUDITORIA DE LA IMPRESION CUBRIA LA REVOCACION DEL AGENTE Y NO ESTAS DOS**: un ticket reimpreso, o reintentado a mano, no dejaba rastro de quien lo hizo. Era el hueco de la F2-13, dejado abierto a proposito.

**Y AHORA LAS DOS DEJAN CONSTANCIA**: el reintento y la reimpresion escriben su fila (`print_job.retried`, `print_job.reprinted`), con el actor, la IP y la tienda. Y la reimpresion **dice que trabajo reimprimio**: una reimpresion sin el original no se puede revisar.

**Y LA CONSTANCIA LA ESCRIBE EL BORDE, NO EL DOMINIO**: el dominio tambien reencola los trabajos cuyo lease CADUCO (el bombeo), y eso es una MAQUINA sin actor. La auditoria es del ACTO DE ADMINISTRACION, y ese acto vive en la pantalla. (Escribirla en el dominio hacia que el bombeo dejara una fila por cada lease caducado, y el hueco de bloqueos aparecio ahi.)

**Y CUATRO DEUDAS DE LA LISTA ESTABAN CADUCAS**: los botones de revocar/restaurar un agente ya estaban (llaman a la API, con su dialogo y su permiso) · el heartbeat ya filtra `transport = 'lan_agent'`, asi que no sobreestima su trabajo pendiente · y la reimpresion del Z **ya se auditaba** (`cash_close.reprinted`, con su motivo y el trabajo anterior), que es lo que hacia pensar que faltaba. Se quitan de la lista porque ya no son deuda.

### Lo que queda abierto, con nombre

- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-57 — EL CSS TERMICO VIVE EN UN SOLO SITIO: el Z y el comprobante dejan de copiarlo (PR #280)

**UN MISMO PAPEL, COPIADO DOS VECES**: el Z y el comprobante fiscal salen por la MISMA impresora, y su CSS estaba COPIADO en las dos vistas (44 reglas de base mas el bloque `@media print`). Una copia se queda vieja, y las dos acaban siendo papeles distintos que salen por la misma impresora.

**Y AHORA VIVE EN DOS PARTIALS COMPARTIDOS**: la base del papel termico y el bloque de impresion, y cada vista conserva SUS reglas propias encima (lo que se comparte es el papel, no el documento).

**Y EL CSS QUE SALE ES EXACTAMENTE EL MISMO QUE ANTES** (reglas y orden, comprobado contra el original): son DOS partials y no uno porque el bloque de impresion va DESPUES de las reglas de cada documento, y un solo include lo moveria antes.

**Y NO VUELVE A COPIARSE**: una prueba vigila que ninguna de las dos vistas vuelva a traer la base.

### Lo que queda abierto, con nombre

- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-58 — LA SENAL DEL VEREDICTO ES VERDAD: la tienda demo no bloquea, el codigo de salida no miente y el despliegue sabe que existe el legacy (PR #284)

**EL MECANISMO DEL CORTE MENTIA EN TRES SITIOS**, y la estimacion (`docs/estimacion-del-corte.md`) los destapo:

- la **tienda de demostracion** bloqueaba el veredicto POR EL MOTIVO EQUIVOCADO (sus saldos no se certifican nunca, y sus 11 stocks sin cargar hacian decir "no se puede hacer" por una tienda de mentira). Ahora no cuenta, y **no se esconde**: el resumen dice cuantas quedan fuera;
- el **codigo de salida del ensayo** era SIEMPRE 0 sin `--confirm`, aunque los interruptores que el dia exige estuvieran mal (y la guia dice que "el codigo de salida es el veredicto"). Ahora el codigo ES el veredicto, con y sin `--confirm`: lo que no cambia es que sin `--confirm` no se escribe NADA;
- y **`.env.example` no mencionaba las claves `LEGACY_DB_*`**, que `config/database.php` si lee: quien despliega no sabia que el legacy existia, ni como se conecta.

### Lo que queda abierto, con nombre

- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-59 — El ensayo del corte cubre la EXTRACCION: el legacy se extrae a si mismo (PR #286)

**EL ENSAYO NO TOCABA NUNCA LA CONEXION `legacy`**: el operador tenia que extraer el CSV y el catalogo a mano y pasarselos. La extraccion era uno de los **dos pasos del corte que no se ensayaban** (el otro es el apagado del `sync.php`, que no se puede ensayar desde el v2 porque es otro servidor).

**Y AHORA EL ENSAYO SE EXTRAE A SI MISMO**, con los MISMOS comandos que el dia usa (`ops:extract-legacy-balances` y `ops:extract-legacy-catalogue`): con `--legacy` el comando extrae primero, a un directorio temporal, y ensaya el dia entero con esa extraccion. La fecha la valida la extraccion (una sola regla para `--as-of`) y la tienda del legacy es un espacio de identificadores **distinto** al del v2, asi que va en su propia opcion (`--legacy-store`).

**Y LOS CONTRATOS NO SE AMBIGUAN**: `--csv` y `--legacy` son mutuamente excluyentes (falla con el nombre de los dos, no ignora uno en silencio), y sin `--legacy` el ensayo es **exactamente** el de antes. La extraccion escribe **ficheros, no datos**: el temporal se borra siempre (la evidencia que se archiva con el acta es la **salida** del comando, no los ficheros), y el mensaje "no se ha escrito NADA" pasa a decir "nada **en la base de datos**".

### Lo que queda abierto, con nombre

- 🔴 **EL APAGADO DEL `sync.php` SIGUE SIENDO MANUAL**: es el otro de los dos pasos que no se ensayan, y no se puede ensayar desde el v2 (es otro servidor). La evidencia es fechada, en la guia.
- 🔴 **LAS 4 CONSULTAS DEL EXTRACTOR CONTRA EL MYSQL REAL SIGUEN SIN VERIFICAR**: la CI no tiene MySQL y los tests corren contra el espejo. Se verifican en el primer ensayo de enero.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-60 — La guia del ensayo: el dia del corte se ensaya de punta a punta (PR #288)

**EL GUION DEL DIA EXISTIA, LO QUE NO EXISTIA ERA COMO ENSAYARLO**: la guia del corte daba el `DB_DATABASE=...` de una linea y ya. nobody sabia como se montaba la base de usar y tirar, ni que se guardaba como evidencia, ni que hacer si el ensayo fallaba.

**Y AHORA HAY UNA GUIA QUE SE HA CORRIDO DE VERDAD**: `docs/guia-del-ensayo.md` dice como se monta la base (un **CLON** de la base real del v2, porque una base recien sembrada solo trae el catalogo de demostracion y los identificativos del legacy no resuelven), como se corre el ensayo (que extrae, carga, firma, aplica y comprueba), que se guarda (la **SALIDA** del comando y el checklist `--json`, con fecha y operador: los ficheros de la extraccion son la ENTRADA y el comando los borra), que se hace si falla (el ensayo es idempotente: se repite) y las trampas.

**Y LA EVIDENCIA SE COMPRUEBA, NO SE SUPONE**: el ensayo se ejecuto contra el espejo de pruebas y su salida real (veredicto, checklist, segundo ensayo sin duplicar nada) esta en la guia. Un guion escrito sin ensayar es una lista de intenciones.

### Lo que queda abierto, con nombre

- 🔴 **LA TIENDA DE DEMOSTRACION BLOQUEA LA PUERTA DEL ARRANQUE**: `ops:check-opening-balances` **no** la excluye (el checklist si, desde la F3-58). En una base sembrada el ensayo acaba en "esto es lo que falta" por una tienda de mentira. La guia lo dice (§1.3, §4) y hay que decidir si se arregla en el codigo o se apaga en la base real el dia del corte.
- 🔴 **EL ENSAYO CONTRA EL LEGACY REAL (MySQL)**: el espejo es PostgreSQL (la CI no tiene MySQL), asi que probar la consulta no es probar el motor. Es B9 de la estimacion, y se cierra en enero.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-61 — La puerta del arranque tampoco cuenta la tienda de demostracion (PR #290)

**EL MISMO DEFECTO, EN SU HERMANO**: la F3-58 quito la tienda de demostracion del CHECKLIST, pero la PUERTA (`ops:check-opening-balances`) **tiene su propia iteracion de tiendas** y se quedo atras. Consecuencia verificada: el ensayo del corte **nunca** podia dar "se puede hacer" en una base sembrada, porque la tienda de mentira pedia 13 certificaciones. La F3-60 lo documento como rodeo (apagarla a mano en la base de usar y tirar).

**Y AHORA LA REGLA VIVE EN UN SOLO SITIO**: `app/Domain/Stores/BusinessStores.php` define "las tiendas DEL NEGOCIO" (activas menos la de demostracion) y las dos consumen esa misma definicion. El literal `DEMO` **se escribe una vez** (estaba en 14 ficheros de `app/` y `database/seeders/`), y un guardian de arquitectura barre `app/` y `database/seeders/` y falla si aparece en un segundo sitio, diciendo los ficheros.

**Y POR QUE NO EN LA SEMBRADORA**: la sembradora ESCRIBE la tienda de demostracion; la regla que la EXCLUYE la leen el dominio y los comandos. Si la definicion viviera en la sembradora, el dominio dependeria de `database/seeders/`: la dependencia al reves. Y no en el checklist, porque el checklist es **uno de los dos** consumidores: una regla que consumen dos no puede vivir en uno de ellos. **Justo asi nacio este defecto.**

**Y NO SE ESCONDE**: la puerta dice cuantas tiendas de demostracion dejo fuera y por que, con la misma linea compartida que el checklist. Y UNA TIENDA REAL SIN CERTIFICAR SIGUE BLOQUEANDO (codigo 1). El rodeo de la guia desaparece.

### Lo que queda abierto, con nombre

- 🔴 **EL ENSAYO CONTRA EL LEGACY REAL (MySQL)**: el espejo es PostgreSQL (la CI no tiene MySQL), asi que probar la consulta no es probar el motor. Es B9 de la estimacion, y se cierra en enero.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-62 — El POS no ofrece la tienda de demostracion, y el despliegue avisa si la encuentra (PR #292)

**LA REGLA EXISTIA, PERO EL POS TENIA SU PROPIA NOCION**: la F3-61 la puso en un solo sitio, pero el selector de tienda y la caja seguian con la suya, asi que en una instalacion real el cajero podia **operar y vender en la tienda de demostracion** (sin cuentas, sin perfil fiscal de produccion, sin nada del negocio).

**Y AHORA EL POS LEE LA MISMA REGLA**: `BusinessStores` decide que tienda cuenta, y la consumen **cuatro** comandos (la puerta, el checklist, el POS y el despliegue). Si el ambito del usuario **solo** tiene la tienda de demostracion, el selector **no ofrece nada**: no una tienda de mentira.

**Y EL DESPLIEGUE AVISA** (no bloquea: un dato de una instalacion real se avisa) si encuentra una tienda de demostracion **activa**, y dice que hacer: desactivarla en esa base. La instalacion de demostracion (recien sembrada, sin tiendas del negocio) **sigue cobrando** en su tienda de demostracion, que es lo suyo.

**Y LA VENTA DE HUMO SIGUE EN LA TIENDA DE DEMOSTRACION**, pero la **encuentra por su clave natural** (`code_name = 'DEMO'`), no por un id suelto que depende del orden de la siembra.

### Lo que queda abierto, con nombre

- ⚡ **LA INSTALACION REAL TIENE QUE DESACTIVAR LA TIENDA DE DEMOSTRACION**: el despliegue lo dice (avisa, no bloquea). Es el hito D-14 de la estimacion.
- ⚡ **EL ENSAYO CONTRA EL LEGACY REAL (MySQL)**: el espejo es PostgreSQL (la CI no tiene MySQL), asi que probar la consulta no es probar el motor. Es B9 de la estimacion, y se cierra en enero.
- ⚡ **LA MATRIZ DE PRECIOS DEL CATALOGO DEL BACKOFFICE SIGUE LISTANDO LA TIENDA DE DEMOSTRACION**: es el precio por tienda del catalogo, no el selector de la caja.
- ⚡ **EL ALCANCE DEL ROL SIGUE INCLUYENDO LA TIENDA DE DEMOSTRACION**: el ambito es de lectura (regla de la F3-11) y el corte y sus saldos no se tocan.
- ⚡ **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-63 — El mapa funcional del legacy contra el v2: que funcion falta (PR #294)

**NADIE HABIA COMPROBADO QUE EL v2 SUSTITUYA TODO EL LEGACY**: su plan (Fases 0-3) estaba cerrado, y el corte es el 30 de enero de 2027. Una funcion que falte no se descubre en enero: se descubre el dia que el cajero la busca.

**Y LA AUDITORIA FUNCTION POR FUNCTION (90 pantallas del legacy, no por nombres: por lo que hacen) DICE QUE FALTA BASTANTE**: 14 cubiertas, 27 cubiertas con diferencia y **49 FALTAN**. Y de los 94 defectos del legacy: **74 resueltos, 20 arrastrados y NINGUNO de los P0 se repite** (los 20 arrastrados son funciones ausentes, no bugs repetidos: no hay corrupcion de datos repetida).

**Y QUEDAN 11 UNIDADES CANDIDATAS**, con su gravedad: el **panel es un esqueleto vacio** (el cliente entra y no ve nada) · los **catalogos maestros no se administran** (categorias, marcas, unidades, cajas, alicuotas, formas de pago, monedas: solo SQL) · los **prestamos** (tablas create, nadie las lee) · los **pedidos** · el **SMS** (decidido "se conserva", sin codigo) · la **bitacora de cobros** · **9 informes** · el **alta de personas y tiendas** (un cajero o una sucursal se dan de alta por SQL) · las **cuentas del negocio** · la **configuracion editable** (1622 claves, solo SQL) · y el **precio de la linea del mostrador y los filtros de la lista de ventas**.

**Y UNA DUDA QUE ES DEL MANTENEDOR**: los pedidos tienen DOS autoridades que se contradicen (el mapa §9.1 dice que "se rehacen" y la migracion `2026_12_05_000004` dice que el `is_order` "no se porta"), y ninguna cita a la otra.

### Lo que queda abierto, con nombre

- 🔴 **11 UNIDADES CANDIDATAS** del mapa funcional (F3-64 a F3-74 en `docs/mapa-funcional-contra-el-v2.md`), con su gravedad.
- 🔴 **LA AUTORIDAD DE LOS PEDIDOS**: dos fuentes que se contradicen y no se citan. Es del mantenedor.
- 🔴 **LA INSTALACION REAL TIENE QUE DESACTIVAR LA TIENDA DE DEMOSTRACION** (hito D-14): el despliegue lo avisa.
- 🔴 **EL ENSAYO CONTRA EL LEGACY REAL (MySQL)**: B9 de la estimacion, se cierra en enero.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-71-a — Se da de alta una PERSONA desde la aplicacion (PR #296)

**UN CAJERO O UN CONTADOR NO SE DABAN DE ALTA**: la pantalla solo asignaba roles a alguien que ya existia, y el alta era SQL. La unidad cierra el alta de la **persona** (usuario, nombre, correo, movil, clave, rol y las tiendas donde opera), con su **permiso propio** (`user.create`: instalar no es supervisar), con la **frontera del rol comprobada en el servidor** y con la **auditoria** de lo que se hizo.

**Y LAS TIENDAS DEL ALTA SALEN DE LA MISMA REGLA** (`BusinessStores`): la tienda de demostracion no se ofrece cuando la instalacion tiene tiendas del negocio.

**Y QUEDA LA MITAD**: el **alta de una TIENDA** (F3-71-b) sigue sin existir: una sucursal se da de alta por SQL.

### Lo que queda abierto, con nombre

- 🔴 **F3-71-b — EL ALTA DE UNA TIENDA**: nombre, codigo natural, pais (de el salen la moneda y el perfil fiscal), zona horaria, inscripcion fiscal, plan de cuentas por defecto y el medio de pago en efectivo (sin eso la caja no cobra).
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO** (del starter de Laravel): crea personas **sin rol, sin tiendas y sin auditoria**. Es un segundo camino de alta y hay que cerrarlo.
- 🔴 **LAS 11 UNIDADES CANDIDATAS** del mapa funcional (`docs/mapa-funcional-contra-el-v2.md`): el panel vacio, los catalogos maestros, los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, el alta de tiendas, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🔴 **LA INSTALACION REAL TIENE QUE DESACTIVAR LA TIENDA DE DEMOSTRACION** (hito D-14): el despliegue lo avisa.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-71-b — Se da de alta una TIENDA desde la aplicacion (PRs #298, #301 y #303)

**UNA SUCURSAL SE DABA DE ALTA POR SQL**. Con la persona ya dada de alta (F3-71-a), faltaba la mitad: la tienda. La unidad se parto en **tres PRs encadenados** porque no cabia en el techo de revision (1 926 lineas), por las costuras que el propio dominio ofrece: el plan de cuentas por defecto, el alta en el dominio, y la pantalla.

**Y EL ALTA ESCRIBE SUS CINCO PIEZAS JUNTAS** (una transaccion: media tienda es una tienda que nadie puede usar y que nadie sabe quien dejo a medias): la tienda con su nombre y su codigo natural, su pais (de el salen la moneda y el perfil fiscal), su `store_settings` con la **zona horaria del pais** (el reloj es un dato de la tienda, no del servidor), su inscripcion fiscal, su **plan de cuentas por defecto** —que ahora vive en el **dominio** (`DefaultChartOfAccounts`), no en la sembradora— y el **medio de pago en efectivo** (sin eso la caja no cobra).

**Y LO QUE EL ALTA NO INVENTA** (escrito en el dominio): ni cuenta de caja, ni serie fiscal, ni saldos de stock, clientes o proveedores. **Un saldo lo firma una persona** (la direccion financiera), no el sistema: por eso una tienda recien creada **no tiene cuenta de caja** y por eso la puerta del arranque **no la bloquea** (no hay nada que bloquear) pero **en cuanto tiene algo que certificar la nombra y dice que le falta**.

**Y LA PANTALLA NUEVA `/tiendas`** lista **las tiendas del negocio** (la de demostracion, fuera, por la regla de la F3-61) y su alta tiene su propio permiso (`store.create`: instalar una tienda no es supervisar la tienda activa) y su auditoria (`store.created`).

### Lo que queda abierto, con nombre

- 🔴 **LA CUENTA DE CAJA DE LA TIENDA NUEVA**: un SALDO, y lo firma una persona, no el sistema.
- 🔴 **LA SERIE FISCAL DE LA TIENDA NUEVA**: el rango lo concede una autoridad (pantalla fiscal de la F3-01).
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO** (del starter de Laravel): crea personas **sin rol, sin tiendas y sin auditoria**. Es un segundo camino de alta y hay que cerrarlo.
- 🔴 **EL AMBITO DE TIENDAS DE LOS ROLES NO AMPLIA SOLO**: una tienda recien creada hay que meterla a mano en `role_store_scopes`.
- 🔴 **LAS 11 UNIDADES CANDIDATAS** del mapa funcional (`docs/mapa-funcional-contra-el-v2.md`): el panel vacio, los catalogos maestros, los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-64 — El panel dice como va el negocio (PRs #307, #308 y #309)

**EL CLIENTE ENTRABA Y NO VEIA NADA**: la pantalla principal era el `PlaceholderPattern` del starter (37 lineas, cero informacion). La unidad lo partio en **tres PRs apilados** (1 616 lineas no cabian en el techo), con el patron de la cadena: dominio, puerta y pantalla.

**Y EL PANEL DICE COMO VA EL NEGOCIO DE LA TIENDA ACTIVA**: su nombre, su **fecha de negocio** (no la del servidor: un panel que cambia de cifra a medianoche no sirve para cerrar el dia) y el estado del dia · **las ventas del dia** (cuantas, total, impuesto) · **la caja del dia** (lo que entro, el saldo en curso, el desglose por medio de pago, la diferencia) · **lo que se esta acabando** (existencias bajo el umbral, por lotes) · y **lo que espera una decision** (las solicitudes de anulacion pendientes, solo para quien puede ejecutarlas).

**Y TRES DECISIONES QUE IMPORTAN**: el panel es de **UNA** tienda (la activa: ahi se opera; el ambito del rol es lo que se puede *leer*, y las listas y los reportes siguen por `scopeIds()`) · **no ofrece acciones** (ni un formulario ni un boton: la botonera de nueve botones del legacy no se replica) · y si la tienda no declara cuenta de efectivo, la caja sale **con el aviso**: un saldo en curso inventado es peor que un hueco visible. Sin tienda activa no hay panel (409 con el motivo del catalogo).

### Lo que queda abierto, con nombre

- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO** (del starter de Laravel): crea personas **sin rol, sin tiendas y sin auditoria**. Es un segundo camino de alta y hay que cerrarlo.
- 🔴 **LAS 10 UNIDADES CANDIDATAS** que quedan del mapa funcional (`docs/mapa-funcional-contra-el-v2.md`): los catalogos maestros, los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL PANEL NO TIENE FILTRO DE PERIODO** (el legacy si): hoy es **siempre** el dia de negocio. El mes y el periodo son de los reportes.
- 🟡 **EL PANEL NO ENSEÑA LOS DEPOSITOS Y RETIROS DEL DIA** (el legacy si): el v2 no tiene un servicio de *lectura* de los movimientos bancarios del dia, y que movimiento cuenta como "del dia" es una regla de negocio que merece su unidad.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-65-a — Los catalogos maestros tienen reglas: se dan de alta, se editan y se apagan (PR #311)

**EL CATALOGO NO SE PODIA ADMINISTRAR**: categorias, marcas, unidades y cajas eran **selectores** (el dia que el cliente quisiera una categoria, habia que tocar la base a mano). La unidad es la primera de la cadena de seis: el **dominio** de las taxonomias.

**Y LAS REGLAS SON LAS DE TODO LO DEMAS**: se dan de alta (codigo, nombre y, en las categorias, su **padre** —el arbol no admite ciclos—), se editan, y **se apagan**: un maestro que se usa **no se borra** (ADR-0004), asi que la operacion es apagar, no destruir. Y el producto **deja de ofrecer un maestro apagado**.

**Y EL CODIGO ES CLAVE NATURAL**: no se normaliza a mayusculas (el corte busca `alimentos`; transformarlo dejaria de ser la clave que el corte busca) pero su unicidad **no distingue mayusculas**.

**Y LA COLUMNA QUE FALTA DE VERDAD** (`is_active` en los cuatro maestros) entra **sin tablas nuevas**: sin ella, "apagar" no tenia donde vivir.

**Y TRES HALLAZGOS QUE IMPORTAN**: los vinculos por tienda (`brand_stores`, `category_stores`, `unit_stores`, `box_stores`) **existen en el esquema y NADIE los lee**; el unico vinculo que se lee hoy es `payment_method_stores.status` (la caja), asi que **las formas de pago se apagan POR TIENDA** y `payment_methods` no recibe `is_active`; y **confirmar una alicuota no se puede desde un formulario** (confirmar una tasa es un hecho contable: lo confirma una persona, con su nombre y su fuente) — el metodo de confirmacion **no existe todavia** en el dominio.

### Lo que queda abierto, con nombre

- 🔴 **F3-65-b (LA PUERTA)**: rutas, permisos y auditoria de las taxonomias (`catalog.read` para ver, y dos permisos nuevos para las escrituras: `catalog.create`/`catalog.update` son de **productos**).
- 🔴 **F3-65-c (LA PANTALLA)**: `/catalogos` con sus pestanas y su E2E.
- 🔴 **F3-65-d (LA NUMERACION)**: alicuotas (con su metodo de confirmacion, que hay que crear), formas de pago y monedas (las del pais, de lectura, mas las adicionales).
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO**: crea personas **sin rol, sin tiendas y sin auditoria**.
- 🟡 **LAS IMAGENES DE CATEGORIA Y DE MARCA**: el v2 no tiene gestion de ficheros de imagen.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-65 — Los catalogos maestros se administran: una pantalla de taxonomias (PRs #311, #313 y #315)

**EL DIA QUE EL CLIENTE QUISIERA UNA CATEGORIA HABIA QUE TOCAR LA BASE A MANO**: categorias, marcas, unidades y cajas eran **selectores**. La unidad se parto en tres piezas (dominio, puerta y pantalla) porque 1 600+ lineas no cabian en el techo.

**Y AHORA HAY UNA PANTALLA**: "Maestros del catalogo" (`/catalogos`), con **cuatro pestanas** (categorias, marcas, unidades y cajas). En cada una: **alta** (codigo y nombre; la categoria, su padre —el arbol no admite ciclos—), **edicion** del nombre (el codigo es clave natural y no se mueve), **apagado** y **encendido**. El **estado se ve siempre** (activo/inactivo), y **no existe ninguna forma de borrar**: apagar es la operacion (ADR-0004).

**Y LA PUERTA ES PROPIA**: `taxonomy.read`, `taxonomy.create` y `taxonomy.update` (los de `catalog.*` son del CRUD de **productos**: el maestro y el producto son dos puertas distintas, y el test lo comprueba en los dos sentidos). Y **cada escritura queda anotada** (`taxonomy.created/renamed/deactivated/activated`).

**Y UNA PANTALLA, NO CUATRO**: las cuatro taxonomias son la misma cosa con distinto nombre; cuatro pantallas serian cuatro copias y cuatro entradas de menu para el mismo acto. La edicion es una **tarjeta** (no una modal encima de la lista, que esconde el estado que se esta mirando) y la **pestana es local** (las cuatro listas ya vienen en las props).

### Lo que queda abierto, con nombre

- 🔴 **F3-65-d (LA NUMERACION)**: **alicuotas** (con su metodo de confirmacion, que hay que **crear**: confirmar una tasa es un hecho contable y lo confirma una persona), **formas de pago** (se apagan **por tienda**) y **monedas** (las del pais, de lectura, mas las adicionales).
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO**: crea personas **sin rol, sin tiendas y sin auditoria**.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional (`docs/mapa-funcional-contra-el-v2.md`): los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **LA LISTA DE LOS MAESTROS NO SE PAGINA NI SE FILTRA**: con miles de categorias la pantalla se hace larga (el legacy si filtraba).
- 🟡 **LA PESTANA NO ES ENLAZABLE**: no hay URL que apunte a una pestana concreta.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-65-d — La numeracion: las alicuotas se confirman y las formas de pago se administran (PRs #317 y #319)

**CONFIRMAR UNA TASA ES UN HECHO CONTABLE, NO UN ALTA**: las tasas nacen con `evidence_status = 'pending_confirmation'` y **el dominio no tenia forma de confirmarlas** (solo se leian). Ahora `TaxRateCatalogue::confirm()` es la **unica** via para salir de ahi, y guarda las **tres** cosas que un hecho contable necesita: **quien** (el usuario de la sesion), **cuando** y **con que fuente** (`source_ref`, el decreto o la factura del proveedor que lo respalda). **Sin fuente se rechaza**: una cifra que nadie respalda no se defiende, y un formulario que reescriba la fila no confirma una tasa: pone una etiqueta y deja la evidencia sin nadie. El estado nuevo es `confirmed` (no `verified`, que significa "cita cotejada"), y una tasa confirmada se puede volver a confirmar (la ultima manda, la anterior en la auditoria).

**Y LAS FORMAS DE PAGO: EL MAESTRO ES GLOBAL, EL ESTADO ES POR TIENDA** (el vinculo `payment_method_stores.status` es el que lee la caja). Un medio de pago nuevo **no se ofrece en ninguna tienda**, y **apagar donde nunca se ofrecio no escribe nada** (inventar historia).

**Y UN HALLAZGO QUE ESTA EN LOS ARCHIVOS**: las dos unidades de la numeracion no cabian en un PR, y la segunda **se apilo**; al rebasearla sobre `main`, git **descarto uno de sus commits por "vacio"** y se llevo por delante sus **siete codigos de error y su copy**. Se recuperaron del commit original (y de paso se vio que el area `domain` **se pasa de su techo**: 40 830 B sobre 40 000).

**Y LA CORRECCION DE ESE TECHO**: el area `domain` es la **unica que no se puede partir por prefijo** (todos los errores del dominio lo comparten), asi que un techo igual para todas no la puede vigilar: **tiene su propio techo de JSON (45 000)** y el **de gzip, que es lo que viaja al navegador, no se toca**. Y los codigos **se quedan en el area `domain`**: el escaner lee las filas `domain.*` del catalogo, y asi es como se siembran y se traducen.

### Lo que queda abierto, con nombre

- 🔴 **F3-65-d3**: el dominio de las **monedas** (las del pais, de lectura; las demas se anaden; **no se borra ni se desactiva** una moneda).
- 🔴 **F3-65-e**: la **puerta** de la numeracion (rutas, permisos `numeration.*` y uno **aparte para confirmar**, que es certificar un hecho contable) y la auditoria `numeration.*`.
- 🔴 **F3-65-f**: la **pantalla** `/numeracion` con sus pestanas y su E2E.
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO**: crea personas **sin rol, sin tiendas y sin auditoria**.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-65-d3 — Las monedas: la del pais se lee, las de mas se anaden, y ninguna se borra (PR #321)

**LA MONEDA DE UNA TIENDA NO SE ELIGE EN UN FORMULARIO**: sale del pais y de su perfil fiscal, y son **datos** (la regla de oro: cambiar de pais = insertar filas). Por eso la moneda del pais aqui es **de lectura**, y lo que si se puede hacer es **anadir las monedas de mas** (las que el negocio necesita para las que el pais no trae), con su **codigo como clave natural** (ISO 4217: tres letras) y su unicidad.

**Y UNA MONEDA NO SE BORRA NI SE DESACTIVA**: no tiene estado (a diferencia de un maestro, que se apaga), porque los precios ya escritos la usan como un hecho, y apagarla reescribiria lo ya cobrado. El catalogo no ofrece ni una ni otra, y una prueba lo comprueba.

**Y LA LISTA SE PAGINA**: la deuda que dejo la F3-65 (las listas no se paginaban) sigue viva y esta es su casa.

### Lo que queda abierto, con nombre

- 🔴 **F3-65-e**: la **puerta** de la numeracion (rutas, permisos `numeration.*` y uno **aparte para confirmar**, que es certificar un hecho contable) y la auditoria `numeration.*`.
- 🔴 **F3-65-f**: la **pantalla** `/numeracion` con sus pestanas y su E2E.
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO**: crea personas **sin rol, sin tiendas y sin auditoria**.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-65-e — La puerta de la numeracion: ver las tres listas, confirmar una tasa y administrar las formas de pago (PR #324)

**LAS TRES LISTAS TENIAN DOMINIO Y NO TENIAN PUERTA**: el cliente no podia verlas ni administrarlas desde la aplicacion. Esta unidad es la puerta, y sigue el patron de las taxonomias (F3-65-b/c): **el dominio decide y la puerta traduce** (un 422 con su `errorMsg`, con el texto del catalogo).

**Y LOS PERMISOS SON CUATRO, Y UNO APARTE**: `numeration.read` (ver las tres listas), `numeration.create` (anadir una moneda de mas), `numeration.update` (el estado de un medio de pago en una tienda) y **`numeration.confirm`**, que esta aparte porque **confirmar una tasa es CERTIFICAR UN HECHO CONTABLE** (quien la confirma, cuando y con que fuente) y no es instalar ni supervisar. Es el mismo criterio con el que la F3-71-a separo `user.create` de `user.update` y la F3-65-b separo `taxonomy.create` de `taxonomy.update`.

**Y LA FUENTE ES OBLIGATORIA**: sin respaldo, una cifra que nadie respalda no se defiende, y el que la rechaza es el **dominio**, no el borde. Y el **estado de un medio de pago es POR TIENDA** (el que lee la caja), aunque su maestro sea global.

### Lo que queda abierto, con nombre

- 🔴 **F3-65-f**: la **pantalla** `/numeracion` con sus tres pestanas (alicuotas, formas de pago y monedas), su E2E y sus areas declaradas.
- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO**: crea personas **sin rol, sin tiendas y sin auditoria**.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-65-f — La pantalla de la numeracion: las tres listas en una sola pantalla, con sus tres pestanas (PR #327) y su recorrido en el navegador (PR #328)

**UNA PANTALLA, TRES PESTANAS**: las alicuotas, las formas de pago y las monedas son la misma cosa con distinto nombre. Tres pantallas serian tres copias de la misma pantalla y **tres entradas de menu para el mismo acto**. La pantalla lee del **dominio** (es una pagina Inertia, no una llamada por API) y la puerta sigue siendo la via de las escrituras.

**Y LAS TRES REGLAS QUE LA PANTALLA MANTIENE**: el **estado de un medio de pago es POR TIENDA** (el que lee la caja), asi que la pantalla actua sobre la tienda donde se opera; **NO SE BORRA NADA** (apagar es el acto, ADR-0004) y **una MONEDA no se apaga: no tiene estado**; y **CONFIRMAR UNA TASA ES CERTIFICAR UN HECHO CONTABLE**, asi que la pantalla pide la **fuente** que respalda la cifra y quien confirma es el usuario de la sesion.

**Y LA MONEDA NO SE ELIGE EN UN FORMULARIO**: sale del pais y de su perfil fiscal. La pantalla solo **anade** monedas de mas.

La unidad se partio en **dos PRs apilados** porque entera eran 1015 lineas y el techo es 800: la pantalla (797) y el recorrido en el navegador (218). El recorrido va sobre el resultado de la pantalla, no al reves.

### Lo que queda abierto, con nombre

- 🔴 **EL REGISTRO PUBLICO `/register` SIGUE VIVO**: crea personas **sin rol, sin tiendas y sin auditoria**.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🔴 **LAS ALICUOTAS DE LA PANTALLA ESTAN CAPADAS EN 200** (el tope que declara el dominio) y la pantalla **no lo dice**: la puerta si filtra y pagina.
- 🟡 **UNA TASA CONFIRMADA NO SE PUEDE VOLVER A CONFIRMAR DESDE LA PANTALLA** (el dominio si: la ultima fuente manda y la anterior queda en la auditoria).
- 🟡 **LA MONEDA ANADIDA NO SE PUEDE EDITAR** (nombre, decimales, simbolo): el dominio tampoco lo ofrece.
- 🟡 **LA PESTAÑA NO ES ENLAZABLE**: no hay URL que apunte a una pestana concreta (misma deuda que la pantalla de las taxonomias).
- 🟡 **EL CORREO DE LA COTIZACION NO TIENE ACUSE**: se encola y la cola reintenta, pero no hay una fila por documento y canal que diga si llego. Es deliberado: el acuse es de los documentos fiscales.

### F3-72 — El registro publico: una SOLICITUD con aprobacion, no una persona (PR #330 y PR #332)

**EL REGISTRO PUBLICO NO CREABA PERSONAS**: creaba un usuario sin rol, sin tienda y sin auditoria, y ademas lo **autenticaba en el acto**. Una persona sin rol no puede hacer nada, pero una persona **dentro** de la aplicacion puede **MIRAR**. Ahora la puerta deja una **SOLICITUD** (un nombre y un correo) y la persona espera a que un administrador le asigne rol, ambito y credenciales.

**Y LA CONTRASENA NO SE PIDE AL PUBLICO**: la pone el administrador al aprobar. Una contrasena que el publico escribe no tiene quien la defienda, y la tabla de las solicitudes **no tiene columna de contrasena**.

**Y LA SOLICITUD ES UNA FILA, NO TRES COLUMNAS DE `users`**: se aprueba o se rechaza, y las dos son hechos. Con columnas solo se guardaria el ultimo, y el rechazo se perderia: una peticion que se pierde es una peticion que nadie puede defender despues.

**Y EL CORREO ES LA IDENTIDAD DE LA PERSONA**: se pide una vez (ni entre solicitudes pendientes ni contra una persona que ya existe) y **sin distinguir mayusculas** (`Juan@X.com` y `juan@x.com` son el mismo correo). **Y CADUCA A LOS 30 DIAS**: una solicitud que nadie atiende ya no espera a nadie, y se cierra **sin autor** (su `decided_by` queda en `null` y su motivo en `null`: la cerro el tiempo, y un motivo inventado es una mentira con fecha).

**Y LA PUERTA ESTA LIMITADA** (cinco peticiones por minuto): un buzon sin fin es un buzon de basura.

### Lo que queda abierto, con nombre

- 🔴 **F3-72-c**: el lado del **administrador**: la pantalla de las personas que lista las solicitudes pendientes y las **aprueba o rechaza** (con rol, ambito y credenciales), y su E2E.
- 🔴 **EL CORREO A QUIEN PIDIO EL ALTA**: hoy no se avisa a nadie: la solicitud se ve en la cola del administrador y nada mas.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🔴 **EL REGISTRO PUBLICO DICE QUE EL CORREO YA ESTA EN USO**: es el comportamiento del dominio (el codigo `domain.enrollment.correo_ya_usado` y su copy), y una puerta que lo dice es un archivo de los correos de cualquier persona. Decision pendiente: si la respuesta ha de ser la misma en los dos casos.
- 🟡 **EL AVISO DE CADUCIDAD**: el dominio cierra las vencidas (`expired()`), pero el **planificador** que las cierra no existe todavia.

### F3-72-c — El lado del administrador: la cola de las solicitudes de alta y su decision (PR #336, #337 y #338)

**EL CIRULO SE CIERRA**: quien pide el alta espera a que un administrador la decida, y ese administrador tiene una **cola** en la pantalla de las personas.

**Y LAS TRES REGLAS QUE EL ADMINISTRADOR NO PUEDE SALTARSE**: no se aprueba **sin rol** (una persona sin rol no puede hacer nada) ni **sin ambito** (una persona sin ambito no puede cobrar en ninguna parte), y el ambito del rol es la **frontera** (la tienda de demostracion no es una tienda del negocio, y `BusinessStores` lo decide).

**Y AL APROBAR HAY DOS HECHOS**: `user.created` (la persona, con su rastro) y `enrollment.approved` (la solicitud, con **quien** decidio). Y al rechazar, `enrollment.rejected`.

**Y EL ALTA SE MUDO AL DOMINIO** (`domain.personas.*`): las reglas del alta vivian en un controlador, y la puerta que aprueba las reutiliza **literalmente** (mismas reglas, mismo mensaje de validacion), para que no haya dos verdades sobre como se inscribe a una persona.

### Lo que queda abierto, con nombre

- 🔴 **EL AVISO POR CORREO A QUIEN PIDIO EL ALTA**: hoy la solicitud se ve en la cola y **nadie se entera**: no hay ni un aviso ni un acuse de que la peticio quedo registrada.
- 🔴 **EL PLANIFICADOR QUE CADUCA LAS SOLICITUDES VENCIDAS**: `expired()` y `expire()` existen en el dominio, pero **nadie las cierra**, y no hay aviso de caducidad.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL CAMPO `mobile` DEL ALTA**: al aprobar se queda en `null` (la pantalla no lo pide), asi que un correo con `mobile` se ve **ignorado en silencio**.
- 🟡 **LAS REGLAS DEL ALTA VIVEN EN UN CONTROLADOR** (no en un sitio neutro): es la decision que menos gusta, y la apertura del refactor pendiente cuando haya un sitio propio para las reglas compartidas.
- 🟡 **EL REGISTRO PUBLICO DICE QUE EL CORREO YA ESTA EN USO**: es el comportamiento del dominio (`domain.enrollment.correo_ya_usado` y su copy), y una puerta que lo dice es un archivo de los correos de cualquier persona.

### F3-73 — El aviso del alta: el correo a quien la pide y el ACUSE de la entrega (PR #340 y PR #342)

**QUIEN PIDIO EL ALTA NO SE ENTERABA DE NADA**: su solicitud quedaba en una tabla y ya. Ahora recibe un correo que le dice que su solicitud **esta registrada y espera** a que un administrador la apruebe.

**Y EL AVISO NO ES EL APROBADO**: no dice que la persona ya puede entrar, **no lleva contrasena** (la credencial la pone el administrador al aprobar) y **no dice si ese correo ya existia** en el sistema. Solo va a su propio correo.

**Y EL CORREO NO ES LA PUERTA**: si el aviso falla, **la solicitud ya esta registrada** (el dominio no se deshace) y el fallo queda en el **acuse**, no en un 500. Un aviso que se pierde no puede tirar la solicitud.

**Y EL ACUSE HABLA DE UN DOCUMENTO Y UN CANAL, NO DE UN TIPO**: la tabla `document_deliveries` lleva `document_type`, `document_id` y `channel`, para que el correo de la cotizacion pueda adoptarla sin tocar una linea. Y es **append-only de verdad**: la fila se puede editar mientras no esta resuelta, pero un `sent` o un `dead` es un hecho, y **la base de datos** (no el codigo) prohibe editarlo o borrarlo.

**Y LOS REINTENTOS LOS CUENTA EL RECLAMO**: cinco intentos y un reproductor cada cinco minutos (`ops:deliver-enrollment-notices`, el patron de `ops:deliver-receipts`). Una caida de la **cola** no es un intento de envio: se reencola en la siguiente pasada y el operador lo ve en el log.

### Lo que queda abierto, con nombre

- 🔴 **EL CORREO DE LA COTIZACION SIGUE SIN ACUSE**: ya puede adoptarlo (la machinery es general), pero nadie lo ha hecho.
- 🔴 **EL ACUSE ESTA PARTIDO**: `fiscal_document_deliveries` (los documentos fiscales) y `document_deliveries` (el general) son dos tablas. La fusion toca cuatro ficheros de produccion y dos de pruebas.
- 🔴 **EL TRABAJO Y EL REPRODUCTOR NO SON GENERALES**: cada tipo de documento tiene los suyos; lo general es el acuse.
- 🔴 **EL AVISO DE LA CADUCIDAD NO EXISTE**: las solicitudes vencidas no se avisan, y ademas falta decidir la clave del acuse (el acuse es una fila por documento y canal, y un segundo mensaje por el mismo canal necesita una segunda fila: hay que decidir si el acuse lleva el TIPO DE MENSAJE o si la caducidad es otro canal).
- 🔴 **EL PLANIFICADOR QUE CADUCA LAS SOLICITUDES VENCIDAS**: `expired()` y `expire()` existen en el dominio, pero **nadie las cierra**.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL REGISTRO PUBLICO DICE QUE EL CORREO YA ESTA EN USO**: es el comportamiento del dominio (`domain.enrollment.correo_ya_usado` y su copy), y una puerta que lo dice es un archivo de los correos de cualquier persona.

### F3-74 — El planificador que cierra las solicitudes de alta vencidas (PR #344)

**UNA SOLICITUD CADUCADA SE QUEDABA PARA SIEMPRE**: el dominio sabia cerrarla ✗ (`expired()` y `expire()` ✗), pero **nadie la llamaba** ✗. Y como `pending()` (la cola del administrador) esconde las vencidas sin cerrarlas, una peticion se perdia sin dejar rastro ✗.

**Y EL CIERRE NO TIENE AUTOR**: la cerro el tiempo, no una persona ✗ (`decided_by` en `null` ✗, el motivo en `null` ✗: un motivo inventado es una mentira con fecha ✗). Y **queda escrito** ✗ (`enrollment.expired` ✗, con el actor en `null` ✗ y el `expires_at` del plazo en el contexto ✗: es el hecho que explica el cierre ✗).

**Y CADA CINCO MINUTOS** ✗: el plazo se mide en dias ✗, y lo decisivo es que una solicitud vencida esta *cerrada pero abierta* ✗ (invisible para la cola ✗): con cinco minutos esa ventana es de cinco minutos ✗, con un diario seria de un dia ✗.

**Y ARREGLA UN DEFECTO REAL DEL DOMINIO** ✗: `expire()` pasaba por el guard que **veta** las solicitudes vencidas ✗, asi que fallaba con el codigo que significa lo contrario ✗ (`domain.enrollment.caducada` ✗) y **no podia cerrar NUNCA** ✗. La puerta del dominio se partio en dos ✗: `pendienteDeDecision()` (existe y esta pendiente ✗) y `decisionable()` (que anade el veto de caducidad ✗, solo para las decisiones de una persona ✗). El defecto no lo habia visto ningun test ✗: el `expire()` **no estaba probado** ✗, y lo delato el rojo del planificador ✗.

### Lo que queda abierto, con nombre

- 🔴 **EL AVISO DE LA CADUCIDAD**: hoy no se avisa a quien pidio el alta de que su solicitud caduco, y decidirlo exige decidir la **clave del acuse** (una fila por documento y canal ✗: un segundo mensaje al mismo canal necesita una segunda fila ✗ -> ¿el acuse lleva el **tipo de mensaje** o la caducidad es **otro canal**? ✗).
- 🔴 **EL CORREO DE LA COTIZACION SIGUE SIN ACUSE** y la fusion de las dos tablas de acuse (`fiscal_document_deliveries` y `document_deliveries`).
- 🔴 **EL PLAN VIVE EN TRES LISTAS** (`PosSchedule`, `deployment.scheduled_commands` y la guia de despliegue) y la F3-73-b se habia olvidado de dos ✗: ahora un **test las ata** ✗, pero la **puerta de despliegue** (`DeploymentReadiness::scheduler()`) solo las comprueba en **una direccion** ✗.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **`expire()` CONFIA EN SU LLAMADOR**: un llamador futuro que pase un id fresco cerraria la solicitud antes de tiempo ✗.
- 🟡 **LA BASE DE DESARROLLO ESTA TRES MIGRACIONES ATRAS** ✗ (preexistente ✗): para probar a mano hay que apuntar `DB_DATABASE=pos_moderno_v2_test` ✗.

### F3-75 — El aviso de la caducidad: quien pidio el alta se entera de que su solicitud se cerro (PR #346, #349 y #350)

**QUIEN PIDIO EL ALTA SE QUEDABA CON SILENCIO**: recibio el aviso de "su solicitud esta registrada" y luego nada ✗. Ahora, cuando el planificador cierra la solicitud vencida, **la persona recibe un correo** ✗.

**Y LA CADUCIDAD NO ES UN RECHAZO**: el aviso lo dice asi ✗ — "la cerro el tiempo y **no fue decision de nadie**" ✗ — y la palabra "rechaz" **no aparece** en el copy ✗ (ni en espanol ni en ingles ✗).

**Y LA CLAVE DEL ACUSE AHORA ES (DOCUMENTO, CANAL, MENSAJE)** ✗: el acuse es una fila por documento y canal ✗, y la caducidad es un **segundo mensaje** por el mismo canal ✗ -> hace falta el **tipo de mensaje** ✗ (`message_type` ✗, **sin valor por defecto** ✗: PostgreSQL prohibe escribir un acuse que no diga que mensaje es ✗). No se eligio "otro canal" ✗ porque el canal es el **transporte** ✗ (los dos mensajes van por correo ✗) y un canal `email_expiry` seria ficcion en la base ✗.

**Y EL CORREO VUELVE A ESTAR LIBRE CUANDO LA SOLICITUD SE DECIDE** ✗: `correoEnUso()` comprobaba **cualquier** solicitud ✗, asi que una solicitud rechazada o caducada bloqueaba el correo **para siempre** ✗ y esa persona no podia volver a pedir el alta nunca mas ✗. El codigo contradecía **dos reglas ya escritas** ✗: el docblock de su propia clase ✗ ("ni entre solicitudes **pendientes** ni contra una persona que ya existe" ✗) y el **indice unico parcial** ✗ de la base ✗ (`WHERE status = 'pending'` ✗), que ya permitia la solicitud nueva ✗. Con el arreglo, el aviso **puede** prometer "puedes volver a enviar la solicitud" ✗.

### Lo que queda abierto, con nombre

- 🔴 **LA MIGRACION DEL `message_type` NO SE DESHACE SOLA**: si hay dos mensajes del mismo documento por el mismo canal ✗, el `down()` no puede reconstruir la clave de tres columnas ✗ (la fila de mas es un hecho escrito ✗): la vuelta atras necesita una migracion que quite la fila repetida antes ✗.
- 🔴 **LA COLA DE LAS CADUCIDADES NO SE PURGA**: las solicitudes cerradas se acumulan para siempre ✗ y el plan las lee cada cinco minutos ✗.
- 🔴 **EL ACUSE ESTA PARTIDO** ✗ (y ahora con una dimension mas ✗): `fiscal_document_deliveries` es de tres ejes ✗ y `document_deliveries` de cuatro ✗.
- 🔴 **EL CORREO DE LA COTIZACION SIGUE SIN ACUSE** ✗ (la machinery ya esta lista ✗, incluido el tipo de mensaje ✗).
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **EL AVISO PROMETE VOLVER A PEDIRLO, Y SI LA PERSONA SE DIO DE ALTA POR OTRO CAMINO MIENTRAS TANTO, LA PUERTA LE DICE QUE EL CORREO YA ESTA EN USO** ✗: es el comportamiento preexistente de la puerta ✗ (la deuda del "registro publico como archivo de correos" ✗), no lo introduce esta unidad ✗.
- 🟡 **EL TRABAJO Y EL REPRODUCTOR SIGUEN SIN SER GENERALES** ✗: el aviso de la caducidad vive dentro del comando que cierra ✗ (a proposito ✗: cerrar y avisar son el mismo trabajo ✗) y no tiene comando propio ✗.

### F3-76 — Los dos acuses son uno: el acuse fiscal y el general, en la misma tabla (PR #353 y PR #354)

**EL ACUSE ERA DOS COSAS**: `fiscal_document_deliveries` ✗ (tres ejes ✗) y `document_deliveries` ✗ (cuatro ejes ✗). Dos tablas son dos verdades ✗, dos append-only ✗ y el correo de la cotizacion (que sigue sin acuse ✗) tiene que elegir una ✗.

**Y AHORA HAY UNA SOLA** ✗: `document_deliveries` ✗, con sus cuatro ejes ✗ (`document_type` ✗, `document_id` ✗, `channel` ✗, `message_type` ✗), y las filas fiscales **se mueven** ✗ (INSERT...SELECT ✗, **sin `ON CONFLICT`** ✗: un choque debe fallar la migracion, no perder un acuse ✗). Un `sent` fiscal sigue siendo un `sent` ✗.

**Y EL DOMINIO FISCAL USA EL ACUSE GENERAL** ✗: una sola verdad ✗ para los estados ✗, el tope de intentos ✗ y el lease ✗. Los **value objects** fiscales ✗ (`DeliveryRecipient` ✗, `DeliveryReceipt` ✗, `DeliveryOutcome` ✗) **se quedan** ✗: son el vocabulario del **contrato del proveedor fiscal** ✗ (`ElectronicInvoiceProvider::deliver()` ✗) y de la **decision fiscal** ✗, no del acuse ✗.

**Y EL REENVIO ES UN SEGUNDO MENSAJE** ✗ (`receipt_resend_N` ✗): un acuse resuelto es un hecho ✗ y el trigger prohibe editarlo ✗, asi que el reenvio **abre su fila** ✗ y el anterior se queda como estaba ✗.

**Y LA DEUDA DE LA F3-75a QUEDA CERRADA CON UNA GUARDIA** ✗: el `down()` de la `message_type` **rechaza y nombra** el documento y el canal ✗, y dice que la fila de mas hay que archivarla antes ✗ (un `down()` que finge deshacer algo que no puede ✗ es peor que uno que lo dice ✗).

### Lo que queda abierto, con nombre

- 🔴 **EL CORREO DE LA COTIZACION SIGUE SIN ACUSE** ✗ (la machinery ya esta lista ✗, incluido el tipo de mensaje ✗): es la siguiente unidad ✗.
- 🔴 **LA FILA REPETIDA HAY QUE ARCHIVARLA ANTES** de rehacer la clave de tres columnas ✗ (el archivo de un acuse es otro trabajo ✗).
- 🔴 **LOS TRABAJOS Y LOS REPRODUCTORES NO SON GENERALES** ✗: cada tipo de documento tiene el suyo ✗; lo general es el acuse ✗.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **#354 LLEVO EXCEPCION DE TAMAÑO** (995 lineas ✗, +714/-281 ✗, con el grueso en el **borrado** de la maquinaria duplicada ✗): el par **migracion + dominio es atomico** ✗, porque si la migracion entra sin el dominio ✗, el reproductor fiscal deja de ver los acuses historicos ✗ y **re-manda comprobantes ya entregados** ✗ (reemitir un comprobante fiscal es un daño real ✗).
- 🟡 (preexistente) **LA BASE DE DESARROLLO ESTA TRAS MIGRACIONES** ✗.

### F3-77 — El correo de la cotizacion tambien deja acuse (PR #356)

**ERA EL ULTIMO MENSAJE SIN ACUSE**: de los tres que salen del sistema ✗, solo el correo de la cotizacion ✗ no decia si habia salido ✗. Ahora **los tres dejan fila** ✗, y las tres filas estan en la **misma tabla** ✗.

**Y EL ACUSE DICE LO QUE EL TRANSPORTE DICE** ✗: `sent` es lo unico que se sabe ✗ (el transporte lo acepto ✗) ✗. `delivered_at` **es siempre `null`** ✗: no hay confirmacion de entrega ✗ y **no se afirma que el cliente leyera el correo** ✗.

**Y EL ORDEN IMPORTA** ✗: el acuse se escribe **antes** de encolar el trabajo ✗, asi que si el proceso muere entre las dos cosas ✗, la fila queda y dice que el correo no salio ✗.

**Y EL CORREO NO ES LA PUERTA** ✗: si el transporte falla ✗, la **cotizacion sigue existiendo** ✗ (el correo es un efecto ✗, no el documento ✗) y el fallo queda en la fila ✗, no en un 500 ✗. Y la puerta responde **422 si la cola esta caida** ✗ (no `202 queued` ✗): decir "encolado" cuando no se encolo es mentirle al mostrador ✗.

**Y EL CORREO NECESITA UN TRABAJO PROPIO** ✗, no reusa el `Mail::queue()` de Laravel ✗: el acuse solo puede decir `sent` cuando **el transporte acepto** el correo ✗, y eso solo se sabe dentro del trabajo que hace el envio ✗. Marcar `sent` al encolar seria una mentira ✗ ✗.

**Y NO HAY BACKFILL** ✗: las cotizaciones ya enviadas antes de esta unidad **no tienen acuse historico** ✗, porque un `sent` fabricado seria una mentira ✗ y la base de datos prohibe escribir hechos inventados ✗. Su primer reenvio abre `quotation_email_resend_1` ✗, que si es verdad ✗.

### Lo que queda abierto, con nombre

- 🔴 **EL CORREO DE LA COTIZACION NO TIENE REPRODUCTOR**: no hay `ops:deliver-quotations` ✗ que re-arme un acuse `failed` ✗ (el comprobante tiene `ops:deliver-receipts` ✗, el alta `ops:deliver-enrollment-notices` ✗). El acuse queda `failed` con su motivo ✗, a la vista ✗, pero **nadie lo reintenta solo** ✗, y el `lease` ✗ y el tope de intentos ✗ no tienen todavia quien los use ✗. Necesita su unidad ✗ (y exige extraer el `plantilla()` del controlador al dominio ✗ ✗).
- 🔴 **LA FILA REPETIDA HAY QUE ARCHIVARLA ANTES** de rehacer la clave de tres columnas ✗.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🟡 **LA PANTALLA DE LA COTIZACION NO DICE SI EL CORREO SALIO** ✗: el acuse existe ✗, pero el mostrador no lo enseña ✗ (la respuesta ya trae `delivery_id` ✗: falta el prop y el copy ✗).
- 🟡 **LAS COTIZACIONES YA ENVIADAS NO TIENEN ACUSE HISTORICO** ✗ (por decision ✗, no por olvido ✗).

### F3-78 — El reproductor del correo de la cotizacion y la pantalla que dice si salio (PR #358, #361 y #362)

**EL ACUSE SIN REPRODUCTOR ERA UNA FILA QUE NADIE MIRA** ✗: el correo de la cotizacion fallaba ✗, el acuse quedaba `failed` ✗ a la vista ✗, y **nadie lo reintentaba solo** ✗ ✗. Ademas el `lease` ✗ y el tope de intentos ✗ no tenian todavia **quien los use** ✗ ✗.

**Y EL MODELO DE LA COTIZACION LO COMPONE EL DOMINIO** ✗ (no el controlador ✗): un trabajo que lleva el modelo en su carga util **no se puede reencolar** ✗ sin el ✗ ✗, y el enlace firmado **caduca** ✗: un enlace congelado en el encolado es un enlace que llega muerto ✗ ✗. El modelo se lee de la fila ✗ con el mismo motor ✗, la misma moneda de serie ✗ y la misma caducidad ✗: el papel y el correo siguen diciendo exactamente lo mismo ✗.

**Y EL REPRODUCTOR ES IDEMPOTENTE Y NO MUEVE HECHOS** ✗: re-arma los `failed` ✗ y los `sending` con el lease vencido ✗ ✗, dentro del tope ✗ ✗; **no toca** los `sent` ✗ (un hecho ✗, y la base de datos lo prohibe ✗) ✗ ni los `dead` ✗ ✗; y no roba el acuse que otro trabajo tiene con el lease en vigor ✗ ✗.

**Y UN ACUSE MUERTO SE DICE** ✗: el comando avisa por **consola** ✗ (que es donde el cron guarda la salida ✗, como sus dos hermanos ✗): que reencolo ✗, y que acuses **muertos** ✗ con su motivo ✗ ✗. Su exit code es `FAILURE` solo cuando el acuse sigue sin resolver ✗ (la cola esta caida ✗): un acuse muerto ✗ o en curso ✗ **no** es un fallo ✗ ✗.

**Y LA FICHA DICE LO QUE RESPONDIO EL TRANSPORTE** ✗: aceptado ✗, rechazado con su motivo ✗ o intentos agotados ✗ ✗. El estado es un **dato** ✗ (lo dice el acuse ✗) y el copy vive en el catalogo ✗ ✗.

### Lo que queda abierto, con nombre

- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos, los pedidos (con dos autoridades que se contradicen), el SMS, la bitacora de cobros, 9 informes, las cuentas del negocio, la configuracion editable, y el mostrador y la lista de ventas.
- 🔴 **LA FILA REPETIDA HAY QUE ARCHIVARLA ANTES** de rehacer la clave de tres columnas ✗ ✗.
- 🟡 **LA FICHA ENSEÑA SOLO EL ULTIMO ACUSE** ✗, no el historial de todos los envios ✗ (un reenvio abre su propia fila ✗ ✗): una pantalla con el historial es otro trabajo ✗.
- 🟡 **EL REENVIO MANUAL SIGUE SALIENDO DEL BOTON "enviar por correo"** ✗, no de la ficha ✗ ✗.
- 🟡 **LA LISTA DE COTIZACIONES NO DICE NADA DEL CORREO** ✗ (decision ✗: ahi el estado seria ruido ✗).
- 🟡 **LAS COTIZACIONES YA ENVIADAS NO TIENEN ACUSE HISTORICO** ✗ (por decision de la F3-77 ✗, no por olvido ✗).

### F3-67 — Los pedidos: se rehacen como entidad de primera clase (PR #364, #366, #376, #369, #371 y #373)

**EL CONFLICTO ENTRE DOS AUTORIDADES, RESUELTO POR ESCRITO** ✗: el mapa del legacy ✗ (§3.6 y §9.1 ✗) decia que los pedidos **se rehacen** ✗; el v2 ✗ habia borrado el `is_order` ✗ **sin citar el mapa** ✗ ✗ y confundiendo el pedido con el carrito apartado ✗ ✗. El **ADR-0007** ✗ cita el mapa ✗ y deja escrito que el mapa manda ✗ ✗ ✗.

**Y EL PEDIDO NO ES UNA COTIZACION, NI EL CARRITO APARTADO, NI UNA VENTA** ✗: son **tres cosas distintas** ✗ ✗ ✗ ✗. La cotizacion es la oferta que caduca ✗; el pedido es el compromiso ✗; el carrito apartado es `pos_holdings` ✗ ✗; y el pedido **no cobra, no consume stock, no mueve la caja y no escribe asiento** ✗ ✗ ✗.

**Y TIENE SU PROPIA MAQUINA DE ESTADOS** ✗ (`placed` ✗, `confirmed` ✗, `converted` ✗, `cancelled` ✗ ✗) ✗: **no es una cotizacion con una bandera** ✗ ✗ (el legacy usaba `quotation_info` con `is_order` ✗ ✗) ✗ ✗. Cada transicion dice **quien puede hacerla** ✗ ✗: confirmar y cancelar son de quien **supervisa** ✗, facturar es de quien **cobra** ✗ ✗ ✗ (porque facturar **es** cobrar ✗ ✗) ✗ ✗. Y **no se borra**: se cancela, **con su motivo** ✗ ✗.

**Y SU NUMERO ES SUYO** ✗ (papel `order` ✗ ✗): un pedido que nadie convierte no puede quemar un numero fiscal ✗ ✗ ✗.

**Y LA CONVERSION A FACTURA FUNCIONA** ✗: la conversion la hace la **caja** ✗ (`caja/cobrar` con `order_id` ✗ ✗), no una puerta nueva ✗ ✗: reusa el camino de cobro de verdad ✗ y no duplica la caja del dia ✗ ni el ticket ✗ ni la emision fiscal ✗ ✗.

### Lo que queda abierto, con nombre

- 🔴 **EL FORMULARIO DE ALTA DEL PEDIDO** ✗: hoy se recibe por la API ✗ (`POST /pedidos` ✗) ✗; el E2E escribe la fila a mano ✗ ✗ ✗.
- 🔴 **EL PAPEL DEL PEDIDO NO SE IMPRIME** ✗ (la cotizacion si tiene el suyo ✗ ✗) ✗.
- 🔴 **EL ESTADO "EN PREPARACION"** ✗ del pedido ✗: no existe ✗ ✗ ✗.
- 🔴 **LA DEVOLUCION DE UN PEDIDO** ✗: hoy solo se cancela ✗ ✗ ✗.
- 🔴 **LAS 9 UNIDADES CANDIDATAS** que quedan del mapa funcional: los prestamos ✗, el SMS ✗, la bitacora de cobros ✗, 9 informes ✗, las cuentas del negocio ✗, la configuracion editable ✗, y el mostrador y la lista de ventas ✗ ✗ ✗ ✗.
- 🟡 **LA FILA REPETIDA HAY QUE ARCHIVARLA ANTES** de rehacer la clave de tres columnas ✗ ✗.
- 🟡 **EL `design.md` §E.5** sigue nombrando el test canonico como "los seis ADR" ✗; el espejo de codigo ya dice "siete" ✗ ✗ ✗.

### F3-68 — El prestamo: un credito de primera clase (PR #386, #387, #388, #389, #390, #391, #392, #393 y #394)

**EL PRESTAMO DEL LEGACY ERA AL REVES** ✗: el legacy prestaba a la **TIENDA** ✗ (su `loans` ✗ no tiene cliente ✗ ✗) ✗, y el v2 lo planta del reves ✗: el prestamo es a un **cliente** ✗ ✗ ✗. El **ADR-0008** ✗ lo deja escrito ✗ ✗ ✗.

**Y EL INTERES ES SIMPLE SOBRE EL PRINCIPAL** ✗: `total = principal + principal x pct / 100` ✗ ✗; el reparto es `total / n` ✗ a escala 4 HALF_UP ✗, y la **ULTIMA cuota absorbe la diferencia** ✗ ✗ ✗. Esa aritmetica vive en **UNA clase** ✗ (`QuotaSchedule` ✗), que comparten el plan de cuotas de una venta ✗ y el prestamo ✗ ✗.

**Y LOS ESTADOS SON LOS DEL ESQUEMA** ✗ (`draft` ✗, `active` ✗, `paid` ✗, `cancelled` ✗) ✗ y **CADA UNO DICE LO QUE SE PUEDE HACER** ✗ ✗: solo el borrador se activa ✗ (el dinero sale ✗), solo el activo se cobra ✗ (el dinero entra ✗) y solo el borrador se cancela ✗ (un activo ya tiene el dinero fuera ✗: se cobra ✗, no se cierra ✗) ✗ ✗ ✗.

**Y EL DINERO CUENTA** ✗: al activar ✗, la cartera debita el total ✗, la caja acredita el principal ✗ y los ingresos acreditan el interes ✗ (asiento de tipo `loan` ✗); el libro del cliente suma el total con su propio tipo ✗ (`loan` ✗) ✗ ✗. Al cobrar ✗, el camino de siempre ✗ (`CustomerPaymentService` ✗): movimiento `payment` ✗ y asiento `sale_payment` ✗ ✗ ✗.

**Y LO QUE DEBE UN PRESTAMO DEPENDE DE SU ESTADO** ✗: un borrador no debe nada ✗ (el dinero no ha salido ✗), y solo el activo debe lo que le queda de su total ✗ ✗ ✗.

**Y EL COBRO SE SERIALIZA** ✗: el prestamo se bloquea ✗ (`lockForUpdate` ✗) ✗ ✗. El legacy cobraba de mas ✗: leia el saldo antes ✗ y sin transaccion ✗ ✗ (su P0 #19 ✗) ✗ ✗ ✗.

**Y LA PUERTA ES SUYA** ✗: `loan.read` ✗, `loan.create` ✗ (acordar ✗), `loan.activate` ✗ (dar el dinero ✗), `loan.collect` ✗ (cobrar ✗) y `loan.cancel` ✗ (cerrar ✗) ✗ ✗; el cajero concede ✗, da ✗ y cobra ✗, y el contador supervisa ✗ y cancela ✗ ✗ ✗. Y **no es la puerta de la caja** ✗ (`caja/cobrar` ✗): un cobro de prestamo **no es una venta** ✗ ✗ ✗.

### Lo que queda abierto, con nombre

- 🔴 **LA CONDONACION DE UNA DEUDA** ✗: un prestamo activo no se cancela ✗ ✗ ✗.
- 🔴 **EL FORMULARIO DE ALTA DEL PRESTAMO** ✗: hoy se concede por la API ✗ (`POST /prestamos` ✗) ✗ ✗.
- 🔴 **EL PAPEL DEL PRESTAMO NO SE IMPRIME** ✗ ✗ ✗.
- 🔴 **LAS 7 UNIDADES CANDIDATAS** que quedan del mapa funcional: el SMS ✗, la bitacora de cobros ✗, los 9 informes ✗, las cuentas del negocio ✗, la configuracion editable ✗, y el mostrador y la lista de ventas ✗ ✗ ✗ ✗.
- 🟡 **LA LISTA DEL PRESTAMO TRAE LOS CANCELADOS** ✗ (un prestamo cancelado es un hecho ✗ ✗), pero **la ficha de un prestamo cancelado no dice quien lo cancelo** ✗ ✗.
- 🟡 **EL `design.md` §E.5** sigue nombrando el test canonico como "los seis ADR" ✗; el espejo de codigo ya dice "siete" ✗ ✗ ✗.

### F3-79 — El SMS: un OUTBOX, y el transporte es una INTERFAZ (PR #396, #398, #400, #402, #404, #406, #408, #410 y #412)

**EL SMS ERA UN ESQUEMA SIN FUNCION** ✗: la M25 dejo las tres tablas ✗ (los transportes ✗, las plantillas ✗ y el outbox ✗) ✗ y **cero** clases fuera de `app/Models/` las leian ✗ ✗. El mapa ya lo habia decidido ✗ (§9, decision 8 ✗: la abstraccion de gateway ✗, con las credenciales en variables de entorno ✗) ✗ ✗, y la auditoria lo senalo ✗ (U-5 ✗: *«esquema sin funcion»* ✗) ✗.

**Y EL ADDR-0009 DICE POR QUE** ✗ (que es lo que no se puede deducir del codigo ✗) ✗: el SMS se **ESCRIBE primero** ✗ (la fila va en `pending` ✗ y el envio es de segundo plano ✗) ✗, el **transporte es una INTERFAZ** ✗ (el dominio no sabe que existe Twilio ✗) ✗, las **credenciales nunca estan en la base** ✗ (la fila guarda el PREFIJO ✗ y el secreto sale del entorno ✗) ✗, y **Twilio es el primer gateway real** ✗ (con el local al lado ✗, que no sale a la red ✗) ✗ ✗.

**Y LOS CINCO ESTADOS DICEN LO QUE SE PUEDE HACER** ✗: lo `pending` y lo `failed` son lo que el reproductor reclama ✗, lo `sent` y lo `dead` son TERMINALES ✗ (un envio que salio no se vuelve a mandar ✗, y uno que agoto sus intentos no se reintenta solo ✗) ✗, y lo `sending` tiene un trabajo encima ✗ (con su LEASE ✗, para que un proceso muerto no lo deje bloqueado para siempre ✗) ✗ ✗.

**Y EL ENVIO NO MUEVE EL DINERO** ✗: un SMS no es una venta ✗ (no hay factura ✗, ni documento fiscal ✗, ni stock ✗, ni se toca la caja ✗) ✗, y por eso tiene su propio permiso ✗ (`sms.send` ✗) ✗ y su propia puerta ✗ ✗.

**Y LAS CREDENCIALES SE RESUELVEN AL ENVIAR, no al arrancar** ✗: un secreto ausente no es un error de arranque ✗ (el canal local no tiene ninguno ✗) ✗, es el fallo de ESE envio ✗, con su motivo ✗, y el mensaje se queda en `failed` a la vista ✗ ✗.

**Y EL TEXTO DE UN MENSAJE NO ES COPY DE LA INTERFAZ** ✗: el catalogo de la i18n es el del OPERADOR ✗ (el idioma es del usuario ✗) ✗, y el texto del mensaje lo lee el CLIENTE de la tienda ✗ ✗. Un mensaje escrito en el idioma del operador es un mensaje en el idioma equivocado ✗.

### Lo que queda abierto, con nombre

- 🔴 **EL GRUPO** ✗: mandar a un conjunto de clientes ✗ (hoy se manda a uno ✗) ✗ ✗.
- 🟡 **EL CALENDARIO DEL INFORME** ✗: por ahora trae los mas recientes ✗ ✗.
- 🔴 **EL IMPORTE DE LA FACTURA** ✗ lo tiene que dar la VENTA ✗ (el `{{payable_amount}}` ✗ de la plantilla ✗) ✗ y no el que escribe ✗: hoy lo dice la peticion ✗ ✗ ✗.
- 🔴 **EL CANAL `SMS_ENABLED` ESTA APAGADO** ✗: hasta que el canal este validado ✗ ✗ (igual que la emision fiscal ✗) ✗.
- 🟡 **LA LISTA DE LOS CLIENTES QUE TIENEN MOVIL** ✗: el envio necesita el numero ✗, y hoy se busca al cliente ✗ ✗.

### F3-80 — La bitacora y los informes de los pagos (PR #418, #420, #422, #424 y #426)

**LA CAJA TENIA TRES PREGUNTAS Y NO TENIA NINGUNA** ✗: que se cobro ✗, que se pago ✗, cuanto se debe ✗ y desde cuando ✗ ✗.

**Y LA BITACORA ES UNA LISTA Y EL INFORME ES UNA SUMA** ✗: la bitacora responde *"¿que se cobro el martes, a quien y con que medio?"* ✗ (una pregunta de una persona ✗) ✗, y el informe responde *"¿cuanto entro este mes en cada tienda y con cada medio?"* ✗ (una pregunta de un numero ✗) ✗ ✗.

**Y LAS DOS BITACORAS SON HERMANAS** ✗ (comparten el permiso `payments.read` ✗): lo que entra y lo que sale son la misma pregunta ✗ ✗. Y el cajero NO las ve ✗: el mostrador cobra ✗, no lleva la contabilidad ✗ ✗.

**Y EL AGING DE PROVEEDORES NO PUEDE COPIAR EL DE CLIENTES** ✗: el libro del cliente esta COMPLETO ✗ y el del proveedor **no** ✗ (solo recoge el saldo de apertura ✗) ✗ ✗. Por eso el informe lee las **mismas fuentes que arman el saldo** ✗ (`SupplierService::balance()` ✗) ✗, y por eso **el informe y el saldo no pueden discrepar** ✗ ✗.

**Y LO QUE SE LE PAGO DE MAS ES UN ANTICIPO** ✗: no se debe nada ✗, y la deuda es CERO ✗, no un numero negativo ✗ ✗.

### Lo que queda abierto, con nombre

- 🔴 **EL LIBRO DEL PROVEEDOR NO ESTA COMPLETO** ✗: las compras y los pagos **no escriben** en el ✗ (solo las aperturas ✗) ✗. Es la deuda con nombre que deja esta unidad ✗ ✗.
- 🔴 **LOS ANTICIPOS** ✗: el `max(0, saldo)` del legacy ✗ no traslada lo que se le pago de mas ✗ ✗ (el informe **si** lo muestra ✗, como credito ✗) ✗.
- 🔴 **EL CALENDARIO** ✗ de las bitacoras y de los informes ✗: por ahora, los mas recientes ✗ ✗.
### Deuda que queda

- `fiscal_series.assigned_by` es un dato **mas fino** que el canal para la regla del control.

### Siguiente

**LA LISTA DE DEUDA CON NOMBRE ESTA VACIA**: las tres que quedaban estan cerradas — el correo de la cotizacion (F3-51, y su encolado en la F3-53), el aviso de la cadena de transito partida en la configuracion (F3-52) y la vuelta atras de los roles de enum (F3-54). Cada una en su PR, con su suite en verde.

**Lo que sigue siendo deuda, sin unidad abierta**:

- **El acuse del correo de la cotizacion**: deliberadamente fuera (el acuse es de los documentos fiscales).

**Y LAS DECISIONES QUE SIGUEN SIENDO DEL MANTENEDOR, NO DEL CODIGO**: el **corte con el legacy** (tiene fecha pero no dia), el **agente LAN en .NET** (fuera del corte 1, porque es otro lenguaje) y el **adaptador del Portal del SENIAT** (bloqueado por el Manual Tecnico del art. 41 y la API: no se escribe ni una linea antes de tenerlos en la mano).
