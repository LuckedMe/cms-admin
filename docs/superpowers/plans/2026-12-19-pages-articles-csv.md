# Site pages and articles CSV export / import Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Export (button and batch action) and import (update by slug, create when missing) of a site's pages and of a site's articles as CSV.

**Architecture:** One CSV service and one command handler serve both types (`PageType::Page` / `PageType::Article`). The admins and CRUD controllers of pages and articles get the same actions through two small traits, because `PageAdmin` already overrides `configureRoutes` and `getAccessMapping`. The layout follows the FAQ implementation (`FaqItemCsv`, `ImportSiteFaqItemsHandler`, `FaqCrudController`).

**Tech Stack:** Symfony 8.2, Sonata Admin 4, Gedmo Translatable, `fgetcsv`/`fputcsv`. No new packages, no migration.

**Spec:** `docs/superpowers/specs/2026-12-19-pages-articles-csv-design.md`

**Status (2026-12-19):** Tasks 1-5 are implemented on branch `pages-articles-csv`, not committed. Checked: lint commands, scratch scripts for `CsvFormat`, `PageCsv` and `PageImportRules`, and a rolled-back run of the handler against the dev database (round trip of the 15 real pages: all unchanged). Not checked: the pages in the browser (Task 5, step 6). Deviations: `CsvFormat` has instance methods (injectable), and all "too long" errors share the key `VALUE_TOO_LONG` with `%COLUMN%` and `%MAX%`.

## Global Constraints

- Delimiter and enclosure default to `AbstractAdmin::CSV_DELIMITER` (`;`) and `AbstractAdmin::CSV_ENCLOSURE` (`"`); never repeat the literals. Export: UTF-8 with BOM, `fputcsv(..., escape: '')`. Import: UTF-8 only, 2 MB, one byte each for delimiter and enclosure.
- Columns, in one constant (`PageCsv::COLUMNS`); the order is `slug`, `active`, then the rest; the import accepts any order: `slug, active, title, sub_title, description, content, sub_content, meta_title, meta_keywords, meta_description, og_title, og_description, redirect, code_block, indexed, sitemap_change_frequency, sitemap_priority`; pages also `related_articles_title` last. Not in the file: `id`, `homepage`, `og_image`, `image`, `image_alt`, related articles.
- `slug` is required and is the key within the site; the match is by exact slug, in the same type. A slug that belongs to the other type is an error.
- A missing slug creates a row only when the file language is the default language (`default_locale`); in any other language it is an error. New rows belong to the site and are inactive unless `active` is `1`.
- The import never sets or changes the homepage and never runs `PageAdmin::attemptToSetHomepageAutomatically`; for the current homepage a changed `active` or `redirect` is an error.
- All or nothing: any error means no change and no new rows; every error carries its line number (the header is line 1). Deletion is never done.
- Formula guard: a text cell starting with `= + - @ TAB CR` gets a leading `'` on export; import removes it. Untranslated cells are exported empty (no fallback).
- Project rules (`docs/AGENTS.md`): `declare(strict_types=1);`, `readonly` handlers and DTOs, `#[Target]` on new bus parameters, messages translated in `translations/admin-messages.en_GB.yaml`, `make lint-fix`, commit only when asked.
- There is no PHPUnit. Verification is `make lint`, the `lint:*` console commands, scratch scripts for the pure logic (run with `docker compose exec -T php-fpm php < script.php`), and manual checks in the admin. Do not call anything "tested" beyond that.

## Review Focus

- A slug used by an article is imported in the pages file (and the reverse): an error with the line, nothing is changed.
- A file in `uk_UA` (not the default language) with an unknown slug: an error, nothing is created.
- The current homepage with `active=0` or a changed `redirect`: an error, as the admin form locks them.
- The same slug twice in one file, or a slug with surrounding spaces or an empty slug: errors / trimmed, not a crash or two rows.
- A `content` cell with quotes, `;`, line breaks and a leading `=`: it survives export then import unchanged.

---

### Task 1: Shared CSV helper, DTOs and the column list

**Files:**
- Create: `src/Service/Csv/CsvFormat.php`
- Create: `src/DTO/Page/PageImportError.php`, `src/DTO/Page/PageImportFile.php`, `src/DTO/Page/PageImportResult.php`

**Interfaces:**
- Produces: `CsvFormat::BOM`; `CsvFormat::guard(string $value): string`; `CsvFormat::unguard(string $value): string`; `CsvFormat::parse(string $content, string $delimiter, string $enclosure): list<array<int, string|null>>`.
- Produces: `PageImportError(?int $line, string $key, array $params = [])`; `PageImportFile(array $rows = [], array $errors = [])` with `$rows` as `list<array{line: int, values: array<string, string>}>`; `PageImportResult(int $created = 0, int $updated = 0, int $unchanged = 0, array $errors = [])`. All `readonly`, same shape as the `FaqImport*` classes.

- [ ] **Step 1: Write the scratch check** `guard`/`unguard` round trip for `=SUM(1)`, `+380`, `-1`, `@a`, `"\tx"`, plain text and an empty string, and `parse` of `a;"b;c";"d""e"\n1;2;3` into two records.
- [ ] **Step 2: Run it to see it fail** (the class does not exist): `docker compose exec -T php-fpm php < <scratch file>`. Expected: fatal error "Class ... CsvFormat not found".
- [ ] **Step 3: Implement** `CsvFormat` as a final class of static-free methods (the logic of `FaqItemCsv::guard`/`unguard`/`parse`, with `escape: ''`); create the three DTOs. `FaqItemCsv` is not changed in this plan (a later cleanup can reuse the helper).
- [ ] **Step 4: Run the scratch check again.** Expected: every round trip equals the input and the parse gives `[['a','b;c','d"e'],['1','2','3']]`.
- [ ] **Step 5: `make lint`** passes.

### Task 2: `PageCsv` service (format only)

**Files:**
- Create: `src/Service/Page/PageCsv.php`

**Interfaces:**
- Consumes: `CsvFormat`, `PageImportFile`, `PageImportError`, `AbstractPage`, `Page`, `Article`, `PageType`.
- Produces: `PageCsv::columns(PageType $type): list<string>` (the constant plus `related_articles_title` for pages); `PageCsv::write(iterable $pages, $stream, PageType $type): void`; `PageCsv::read(string $path, PageType $type, string $delimiter = AbstractAdmin::CSV_DELIMITER, string $enclosure = AbstractAdmin::CSV_ENCLOSURE): PageImportFile`.

- [ ] **Step 1: Write the scratch check** for `read` on temp files: a valid file; a file with a BOM; without a `slug` column (error `PAGE_IMPORT.ERROR.NO_SLUG_COLUMN` on line 1); an unknown column (`UNKNOWN_COLUMN`); a repeated column (`DUPLICATE_COLUMN`); a row with a wrong cell count (`COLUMN_COUNT` on its line); a non-UTF-8 file (`NOT_UTF8`); a header only (`EMPTY`); delimiter equal to enclosure (`SAME_CHARACTERS`); a `related_articles_title` column in an article file (`UNKNOWN_COLUMN`). Also `write` then `read` round trip of an in-memory `Page` with `content` = `"=1;\"x\"\nline2"`.
- [ ] **Step 2: Run it to see it fail.** Expected: class not found.
- [ ] **Step 3: Implement** `PageCsv`. `write`: BOM, header, rows in the column order; `active`/`indexed` as `1`/`0`; `sitemap_priority` formatted with one decimal; text columns guarded; the cells are read from the entity in the locale already set by the caller. `read`: the same checks and error keys as `FaqItemCsv::read`, with the prefix `PAGE_IMPORT.ERROR.` and `slug` as the required column; the cells of the text columns are unguarded, all cells are trimmed except the free-text columns (`description`, `content`, `sub_content`, `code_block`, which only get `\r\n` replaced by `\n`); the slug is trimmed.
- [ ] **Step 4: Run the scratch check again.** Expected: every case gives the listed error key and line; the round trip returns the original `content`.
- [ ] **Step 5: `make lint`** passes.

### Task 3: Command and handler

**Files:**
- Create: `src/Message/Command/Site/ImportSitePagesCommand.php`
- Create: `src/MessageHandler/Command/Site/ImportSitePagesHandler.php`

**Interfaces:**
- Consumes: `PageImportError`, `PageImportResult`, `PageType`, `PageRepository::findOneBySiteIdAndSlug`, `ArticleRepository::findOneBySiteIdAndSlug` (both `(Uuid $siteId, string $slug, ?Uuid $exceptId = null)`), `AbstractPageRepository::findHomepageBySiteId`.
- Produces: `readonly ImportSitePagesCommand(Uuid $siteId, PageType $type, string $locale, array $rows)` with `$rows` as in `PageImportFile`; `ImportSitePagesHandler::__invoke(ImportSitePagesCommand): PageImportResult`.

- [ ] **Step 1: Write the scratch check.** The handler needs the database, so the per-row rules live in a small readonly class `PageImportRules` (same namespace as the handler) that can be checked alone, with `check(array $values, bool $exists, bool $existsInOtherType, bool $isHomepage, ?string $currentRedirect, bool $currentActive, bool $isDefaultLocale): list<string>` returning error keys. Write the scratch check for it: a missing `slug`; an unknown slug in a non-default locale (`SLUG_NOT_FOUND_IN_LOCALE`); other-type clash (`SLUG_IN_OTHER_TYPE`); bad `active` (`INVALID_ACTIVE`), `indexed`, `sitemap_change_frequency`, `sitemap_priority` (one of `0.1`..`1.0`) and `redirect` (not a URL); an empty typed cell; lengths over the column limits (`TITLE_TOO_LONG`, `META_DESCRIPTION_TOO_LONG`, `TEXT_TOO_LONG`); the homepage with `active=0` or a changed `redirect` (`HOMEPAGE_LOCKED`).
- [ ] **Step 2: Run it to see it fail.** Expected: class not found.
- [ ] **Step 3: Implement** `PageImportRules` (rules from the spec table; the keys are suffixes of `PAGE_IMPORT.ERROR.`).
- [ ] **Step 4: Run the scratch check.** Expected: each case returns exactly the listed key.
- [ ] **Step 5: Implement the handler** (`readonly`, `CommandHandlerInterface`, so `config/services.yaml` tags it; the command bus gives the transaction). Load the site's rows of the type by the slugs of the file; for each line run `PageImportRules` plus the duplicate-slug check; return `PageImportResult(errors: ...)` before any change when there are errors. Apply: set the Gedmo translatable locale to `$command->locale` (as `ImportSiteFaqItemsHandler` does), write only the columns present in the file, count a row as unchanged when no value differs, create a missing row with `new Page()` / `new Article()` (site reference, inactive unless `active=1`, slug) and `persist`. Never touch `homepage`. Return the created/updated/unchanged counts.
- [ ] **Step 6: `make lint`, `lint:container`** pass. Manual check comes in Task 5.

### Task 4: Admin side: routes, access, buttons, batch action

**Files:**
- Create: `src/Admin/Traits/PageCsvAdminTrait.php`
- Modify: `src/Admin/Site/Page/PageAdmin.php`, `src/Admin/Site/Page/ArticleAdmin.php`

**Interfaces:**
- Produces: trait methods `addCsvRoutes(RouteCollectionInterface $collection): void` (adds `export` and `import`), `csvAccessMapping(): array` (`['import' => 'IMPORT']`), `csvBatchActions(array $actions): array` (prepends `export` before `delete`, `ask_confirmation: false`, label `PAGE_EXPORT.BATCH.LABEL`, only with the route and `hasAccess('export')`), `csvActionButtons(array $buttonList, string $action): array` (adds the `import` button on the list); `getExportFormats(): array` returns `['csv']`.

- [ ] **Step 1:** Implement the trait, with the same behaviour as in `FaqAdmin` (`src/Admin/Site/Faq/FaqAdmin.php`).
- [ ] **Step 2:** In both admins use the trait and call its methods from `configureRoutes`, `getAccessMapping` (merged with `make-homepage` in `PageAdmin`), `configureBatchActions` and `configureActionButtons`.
- [ ] **Step 3: Verify.** `make lint`, `lint:container`, and `debug:router | grep -E "page_(export|import)|article_(export|import)"`. Expected: the routes exist for the page and article admins (site child and top level).

### Task 5: Controllers, import page and translations

**Files:**
- Create: `src/Controller/Admin/Site/Page/Traits/PageCsvActionsTrait.php`, `templates/admin/CRUD/page/import.html.twig`, `templates/admin/CRUD/page/button_import.html.twig`
- Modify: `src/Controller/Admin/Site/Page/PageCrudController.php`, `src/Controller/Admin/Site/Page/ArticleCrudController.php`, `translations/admin-messages.en_GB.yaml`, `README.md`

**Interfaces:**
- Consumes: `PageCsv`, `ImportSitePagesCommand`, `MessageBusHandler`, `PageRepository` / `ArticleRepository`, `PageVoter::{LIST,CREATE}` (`UPDATE` supports only a page instance, so it is not used on the class).
- Produces: trait methods `exportAction(Request): Response`, `batchActionExport(ProxyQueryInterface $query, Request $request): Response`, `importAction(Request): Response`, with `abstract protected function getPageType(): PageType`. The export and the batch action share `createExportResponse`; the import form has the file, delimiter and enclosure fields built like `FaqCrudController::createImportForm` (short centered inputs, `label_attr` offset of 5px, `maxlength` 1).

- [ ] **Step 1:** Implement the trait with the logic of `FaqCrudController` (`exportAction`, `batchActionExport`, `createExportResponse`, `importAction`, `createImportForm`, `getCsvCharacterOptions`, `resolveContentLocale`); the file name is `<pages|articles>_<domain>_<locale>_<date>.csv`; access: `LIST` for export and import, and `CREATE` too when the file creates rows (check before the command runs, from the parsed rows).
- [ ] **Step 2:** Use it in both controllers (`getPageType()` returns `PageType::Page` / `PageType::Article`); `PageCrudController` keeps `makeHomepageAction` and `batchActionDelete`.
- [ ] **Step 3:** Templates: copy `templates/admin/CRUD/faq/import.html.twig` and `button_import.html.twig` and change the keys to `PAGE_IMPORT.*`; the language line uses `locale|short_locale_name` and states that unknown slugs are created only in the default language.
- [ ] **Step 4:** Translations `PAGE_EXPORT.BATCH.LABEL: 'Export to CSV'`, and `PAGE_IMPORT.*` (titles, labels, help, flash with created/updated/unchanged, and one `ERROR.*` message per key used in Tasks 2 and 3). README: one Features line.
- [ ] **Step 5: Verify.** `make lint`, `lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/`. Expected: all pass.
- [ ] **Step 6: Manual check in the admin** (page list and article list, one case each): the export button downloads the filtered rows; the batch "Export" is listed above "Delete" and exports the selected rows, or all the filtered ones with "select all"; with `?tl=uk_UA` the texts are Ukrainian and empty when untranslated; round trip: edit one `title` and one `content` (with `;`, quotes, a line break and a leading `=`), import: "1 updated" and the text is unchanged otherwise; a new slug in an `en_GB` file creates an inactive row; the same file in `uk_UA` gives the line error and creates nothing; an article slug in the pages file gives the type-clash error; the homepage with `active=0` gives the locked error; a bad `sitemap_priority` lists its line and changes nothing; a user without access to the site is denied.
- [ ] **Step 7: Commit when asked.**
