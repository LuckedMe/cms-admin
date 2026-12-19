# Logs CSV export Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The logs list (`App\Admin\Log\LogAdmin`, service `admin.system.log`) gets a CSV export button and an "Export" batch action listed before "Delete", with the columns `Site`, `Message`, `Method`, `Url`, `Request`, `Response`, `Context`, `Created At`.

**Architecture:** `LogExportRows` builds the rows (formula guard through `CsvFormat`), `LogCsvAdminTrait` adds the route, the format and the batch action, `LogCsvActionsTrait` holds `exportAction` / `batchActionExport` with a 10,000-row cap, and a new `LogCrudController` checks the `export` permission. The shape follows `ContactCsvAdminTrait` / `ContactCsvActionsTrait`, which stay untouched.

**Tech Stack:** Symfony 8.2, Sonata Admin 4, Sonata Exporter 3.4. No new packages, no migration. No PHPUnit: checks are lint, the router and scratch scripts run in the container.

**Spec:** `docs/superpowers/specs/2026-12-19-logs-export-design.md`

**Status (2026-12-19):** Tasks 1-3 are implemented on branch `rename-log-content-context`, not committed. Checked: `make lint`, `lint:container`, `lint:yaml`, `lint:twig`; the route `admin.system_export` exists; a scratch check of `LogExportRows` (8 lines OK: column order, null values, formula guard, special characters, 65,535 characters); the real `exportAction` run in a rolled-back transaction as a supervisor (all 3 logs, including the other-site and no-site ones), as the site manager (only their site's log) and as a plain user (access denied); the cap with exactly 10,000 rows (downloads) and 10,001 (redirect to the list with the error flash); the batch actions of the logs admin are `["export","delete"]`. Not checked: a browser, the logs list (filters, delete, batch delete) under its new controller, the batch action through Sonata's batch form, the translation of the headers in another locale.

**Branch:** work on `rename-log-content-context` (the export reads `Log::getContext()`, which exists only after the rename). The rename stays uncommitted until the user asks; do not commit anything in this plan.

## Global Constraints

- Columns, in this order: `Site`, `Message`, `Method`, `Url`, `Request`, `Response`, `Context`, `Created At`. No `headers`, no `payload`, no JSON splitting.
- File: UTF-8 with BOM, `;` delimiter, `"` enclosure (`AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`, never the literals), written by `sonata.exporter.exporter`, file name from `sonata.admin.admin_exporter`.
- Formula guard: `App\Service\Csv\CsvFormat::guard()` (inject it; no new copy of the regex).
- Row cap: `LogExportRows::MAX_ROWS = 10000`; above it nothing is downloaded, the user is redirected to the list with an error flash.
- Batch action key `export`, label `LOG_EXPORT.BATCH.LABEL` = `'Export logs to CSV'`, domain `admin-messages`, no confirmation, listed before `delete` with `[...] + $actions`.
- A controller cannot call the protected `AbstractAdmin::trans()`: use `$this->admin->getTranslator()->trans($id, [], $this->admin->getTranslationDomain())`.
- `declare(strict_types=1);`, `use function` imports, `make lint-fix` rather than hand formatting.

## Review Focus

- A site manager exports only the logs of their own sites (a log of another site, and a log without a site, are not in the file).
- A user without the `export` permission is denied, no file.
- More than 10,000 matching rows: no file, redirect to the list with the error message; exactly 10,000 still downloads.
- A cell that starts with `=`, `+`, `-`, `@`; a value with `;`, `"` and a newline; a 65,535-character value; a `null` site and `null` columns (empty cells, same column count in every row).
- The logs list itself (list, filters, delete, batch delete) still works under the new controller, and "Export" is above "Delete".

---

### Task 1: `LogExportRows`

**Files:**
- Create: `src/Service/Log/LogExportRows.php`
- Scratch (not committed): `/tmp/claude-1000/s/639407197868/scratchpad/logrows.php`

**Interfaces:**
- Produces: `App\Service\Log\LogExportRows` with `public const int MAX_ROWS = 10000;` and `public function build(iterable $logs, array $headers): array`.
  - `$headers` is `array<string, string>` keyed by `site`, `message`, `method`, `url`, `request`, `response`, `context`, `created_at`, the value being the translated column header; the column order is fixed by the class, not by the array order.
  - Returns `list<array<string, string>>`: one array per log, keys are the headers in the order above, values are strings.
- Consumes: `CsvFormat::guard(string): string`, `Log` getters (`getSite()?->getDomain()`, `getMessage()`, `getMethod()`, `getUrl()`, `getRequest()`, `getResponse()`, `getContext()`, `getCreatedAt()`).

- [ ] **Step 1: Write the scratch check first** (`logrows.php`, piped to `docker compose exec -T php-fpm php`). It boots the kernel, builds `Log` objects in memory (no database) and asserts, printing `OK`/`FAIL` per line:
  - header keys come out in the fixed order for a normal log;
  - a log with a `null` site and all `null` columns gives empty strings and the same keys;
  - `message` `=cmd()`, `+1`, `-1`, `@x` come out with a leading `'`; `created_at` is `Y-m-d H:i:s`;
  - a value `a;b "q"\nnext` stays unchanged in the row array (quoting is the writer's job), and a 65,535-character `request` stays whole;
  - `MAX_ROWS === 10000`.
- [ ] **Step 2: Run it and see it fail**
  Run: `docker compose exec -T php-fpm php < /tmp/claude-1000/s/639407197868/scratchpad/logrows.php`
  Expected: fatal error, class `App\Service\Log\LogExportRows` not found.
- [ ] **Step 3: Implement `LogExportRows`** with a constructor `private readonly CsvFormat $csvFormat`. Guard every text cell, including the site domain, with `CsvFormat::guard`; never guard `created_at`. A missing value is `''`.
- [ ] **Step 4: Run the scratch check again**
  Run: the same command. Expected: every line `OK`.
- [ ] **Step 5: `make lint-fix`, `make lint`, `docker compose exec -T php-fpm bin/console lint:container`.** Expected: `Found 0 of ... files that can be fixed`, container check OK.

### Task 2: The export on the logs list

**Files:**
- Create: `src/Admin/Traits/LogCsvAdminTrait.php`, `src/Controller/Admin/Traits/LogCsvActionsTrait.php`, `src/Controller/Admin/LogCrudController.php`
- Modify: `src/Admin/Log/LogAdmin.php` (use the trait, call `addLogCsvRoutes()` in `configureRoutes` after `remove('create')`), `config/admin/system.yaml` (`controller: 'App\Controller\Admin\LogCrudController'` in the tag of `admin.system.log`), `translations/admin-messages.en_GB.yaml`
- Scratch (not committed): `/tmp/claude-1000/s/639407197868/scratchpad/logexport.php`

**Interfaces:**
- Consumes: `LogExportRows::build()` and `MAX_ROWS` (Task 1); `AbstractCrudController::addErrorFlash(string $message, array $parameters = [], ?string $domain = null, ?string $locale = null): void`.
- Produces:
  - `LogCsvAdminTrait`: `getExportFormats(): array` (`['csv']`), `protected addLogCsvRoutes(RouteCollectionInterface $collection): void`, `protected configureBatchActions(array $actions): array`; same bodies as `ContactCsvAdminTrait` with the label `LOG_EXPORT.BATCH.LABEL`.
  - `LogCsvActionsTrait`: `#[Required] setLogExportRows(LogExportRows $logExportRows): void`, `abstract protected function checkLogExportAccess(Request $request): ?Response`, `exportAction(Request $request): Response`, `batchActionExport(ProxyQueryInterface $query, Request $request): Response`, private `translateAdmin(string $id): string`.
  - `LogCrudController extends AbstractCrudController`, uses the trait; `checkLogExportAccess` runs `$this->admin->checkAccess('export')` and returns `null`.
- Translations to add: `LOG_EXPORT.BATCH.LABEL: 'Export logs to CSV'` and `LOG_EXPORT.TOO_MANY: 'More than %max% logs match. Narrow the filters and export again.'`.

- [ ] **Step 1: Write the scratch check first** (`logexport.php`, modelled on the earlier contacts scratch: boot the kernel, set the token through the admin's `tokenStorage`, push a request with a session, `configureAdmin` by reflection, call `exportAction`). In a transaction that is rolled back, insert logs for the dev site and, for the scope test, a log of a second site and a log with no site; it prints per user (`USER_EMAIL` env var: the supervisor, the site manager, `plain` for a user without roles) the status, the number of data rows and whether the other-site and no-site rows are in the file. A second run with `MAX_ROWS` effectively reached (insert 10,001 rows with one SQL `INSERT ... SELECT` from a number sequence, in the same transaction) prints the redirect status and the flash message.
- [ ] **Step 2: Run it and see it fail**
  Run: `docker compose exec -T -e USER_EMAIL=<supervisor email> php-fpm php < /tmp/claude-1000/s/639407197868/scratchpad/logexport.php`
  Expected: the admin has no `export` route or the controller has no `exportAction` (error), nothing is exported.
- [ ] **Step 3: Implement the two traits, the controller, the admin changes, the yaml and the translations.**
  - `exportAction`: `checkLogExportAccess`, then `getDatagrid()->buildPager()`, `getQuery()`, `setFirstResult(null)`, `setMaxResults(LogExportRows::MAX_ROWS + 1)`, materialise `$query->execute()` into an array. If `count()` is above `MAX_ROWS`: `addErrorFlash('LOG_EXPORT.TOO_MANY', ['%max%' => LogExportRows::MAX_ROWS], 'admin-messages')` and return a `RedirectResponse` to `$this->admin->generateUrl('list', ['filter' => $this->admin->getFilterParameters()])`. Otherwise build the rows with the translated headers (`LOG_ENTITY.LABEL.SITE`, `.MESSAGE`, `.METHOD`, `.URL`, `.REQUEST`, `.RESPONSE`, `.CONTEXT`, `FIELD.CREATED_AT`) and return `sonata.exporter.exporter->getResponse('csv', <filename from sonata.admin.admin_exporter>, new ArraySourceIterator($rows))`.
  - `batchActionExport` returns `$this->exportAction($request)`; the query argument is unused because the export reads the same narrowed datagrid query.
- [ ] **Step 4: Run the scratch check as the supervisor, the site manager and `plain`**
  Expected: supervisor: status 200 and all rows; site manager: only their site's rows, the other-site and no-site rows absent; `plain`: `AccessDeniedException ... action export and role EXPORT`; over the cap: a redirect to the list and the error flash, no file; the dev database has the same number of logs as before (rollback).
- [ ] **Step 5: Check the wiring**
  Run: `docker compose exec -T php-fpm bin/console cache:clear`, `bin/console debug:router | grep -E "system.*log"`, `bin/console lint:container`, `lint:yaml config/ translations/`, `lint:twig templates/`, `make lint-fix`, `make lint`.
  Expected: an `export` route next to the list, edit and delete routes of the logs admin and a `batch` route; every lint passes.
- [ ] **Step 6: Check the batch actions** with a scratch call like the contacts one (`$admin->getBatchActions()` as the supervisor).
  Expected: `["export","delete"]`.

### Task 3: Docs and the final check

**Files:**
- Modify: `README.md` ("CSV export and import" table: add a Logs row, "Button and batch action, export only; columns Site, Message, Method, Url, Request, Response, Context, Created At; at most 10,000 rows; a site manager exports only their own sites"), `docs/AGENTS.md` (one line in "CSV export and import": the logs use `LogCsvAdminTrait` / `LogCsvActionsTrait` and `LogExportRows`, with the row cap), and this plan's status line.

- [ ] **Step 1: Edit the README and `docs/AGENTS.md`.**
- [ ] **Step 2: Run the full check once more**
  Run: `make lint`, `bin/console lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/`, and the IDE diagnostics for the new PHP files.
  Expected: all clean (the `config/admin/system.yaml` key-name warnings are IDE-schema noise from before this change).
- [ ] **Step 3: Write the status line in this plan** (what was run, what was not: no browser check, the list/filters/delete of the logs list under its new controller, the batch action through Sonata's batch form), then `git status` to confirm that only the files above, the migration and the rename are changed. Do not commit.
