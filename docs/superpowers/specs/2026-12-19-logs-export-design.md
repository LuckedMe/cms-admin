# Logs CSV export

## Context

The logs list (`App\Admin\Log\LogAdmin`, menu "Logs", model `App\Entity\Log\Log`) has no export: no export route, no export format, no batch action, and no custom controller. The contacts lists already have a CSV export with a download button and an "Export" batch action listed before "Delete" (`2026-12-19-contacts-batch-export-design.md`, `2026-12-19-contacts-general-export-design.md`).

Decided with you:
- The logs list gets the same kind of export: a download button and an "Export" batch action listed before "Delete".
- The columns are, in this order: `Site`, `Message`, `Method`, `Url`, `Request`, `Response`, `Context`, `Created At`. `headers` and `payload` are left out, which also keeps the `token` stored in `payload` out of the file.
- No JSON splitting: each value goes into one cell as stored.

**Goal:** CSV export (button and batch action) on the logs list.
**Architecture:** A `LogExportRows` service builds the rows, two traits (admin side, controller side) add the route, the format, the batch action and the export action, and a new `LogCrudController` checks the permission. **Tech:** Symfony 8.2, Sonata Admin 4 and Sonata Exporter 3.4. No new packages, no migration.

**Depends on:** the rename of the log column `content` to `context` (branch `rename-log-content-context`, not committed yet). The export column is `Context` and reads `Log::getContext()`.

## Approaches

1. **New log traits that mirror the contact ones (chosen).** `LogCsvAdminTrait` and `LogCsvActionsTrait`, a few dozen lines duplicated, and the shipped contacts export stays untouched.
2. Make the contact traits generic and use them for both. No duplication, but it changes code that is already merged and in use, for one more consumer.
3. Use Sonata's `configureExportFields()` only, with no custom rows. Simplest, but the cap, the formula guard and the translated headers would need extra hooks anyway. Not chosen.

## Behaviour

| Rule | Value |
|---|---|
| List | The logs list (`admin.log.log` or the code in `config/admin/*.yaml`; check it) |
| Export button | All the logs matching the list filters, all pages, in the list order |
| Batch action | "Export logs to CSV" (`LOG_EXPORT.BATCH.LABEL`): the selected logs, or all the filtered ones with "select all"; listed before "Delete"; no confirmation |
| File | UTF-8 with BOM, `;` delimiter, `"` enclosure (`AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`), file name from Sonata's exporter |
| Columns | `Site` (domain), `Message`, `Method`, `Url`, `Request`, `Response`, `Context`, `Created At` (`Y-m-d H:i:s`); headers are translated labels (`LOG_ENTITY.LABEL.*`, `FIELD.CREATED_AT`) |
| Cells | The value as stored, one cell each. A value that starts with `=`, `+`, `-`, `@`, a tab or a carriage return gets the formula guard (`CsvFormat::guard`), because `url`, `request` and `message` come from outside |
| Empty value | An empty cell |
| Row cap | 10,000 rows. If the query returns more, nothing is downloaded: the user goes back to the list with an error message that asks to narrow the filters |
| Access | The `export` permission of the admin. A site manager exports only their own sites: `LogAdmin::configureQuery` limits the list query and the export reads that same query |
| Behaviour of the list | Unchanged for the user (list, filters, delete, batch delete) |

Not included: `headers` and `payload` columns, JSON splitting, importing logs, other export formats, secrets masking (nothing secret is exported).

## Builder notes (my calls)

- `App\Service\Log\LogExportRows::build(iterable $logs, array $headers): array` returns `list<array<string, string>>` with the same keys in the same order for every row (the CSV header comes from the first row). It uses `CsvFormat::guard`. Inject `CsvFormat`; do not add a third copy of the guard regex.
- `App\Admin\Traits\LogCsvAdminTrait`: `getExportFormats(): array` returning `['csv']`, `addLogCsvRoutes(RouteCollectionInterface $collection): void` (adds `export`; the parent removes it for all admins), and `configureBatchActions(array $actions): array` that prepends `export` with `[...] + $actions`, as `ContactCsvAdminTrait` does. `LogAdmin::configureRoutes` calls `addLogCsvRoutes()` after `parent::configureRoutes()`.
- `App\Controller\Admin\Traits\LogCsvActionsTrait`: `exportAction(Request): Response` and `batchActionExport(ProxyQueryInterface $query, Request $request): Response`, same shape as `ContactCsvActionsTrait`. The cap: set `setMaxResults(10001)` on the datagrid query, and if more than 10,000 rows come back, add a flash error and redirect to the list; do not stream a partial file.
- New `App\Controller\Admin\LogCrudController extends AbstractCrudController`, set as `controller:` in the tag of the logs admin. Its access check is `$this->admin->checkAccess('export')`.
- Headers use the admin's translator through `getTranslator()` and `getTranslationDomain()` (the admin's `trans()` is protected). Add `LOG_EXPORT.BATCH.LABEL: 'Export logs to CSV'` and the cap message to `translations/admin-messages.en_GB.yaml`; reuse `LOG_ENTITY.LABEL.*` for the headers.
- `Log::getRequest()` and `getResponse()` can be long text (up to 65,535 characters each): no truncation; the quoting of the CSV writer is enough.
- README: the "CSV export and import" table gets a Logs row (button and batch action, export only). `docs/AGENTS.md`: one line on the log traits.
- There is no PHPUnit. Check with `make lint`, `lint:container`, `lint:twig`, `lint:yaml`, `debug:router`, a scratch script for `LogExportRows` (order, empty values, the formula guard, a long text, a value with `;`, `"` and a newline), a scratch run of the export action as a supervisor, as a site manager (another site's log must be absent) and as a plain user (denied), plus the cap with a temporary lowered limit or inserted rows in a rolled-back transaction. Say what was and was not checked; no browser check unless asked.
