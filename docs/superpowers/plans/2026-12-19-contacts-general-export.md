# Contacts CSV export on the general contacts list Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The general contacts list (`App\Admin\ContactAdmin`) gets the CSV export button and the "Export" batch action (before "Delete"), sharing the code with the site contacts list.

**Architecture:** An admin trait (route, format, batch action) and a controller trait (`exportAction`, `batchActionExport`, with an access hook) are used by both contact admins and their controllers. A new controller serves the general list. The rows still come from `ContactExportRows`.

**Tech Stack:** Symfony 8.2, Sonata Admin 4, Sonata Exporter 3.4. No new packages, no migration.

**Spec:** `docs/superpowers/specs/2026-12-19-contacts-general-export-design.md`

**Status (2026-12-19):** Tasks 1-3 are implemented on branch `contacts-general-export`, not committed. Checked: lint commands, `debug:router`, and the real export action of the general list run in a script as a supervisor, as a site manager (a contact without a site, added in a rolled-back transaction, is absent from their file) and as a plain user (access denied); the batch actions of both admins are `["export","delete"]` for a supervisor. Not checked in a browser: the site list after the move to the traits (only its batch actions and route were loaded), the batch action through Sonata's batch form, and list / filters / delete of the general list under its new controller.

## Global Constraints

- Both lists export the same file: UTF-8 BOM, `;` and `"` (the writer of Sonata's exporter with `config/packages/sonata_exporter.yaml`), columns `Created At`, `Site`, then one column per context key (`App\Service\Contact\ContactExportRows::build(iterable $contacts, string $createdAtHeader, string $siteHeader): array`).
- "Export" is listed before "Delete" in the batch actions (`[...] + $actions`); label `CONTACT_EXPORT.BATCH.LABEL`, domain `admin-messages`, `ask_confirmation: false`.
- The site list keeps its access rule: the `export` permission and `ContactVoter::LIST` (`preList`). The general list needs only the `export` permission; its query is limited to the sites of a site manager by `App\Admin\ContactAdmin::configureQuery`.
- A controller cannot call the protected `AbstractAdmin::trans()`: use `$this->admin->getTranslator()->trans($id, [], $this->admin->getTranslationDomain())`.
- Project rules (`docs/AGENTS.md`): `declare(strict_types=1);`, `use function` imports, `make lint-fix`, commit only when asked.
- There is no PHPUnit. Verification is `make lint`, `lint:container`, `lint:twig`, `lint:yaml`, `debug:router`, scratch scripts run with `docker compose exec -T php-fpm php < script.php`, and manual checks in the admin. Do not call anything "tested" beyond that.

## Review Focus

- The site contacts list behaves as before after the move to the traits (button, batch action, access check, same file).
- A site manager on the general list exports only the contacts of their own sites, with and without "select all".
- A user without the `export` permission is denied on the general list, for the button and for the batch action.
- The general list still works after its controller changes from Sonata's default: list, filters, delete, batch delete.
- The batch dropdown order is "Export", then "Delete", on both lists; a batch action still works when the list has no rows selected (Sonata shows its "no elements" message, no file).

---

### Task 1: Admin trait used by both contact admins

**Files:**
- Create: `src/Admin/Traits/ContactCsvAdminTrait.php`
- Modify: `src/Admin/Site/ContactAdmin.php`, `src/Admin/ContactAdmin.php`

**Interfaces:**
- Produces: `ContactCsvAdminTrait::getExportFormats(): array` (returns `['csv']`), `addContactCsvRoutes(RouteCollectionInterface $collection): void` (adds `export`), `configureBatchActions(array $actions): array` (prepends `export` when the admin has the route and `hasAccess('export')`).

- [ ] **Step 1:** Create the trait by moving the code that is now in `Site\ContactAdmin`: `getExportFormats()` and `configureBatchActions()`; the route part is a protected `addContactCsvRoutes()` that calls `$collection->add('export')` (the parent removes "export" for all admins, so it has to be added back after `parent::configureRoutes()`).
- [ ] **Step 2:** In `Site\ContactAdmin` remove the moved methods, `use ContactCsvAdminTrait;`, and call `$this->addContactCsvRoutes($collection)` in `configureRoutes()` where `$collection->add('export')` was.
- [ ] **Step 3:** In `App\Admin\ContactAdmin` add `use ContactCsvAdminTrait;` and call `addContactCsvRoutes()` in `configureRoutes()` after `$collection->remove('create')`.
- [ ] **Step 4: Verify.** `make lint && docker compose exec -T php-fpm bin/console lint:container`. Then `docker compose exec -T php-fpm bin/console debug:router | grep -E "contact_(export|batch)"`. Expected: `export` and `batch` routes for `admin.contact`, `admin.site.contact` and `admin.site_admin.site.contact`.

### Task 2: Controller trait; the site controller uses it

**Files:**
- Create: `src/Controller/Admin/Traits/ContactCsvActionsTrait.php`
- Modify: `src/Controller/Admin/Site/ContactCrudController.php`

**Interfaces:**
- Consumes: `ContactExportRows` (autowired through a `#[Required]` setter, as now), Sonata's `sonata.admin.admin_exporter` and `sonata.exporter.exporter`, `ArraySourceIterator`.
- Produces: `ContactCsvActionsTrait::exportAction(Request $request): Response`, `batchActionExport(ProxyQueryInterface $query, Request $request): Response`, and the hook `abstract protected function checkContactExportAccess(Request $request): ?Response` (a non-null response stops the export).

- [ ] **Step 1:** Move `setContactExportRows()`, `exportAction()`, `batchActionExport()` and `translateAdmin()` from `Site\ContactCrudController` into the trait. `exportAction` first returns `$this->checkContactExportAccess($request)` when it is not null; the rest (datagrid query without paging, `ContactExportRows::build`, Sonata's exporter response with `ArraySourceIterator`) is unchanged.
- [ ] **Step 2:** In `Site\ContactCrudController` use the trait and implement `checkContactExportAccess()`: `$this->admin->checkAccess('export'); return $this->preList($request);` (the order of the current code).
- [ ] **Step 3: Verify.** `make lint`, `lint:container`. Manual: on a site's contacts list the export button and the batch "Export" still download the same file as before, and "Export" is above "Delete".

### Task 3: Controller of the general list, config and docs

**Files:**
- Create: `src/Controller/Admin/ContactCrudController.php`
- Modify: `config/admin/system.yaml` (`admin.system.contact` tag), `README.md`, `docs/AGENTS.md` (one line if worth it)

**Interfaces:**
- Consumes: `ContactCsvActionsTrait`, `App\Controller\Admin\AbstractCrudController`.
- Produces: `App\Controller\Admin\ContactCrudController::checkContactExportAccess(Request $request): ?Response` returning `null` after `$this->admin->checkAccess('export')`.

- [ ] **Step 1:** Create the controller (`extends AbstractCrudController`, uses the trait).
- [ ] **Step 2:** In `config/admin/system.yaml` add `controller: 'App\Controller\Admin\ContactCrudController'` to the tag of `admin.system.contact`, next to `model_class` and `manager_type`.
- [ ] **Step 3:** README: the "Contacts" row of the CSV table says the export is on both the site list and the general list. `docs/AGENTS.md`: one line that the contact admins share `ContactCsvAdminTrait` and `ContactCsvActionsTrait`.
- [ ] **Step 4: Verify.** `make lint`, `lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/`, `debug:router | grep "admin.contact"` (list, edit, delete, batch, export routes). Expected: all pass.
- [ ] **Step 5: Manual in the admin** (one case each): as an admin, the "Contacts" list shows the export button and the batch "Export" above "Delete"; two selected rows export those two; "select all" with a filter exports the filtered rows from all sites; the file columns are `Created At`, `Site` and the context keys; list, filters, delete and batch delete still work. As a site manager of one site, the export holds only that site's contacts. A user without the export permission is denied on both the button and the batch action.
- [ ] **Step 6: Commit when asked.**
