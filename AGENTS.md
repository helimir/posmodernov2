# AGENTS.md — posmodernov2

Replacement **greenfield** for the legacy POS: **Laravel 12 + Inertia 2 + React 19 +
Tailwind 4 + Vite 6 + TypeScript 5.7**, **PostgreSQL 17 + Redis 7**, **Pest 3.8**.
No frontend test runner, no E2E, no coverage driver local.

This repo **replaces** the legacy (`D:\htdocs\pos_moderno`, PHP 8.2 + AngularJS 1.6). The
legacy is a **read-only functional reference**: `D:\htdocs\pos_moderno\Documentacion\mapa-funcional.md`
(1550 lines, Spanish) is the map of screens, the 73-table data model and the 94 prioritised
defects. Do not port its code; do reuse its domain rules.

## The plan lives here, not in your head

The active SDD change is **`fase0-fundaciones`**, in `openspec/changes/fase0-fundaciones/`:
`proposal.md`, `design.md` (906 lines), `tasks.md` (179 tasks, **all closed**), `exploration.md`,
`apply-progress.md`, 10 capability specs under `specs/`, and research under `research/`.

Read `tasks.md` and `apply-progress.md` **before** touching code: they carry the task
numbers, the dependencies, the per-PR chain and the evidence of the units already done.
`openspec/config.yaml` holds the machine-readable context: stack, `strict_tdd: true`, the
test command, the testing preconditions and the `rules` for each phase.

**Tasks are numbered `0.F.N` and each has a twin `0.F.N-T`** — the test that fixes the
rule the implementation serves. Both close together or not at all.

  **WHERE THE PROJECT IS (2026-12-14): the CUT 1 IS CLOSED, and Phase 3 runs to F3-50.** Phase 0 (the foundations), Phase 1 (the POS application, 13 units) and Phase 2 (**the cut, 14 units**: F2-01 to F2-14) are all done, each in its own PR, with the suite green. **Phase 3** has closed **F3-01 to F3-14** (the fiscal series in the UI, the print queue, the void of a sale and its two amplifications, the purchases and the returns, the payment of the instalments, the paper contingency, the expenses and the banking, the reports engine, the atomic correlative and the outbox, the registration of the agent, the active store, the delivery of the receipt to the customer, the i18n and the cut with the legacy) and then the units the operation opened afterwards: the quotations and their backoffice, the gift cards (the campaigns, the paper of the balance, the backoffice) and the transfers between stores (the domain, the backoffice, the transit account with its report, and the return to the origin with its E2E). `tasks.md` carries every task with its state, `apply-progress.md` the evidence of each unit **and the debts with a name**, and `exploration-fase3.md` the plan of the phase. **What is left is written down there**: the quotation e-mail, the notice in the configuration when two stores declare different transit accounts, and the manual rollback of the `account_role` enum.

What is **not** done, and why, is written down: the Portal del SENIAT adapter (blocked by the Manual Tecnico del art. 41 and the API: not one line before having them in hand), the monthly remision (depends on the adapter), and the LAN agent in .NET (another language and another repository: only the contract is closed here).

**THE METHOD, AND ITS TWO LESSONS.** One unit, one subagent with a **closed contract** (the scope, the rules of the repo and the traps of the domain named upfront), then a review, a PR with its issue, the CI, a squash merge, and the closing in `tasks.md` and `apply-progress.md`. **LESSON 1: a long contract kills the subagent** (the F3-10 one died without writing a line) → **brief it in 25-35 lines with the decisions already taken**. **LESSON 2: `tasks.md` has MIXED line endings** → **change the marker with a REGEX** (`/^- \[ \] (\*\*F3-\d+\*\*)/m`), never with a literal `str_replace`. And **ONE GREEN AND LIMITED PR BEATS ONE BIG AND RED**: if a change leaves the CI red, the red is fixed in **its own** PR (that is how the `print-pump` was fixed), and the unit itself is merged only with a green CI.

## The chain: one PR per unit, and how it advances

`stacked-to-main`, **10000 changed lines per PR**. Each PR opens against `main` **after the
previous one merged**, and is implemented on the previous PR's branch, then rebased onto
`main` after the merge. `tasks.md` §"Corte final" is the authoritative list with the
per-PR status; the older tables in the same file are the historical measurement.
**The repo has 97 PRs and the cut 1 is closed**: read `tasks.md` and
`apply-progress.md` for where each unit landed, not the tables above.

**The ceiling moved from 2500 to 10000 on 2026-11-11**, by the maintainer's decision, to
stop units from being split where the split fights the domain: a sale without its ledger
entry is not a reviewable unit, and the credit book without its own sign rule is worse.
The ceiling is a **budget of attention, not a target**. A unit that splits cleanly should
be split, one that cannot should not be, and no unit is allowed to grow just because the
ceiling allows it.

Non-negotiable rules of the chain:

- **One work unit per PR.** The diff must show *only* that unit. A polluted diff is a
  base bug: retarget or rebase.
- **The attempt ledger gates every unit.** The ledger command is
  `gentle-ai sdd-attempt acquire --cwd <repo> --change fase0-fundaciones --request-id <id>
  --work-unit <label> --evidence-goal <goal> --max-attempts <n> --max-changed-lines <n>`;
  launch only on `state: proceed` and keep the token, then settle with
  `--outcome passed|failed|interrupted`, `--evidence-revision`, `--diagnosis`,
  `--harness-disposition`, `--cleanup-evidence`, `--process-evidence`. **Merge before
  begin or after finish** — never rebase with an attempt open.
  **If `gentle-ai sdd-attempt` is not in the binary, there is no ledger**: run the unit
  without it and say so. The ledger is an accounting aid, not a gate that can stop the work.
- **Every PR needs** its linked issue with `status:approved`, `Closes #N`, exactly one
  `type:*` label, the repo's PR template with the full **Chain Context** (start, end,
  prior dependencies, follow-up, out of scope), the dependency diagram marking the
  current PR with 📍, the verification plan, the rollback scope and the Changes Table.
- **Rollback for the fiscal numbering is "turn it off, never renumber".**
  `fiscal.emission_enabled=false`; **never** delete `fiscal_document_reservations` or
  `fiscal_series` — once a document is issued the numbering is unrecoverable by design
  (SNAT/2026/00093 arts. 8.2, 21, 27).

## Strict TDD is on

`strict_tdd: true`. Write the test first, watch it fail, then implement.

```bash
./vendor/bin/pest                                  # suite (needs the Vite manifest)
./vendor/bin/pest --filter="NumberSeries"         # one unit
```

**Precondition:** `public/build/manifest.json` must exist, or the Feature tests that
render pages fail with `ViteManifestNotFoundException`. Run `npm run build` first.

Other gates: `vendor/bin/pint --test` · `npm run lint:check` · `npm run typecheck`.
`pint --test` currently fails on 8 pre-existing Laravel-starter files, identical to
`main` — that is the baseline, not your diff. **No coverage driver locally** (CI installs
xdebug).

PostgreSQL is the production engine, so tests run on it, never SQLite: row-level
locking and the atomic fiscal reservation cannot be proven otherwise.

## The concurrency harness

`pgsql_b` is a **second session on the same database** (`config/database.php`): row
locking is only real across two distinct PostgreSQL sessions. Concurrency tests use
`tests/Concerns/WithoutWrappingTransaction.php` — **no `RefreshDatabase`**, because its
wrapping transaction hides the rows from `pgsql_b` and the `55P03` would never reproduce.
Isolate with `TRUNCATE … RESTART IDENTITY CASCADE` in `afterEach` (`tests/Fixtures/`).

The fiscal reservation **waits** and fails with `lock_timeout`; it does **not** use
`SKIP LOCKED` (unlike the stock FIFO). Skipping the row would turn a lock into a
randomly handed-out correlative.

## The golden rule

**The fiscal engine, the tax engine, the numbering and the formats are DATA, not code.**
Changing country = inserting rows. An `if ($country === 'VE')` inside `app/Domain/` is a
defect, and there is an architecture test for it (PR17, `NoCountryLiteralsTest`).

The correlativo is reserved with `UPDATE … RETURNING` (or `SELECT … FOR UPDATE`),
**never with `rowCount()`** — the legacy derived it from `SELECT` + `rowCount()` + 1
(`_inc/helper/invoice.php:95-109`), which is not atomic and lets two terminals hand out
the same number.

## Module switches

Three switches, all **off until the channel is validated**:
`FISCAL_EMISSION_ENABLED` (`config/fiscal.php`), `SYNC_LEGACY_ADAPTER_ENABLED`
(`config/sync.php`), `PRINT_LAN_AGENT_ENABLED` (`config/print.php`).

## The i18n: the catalogue is data, it travels by area, and its cost has a ceiling

The copy does not live in the code: it lives in `language_translations`
(M25) and the server resolves it. The browser asks for it by **key**, never
for a text.

**THE CATALOGUE TRAVELS BY AREA** (F3-25), **AND THE `common` INCLUDED**
(F3-32). **The shared prop of Inertia carries NO copy at all** — not the
`common.*`, nothing: it carries the **locale** and that is all. Every area
travels in **its own resource** with cache (`GET /i18n/{locale}/{area}`, with
an `ETag` and a `Cache-Control`): the browser asks once and reuses it. The
area of a key is **its prefix** (`common.`, `pos.`, `sales.`, `fiscal.`,
`domain.`…), which already existed: no new scheme was invented. This changed
the F3-13a contract ("one language on the wire, never the two") only in the
*filtering*: it is still **one language**, but the catalogue is now split by
area instead of travelling whole.

**THE BROWSER ASKS FOR THE AREA BEFORE IT PAINTS**: the Inertia `resolve`
awaits the areas the screen declares, so the copy never shows up as a key for
an instant. A screen with raw labels is worse than a slightly slower screen.
If an area cannot be fetched, the key falls back to itself (visible, never
empty) and the console says which area failed.

**EVERY SCREEN DECLARES ITS AREAS**, in `resources/js/lib/i18n-areas.json` —
one declaration, read by the browser and by `tests/Support/CatalogAreaScanner.php`.
A screen that uses an area it does not declare would show the key instead of
the text, and the suite would stay green. The `common` is **declared like any
other area** (all 55 screens declare it): it is no longer special.

**THE COST IS MEASURED AND HAS A CEILING** (`tests/Support/CatalogCost.php`):
**per area** (≤ 40 000 B of JSON, ≤ 10 000 B with gzip) and **what the copy
pays on a page of the counter** (≤ 5 000 B with gzip). The whole-catalogue
ceiling is **retired**: it measured a sum that no longer travels anywhere.
Today: 1 431 keys, 106 698 B of JSON, 25 557 B with gzip, the largest area is
`domain` (33 752 B / 7 361 B), and the page of the counter pays **0 B** of
copy (it used to pay 2 465 B, and before that 23 052 B).

**AND THE DEPLOYMENT CHECKS THE CATALOGUE** (F3-32): `ops:check-deployment`
compares the catalogue of the base with the one of the code and **names the
key that is missing and its area**, with the same criterion as the E2E. An
installation with a stale catalogue does not find out by itself.

**AND THE SCANNER HAS A WRITTEN LIMIT**: it judges a **direct literal** in a
copy property (`{ label: 'Cuentas por cobrar' }` is a finding), and it does
**not** judge a **conditional** (`cond ? 'a' : 'b'`): telling a literal of
copy from a technical token there is guessing, and guessing in a scanner is
worse than not looking.

## Layout

```
app/Domain/          the domain: Fiscal (contracts, enums, value objects, NumberSeries), Tax
app/Models/          26 Eloquent models with real FKs and typed casts
app/Http/            controllers, requests, middleware
database/migrations/ M01–M27 (M01–M07, M21, M25–M26 so far)
database/seeders/    FiscalProfile, Taxonomy, LedgerEntryType, LegacyTranslationMap, OpeningBalances, DemoStore
tests/Unit/          pure domain, no DB
tests/Feature/       integration + concurrency (Fiscal, Inventory, Sync, Print, Accounting, Checkout)
docs/adr/            6 structural decisions, all "Aceptado"
openspec/            the SDD change (repo-local artifact store)
compose.yaml         postgres:17-alpine + redis:7-alpine  (NOT docker-compose.yml)
```

Naming is **English** for code and identifiers, **Spanish** for the domain comments and
the SDD artifacts. Commit messages are conventional commits in **English**
(`feat(fiscal): …`, `docs(tasks): …`). Never add `Co-Authored-By` trailers.

## Local environment

```bash
docker compose up -d          # postgres:17 + redis:7 (compose.yaml, not docker-compose.yml)
cp .env.example .env && php artisan key:generate
npm ci && npm run build
```

`C:\xampp\php\php.ini` must have `pdo_pgsql`, `pgsql`, `intl` and `sodium` enabled — the
same file the CLI and Apache share.

## Operating the GitHub side

`gh` is **not** authenticated on this machine. The git credential helper holds a PAT that
works against the API: `git credential fill` with `protocol=https` / `host=github.com`
returns it. Use it as `Authorization: Bearer <token>` without ever printing it.

**Gotcha that costs an hour:** PowerShell 5.1's `ConvertTo-Json` escapes the 📍 emoji as
a surrogate pair (`\ud83d\udccd`) and the GitHub API answers **HTTP 500**. Build the
payload with raw UTF-8 (PHP `json_encode($data, JSON_UNESCAPED_UNICODE)`) or drop the
emoji.

## Known gaps

- **No `README.md`** yet — it is deliverable **E9** of PR18, together with the CI
  preconditions and the `pint --test` fix.
- The CI workflows run `vendor/bin/pint` **without** `--test`, so the formatter rewrites
  instead of failing the gate, and `pest` runs before `typecheck`. Both are fixed in
  **PR18** (task 0.9.8).
- `tasks.md` still carries the old 16-PR dependency diagram and Chain Context table
  next to the authoritative 18-PR one.
- The opening balances (B1) must be **certified by a person** (`certified_at` +
  `certified_by`); no code can close that.
