# Contacts CSV export: the general contacts list

## Context

The contacts of a site (`App\Admin\Site\ContactAdmin`, under a site) can be downloaded as CSV, also as a batch action, with the context split into columns (`2026-12-19-contacts-batch-export-design.md`). The general contacts list (`App\Admin\ContactAdmin`, menu "Contacts", `/admin/contact`, all the sites) has none of this: no export route, no export format, no batch action, and no custom controller (`config/admin/system.yaml` uses Sonata's default).

Decided with you:
- Both lists get the same export: a download button and an "Export" batch action listed before "Delete".
- The `Context` JSON is split into one column per field, in both.

**Goal:** CSV export (button and batch action) on the general contacts list, sharing the code with the site contacts list.
**Architecture:** Two small traits (admin side, controller side) used by both contact admins and their controllers, plus a new controller for the general list. **Tech:** Symfony 8.2, Sonata Admin 4 and Sonata Exporter 3.4. No new packages, no migration.

## Approaches

1. **Traits shared by the two admins and the two controllers (chosen).** One place for the route, the format, the batch action and the export logic; the site list keeps its extra site check.
2. Copy the site code into the general admin and controller. Quick, but two copies of the export and the batch ordering to keep in step. Not chosen.
3. Make the general controller extend the site controller. The site controller resolves a site from the URL (`resolveSiteFromRootRequest`), which the general list does not have. Not chosen.

## Behaviour

| Rule | Value |
|---|---|
| Lists | Site contacts (`/admin/site/{id}/site-contact`, `/admin/site-contact`) and general contacts (`/admin/contact`) |
| Export button | All the contacts matching the list filters, all pages, in the list order |
| Batch action | "Export contacts to CSV" (`CONTACT_EXPORT.BATCH.LABEL`): the selected contacts, or all the filtered ones with "select all"; listed before "Delete"; no confirmation |
| File | UTF-8 with BOM, `;` delimiter, `"` enclosure, file name from Sonata's exporter; columns `Created At`, `Site`, then one column per context key (rows from `ContactExportRows`) |
| Access, site list | The `export` permission and the site check (`ContactVoter::LIST`), as now |
| Access, general list | The `export` permission of the admin (role `ROLE_ADMIN_SYSTEM_CONTACT_ALL` covers it). No site voter: the list query is already limited to the sites of a site manager by `ContactAdmin::configureQuery`, and the export reads that same query, so a site manager exports only their own sites |
| Behaviour of the site list | Unchanged for the user |

Not included: importing contacts, other export formats, changing the columns.

## Builder notes (my calls)

- `App\Admin\Traits\ContactCsvAdminTrait`: `getExportFormats()` returning `['csv']`, `addContactCsvRoutes(RouteCollectionInterface $collection): void` (adds `export`; "export" is removed for all admins by `AbstractAdmin::configureRoutes`), and `configureBatchActions(array $actions): array` that prepends `export` with `[...] + $actions`, as `ContactAdmin` does now. Both admins use it; the existing code in `Site\ContactAdmin` moves into it.
- `App\Controller\Admin\Traits\ContactCsvActionsTrait`: `exportAction(Request): Response` and `batchActionExport(ProxyQueryInterface $query, Request $request): Response`, moved from `Site\ContactCrudController`. The access check is a hook, `abstract protected function checkContactExportAccess(Request $request): ?Response`: the site controller returns `$this->preList($request)`, the general controller returns `null` after the admin's own `checkAccess('export')`.
- New `App\Controller\Admin\ContactCrudController extends AbstractCrudController` (`src/Controller/Admin/AbstractCrudController.php`), set as `controller:` in the tag of `admin.system.contact` in `config/admin/system.yaml`. Check that the general list still works (list, delete, filters) after the controller changes from Sonata's default.
- The headers use the admin's translator through `getTranslator()` and `getTranslationDomain()`, as the site controller does now (the admin's `trans()` is protected).
- Update the README table row "Contacts" ("both lists") and `docs/AGENTS.md` if the trait conventions are worth a line.
- There is no PHPUnit. Check with `make lint`, `lint:container`, `debug:router`, the existing scratch check of `ContactExportRows`, and by hand in the admin as an admin and as a site manager (see the plan).
