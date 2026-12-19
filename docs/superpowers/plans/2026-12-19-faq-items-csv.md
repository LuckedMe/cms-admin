# FAQ items CSV export / import Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Export a site's FAQ items to CSV and import a CSV back to update them by `id`, with a compact import form and a short locale label.

**Architecture:** The export and import actions on `App\Admin\Site\Faq\FaqAdmin` and `FaqCrudController`, a format-only `FaqItemCsv` service, and an `ImportSiteFaqItemsCommand` handler that validates and updates. Most of this is already written on branch `faq-items-csv` (uncommitted). This plan verifies and commits it, then adds the import-form polish from the spec.

**Tech Stack:** Symfony 8.2, Sonata Admin 4 + Exporter, Gedmo Translatable, Twig, `fgetcsv`/`fputcsv`. No new packages, no migration.

**Spec:** `docs/superpowers/specs/2026-12-17-faq-items-csv-design.md`

## Global Constraints

- Delimiter `;` and enclosure `"` are the constants `AbstractAdmin::CSV_DELIMITER` and `AbstractAdmin::CSV_ENCLOSURE` (`src/Admin/AbstractAdmin.php`); never repeat the literals.
- Columns: `id, faq_title, position, active, question, answer` (the export writes them in this order; import accepts any order). `id` is required in the import; import updates only, never creates or deletes; any error means no change.
- Import page: delimiter and enclosure inputs are prefilled with the constants, one byte each.
- Locale label: "English (GB)", the same rule as `AbstractAdmin::transLocaleTitle`.
- Project rules (`docs/AGENTS.md`): `declare(strict_types=1);`, `@Symfony` style via `make lint-fix`, translated messages in `translations/admin-messages.en_GB.yaml`, commit only when asked.
- No PHPUnit/Codeception is installed. Verification is the lint commands plus a manual check; do not call anything "tested" beyond that.

## Review Focus

- Delimiter field emptied or set to 2+ characters: a form error is shown, nothing is imported.
- Delimiter equals enclosure: error `FAQ_IMPORT.ERROR.SAME_CHARACTERS`.
- Delimiter is a tab: accepted (the field is not trimmed); and the narrow field must still be able to hold it.
- Locale not `en_GB` (`uk_UA`, `ru_UA`): the label shows the language name with its country code and does not fail.
- Unknown locale code passed to the helper: it returns the raw code instead of throwing.

---

### Task 1: Verify and commit the existing export/import

**Files:**
- Verify: `config/packages/sonata_exporter.yaml`, `src/Admin/AbstractAdmin.php`, `src/Admin/Site/Faq/FaqAdmin.php`, `src/Controller/Admin/Site/FaqCrudController.php`, `src/Repository/Faq/FaqItemRepository.php`, `src/Service/Faq/FaqItemCsv.php`, `src/DTO/Faq/*`, `src/Message/Command/Site/ImportSiteFaqItemsCommand.php`, `src/MessageHandler/Command/Site/ImportSiteFaqItemsHandler.php`, `templates/admin/CRUD/faq/*`, `translations/admin-messages.en_GB.yaml`

**Interfaces:**
- Produces: working routes `export` and `import` on the site FAQ admin, and `FaqCrudController::getCsvCharacterOptions(string $label, string $default): array` (extended in Task 3).

- [ ] **Step 1: Run the checks**

Run: `make lint && docker compose exec -T php-fpm bin/console lint:container && docker compose exec -T php-fpm bin/console lint:twig templates/ && docker compose exec -T php-fpm bin/console lint:yaml config/ translations/`
Expected: all pass. Fix with `make lint-fix`, and read `var/log/dev.log` for failures.

- [ ] **Step 2: Check the routes**

Run: `docker compose exec -T php-fpm bin/console debug:router | grep -i faq`
Expected: `export` and `import` routes under the site FAQ admin.

- [ ] **Step 3: Manual round trip**

In the admin, open `/admin/site/{id}/site-faq/list`, click export (CSV with BOM, `;`, `"`), edit one `question` in a spreadsheet and import the file. Expected: flash "Import done: 1 updated, N unchanged". Then import a file with a bad `id`: the error table lists the line, and no row changes.

- [ ] **Step 4: Commit when asked** (the user asks for commits)

```bash
git add config/packages/sonata_exporter.yaml src/Admin src/Controller/Admin/Site/FaqCrudController.php src/Repository/Faq src/Service/Faq src/DTO/Faq src/Message/Command/Site src/MessageHandler/Command/Site templates/admin/CRUD/faq translations/admin-messages.en_GB.yaml docs/superpowers
git commit -m "added site FAQ items csv export and import"
```

### Task 2: Short locale label helper

**Files:**
- Modify: `src/Twig/GeneralExtension.php`
- Modify: `templates/admin/CRUD/faq/import.html.twig` (line with `locale|localeName(app.request.locale)`)
- Modify: `templates/bundles/SonataTranslationBundle/Block/block_locale_switcher.html.twig` (use the same filter)

**Interfaces:**
- Produces: Twig filter `short_locale_name`, backed by `GeneralExtension::shortLocaleName(string $locale, string $defaultLocale): string`. `GeneralExtension` gets `#[Autowire('%env(DEFAULT_LOCALE)%')] private readonly string $defaultLocale` through the constructor (use the same parameter style `AbstractAdmin` uses for `$defaultLocale`).

- [ ] **Step 1: Add the filter to `GeneralExtension`**

`getFilters(): array` returns `new TwigFilter('short_locale_name', [$this, 'shortLocaleName'])`. `shortLocaleName` copies the rule of `AbstractAdmin::transLocaleTitle` (lines 211-222): split the locale on `_`; for the default locale use `mb_ucfirst(Locales::getName($lang, $locale))`, otherwise `mb_ucfirst(Languages::getName($locale, $locale))`; append ` (COUNTRY)` when a country part exists. On `MissingResourceException` return the raw `$locale`.

- [ ] **Step 2: Use it in `import.html.twig`**

Replace `locale|localeName(app.request.locale)` with `locale|short_locale_name`.

- [ ] **Step 3: Use it in `block_locale_switcher.html.twig`**

Replace the `{% set parts %}…{% endif %}` block with `{{ locale|short_locale_name }}`.

- [ ] **Step 4: Verify**

Run: `docker compose exec -T php-fpm bin/console lint:twig templates/ && docker compose exec -T php-fpm bin/console lint:container`
Expected: pass. Then open the import page for `en_GB`: the help text reads "...saved as the English (GB) version." For `uk_UA` and `ru_UA` it shows the language name with `(UA)`. The locale switcher buttons look as before. For an invalid code such as `xx_XX`, the helper returns `xx_XX` without an error.

- [ ] **Step 5: Lint and commit when asked**

Run: `make lint-fix && make lint`. Commit message: `short locale label in FAQ import and locale switcher`.

### Task 3: Compact, centered delimiter and enclosure inputs

**Files:**
- Modify: `src/Controller/Admin/Site/FaqCrudController.php` (`getCsvCharacterOptions`)
- Modify: `templates/admin/CRUD/faq/import.html.twig` (only if the form widget needs a wrapper)

**Interfaces:**
- Consumes: `getCsvCharacterOptions(string $label, string $default): array` from Task 1.

- [ ] **Step 1: Set the field attributes**

In `getCsvCharacterOptions` add `'attr' => ['maxlength' => 1, 'size' => 3, 'class' => 'text-center', 'style' => 'width: 5em; text-align: center;']`. Inline style, so no SCSS or Webpack build is needed. The field width of 5em must still show a tab or a quote clearly.

- [ ] **Step 2: Keep the label and input on one line; the 5px right offset after the label is `'label_attr' => ['style' => 'margin-right: 5px;']`**

Check the rendered form: the inputs are not full-width and the text is centered. If Sonata's form theme stretches the input (`form-control` is `width: 100%`), add `'style' => 'width: 5em; ...'` with `max-width: 5em` so the inline style wins.

- [ ] **Step 3: Verify**

Run: `make lint && docker compose exec -T php-fpm bin/console lint:twig templates/`
Expected: pass. Manual check, one case each:
- Defaults: the inputs show `;` and `"`, narrow and centered.
- Empty delimiter: form error, nothing is imported.
- `;;` in the delimiter: the browser blocks the second character, and a forced POST gets the Regex error.
- Delimiter `"` with enclosure `"`: `FAQ_IMPORT.ERROR.SAME_CHARACTERS`.
- Delimiter `,` with a comma-separated file: the import works.
- Delimiter is a typed tab: accepted.

- [ ] **Step 4: Commit when asked**

Commit message: `compact centered delimiter and enclosure inputs in FAQ import`.

### Task 3b: Export as a batch action

**Files:**
- Modify: `src/Admin/Site/Faq/FaqAdmin.php` (`configureBatchActions(array $actions): array`)
- Modify: `src/Controller/Admin/Site/FaqCrudController.php` (`batchActionExport(ProxyQueryInterface $query, Request $request): Response`; `exportAction` and the batch action share `createExportResponse(Request $request, ProxyQueryInterface $query): Response`)
- Modify: `translations/admin-messages.en_GB.yaml` (`FAQ_EXPORT.BATCH.LABEL`)

- [ ] **Step 1:** Add the `export` batch action (`ask_confirmation: false`, domain `admin-messages`) before `delete` in the batch list, only when the admin has the `export` route and access.
- [ ] **Step 2:** `batchActionExport` runs `checkAccess('export')` and `preList($request)`, then returns the same CSV response as the export button, for the selected FAQs or, with "all elements", the filtered ones.
- [ ] **Step 3: Verify.** `make lint`, `lint:container`, `lint:yaml`. Manual: select two FAQs, choose the batch action, and the file holds only their items; "select all" exports the filtered list; with `?tl=uk_UA` the texts are Ukrainian.

### Task 4: HTTP examples and docs

**Files:**
- Create or modify: `tests/_https/` (an `.http` file for the FAQ export/import, next to the existing files)
- Modify: `README.md` (one line on the FAQ CSV export/import under the admin features, if features are listed there)

- [ ] **Step 1: Add the request examples**

Add a GET of the export route and a multipart POST of the import route with `file`, `delimiter` and `enclosure`, in the style of the neighbouring `.http` files.

- [ ] **Step 2: Final check**

Run: `make lint && docker compose exec -T php-fpm bin/console lint:container && docker compose exec -T php-fpm bin/console lint:twig templates/ && docker compose exec -T php-fpm bin/console lint:yaml config/ translations/`
Expected: all pass. Report what was run and what was checked by hand.
