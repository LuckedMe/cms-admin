# Site contacts batch export Implementation Plan

**Goal:** "Export contacts to CSV" in the batch actions of the contacts list, listed before "Delete".

**Spec:** `docs/superpowers/specs/2026-12-19-contacts-batch-export-design.md`

- [x] `ContactAdmin::configureBatchActions(array $actions): array` prepends `export` (`ask_confirmation: false`, domain `admin-messages`) when the admin has the `export` route and access.
- [x] `ContactCrudController::batchActionExport(ProxyQueryInterface $query, Request $request): Response` returns `exportAction($request)`.
- [x] `App\Service\Contact\ContactExportRows::build(iterable $contacts, string $createdAtHeader, string $siteHeader): array` builds the rows (context split into columns); `ContactCrudController::exportAction` writes them with Sonata's exporter (`ArraySourceIterator`). `Contact::getContextAsText()` and `ContactAdmin::configureExportFields()` are removed.
- [x] `CONTACT_EXPORT.BATCH.LABEL` in `translations/admin-messages.en_GB.yaml`; one README line.
- [x] `make lint`, `lint:container`, `lint:twig`, `lint:yaml`, `debug:router` (the `batch` and `export` routes exist).
- [x] Rows checked with a scratch script: same keys in every row, varying keys, a clashing key, an array value, a formula-like value.
- [ ] Manual in the admin: the CSV has one column per context key; the batch dropdown order; two selected rows export two rows; "select all" with a filter exports the filtered rows; a user without site access gets access denied; batch "Delete" still works.
