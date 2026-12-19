# Site banners CSV export / import Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The banners list of a site (`App\Admin\Site\BannerAdmin`) gets a CSV export (button and "Export" batch action before "Delete") and an update-by-`id` import page.

**Architecture:** `BannerCsv` (format only, no database), `ImportSiteBannersCommand` with its handler (validate every row, then change), and `export` / `import` / `batchActionExport` actions on `BannerAdmin` and `BannerCrudController`, mirroring `FaqItemCsv`, `ImportSiteFaqItemsHandler` and `FaqCrudController`. No shared trait with the FAQ or page admins.

**Tech Stack:** Symfony 8.2, Sonata Admin 4, Gedmo Translatable, `fgetcsv` / `fputcsv`. No new packages, no migration. No PHPUnit: checks are lint, the router and scratch scripts run in the container (`docker compose exec -T php-fpm php < script.php`), the handler in a rolled-back transaction.

**Spec:** `docs/superpowers/specs/2026-12-19-banners-csv-design.md`

**Status (2026-12-19):** Tasks 1-4 are implemented on branch `banners-csv`, not committed. Checked: `make lint`, `lint:container`, `lint:yaml`, `lint:twig`; the routes `export` and `import` exist for the site-scoped and the top-level banner admin; scratch checks of `BannerCsv` (15 lines OK: BOM, header, guard, round trip, every file-level error, a custom delimiter), of the handler on the real database in a rolled-back transaction (31 cases OK: updates, unchanged rows, `uk_UA` as a translation, every error kind with its line, all or nothing, every link type, the other site's banner), the real `exportAction` as a supervisor and as the site manager (the other site's banner is absent) and as a plain user (access denied), the real `importAction` page (status 200, denied for a plain user), the batch actions `["export","delete"]`, and a round trip: the exported file imports back with 1 updated and 1 unchanged. Two bugs found by the round trip and fixed: a new banner is `link` without a url and failed `LINK_TARGET_REQUIRED` on re-import (now allowed when the banner is already in that state), and an empty `link_url` cell (`''`) was compared with `null` so every `link` row counted as updated. Not checked: a browser, an upload of a file through the import form (POST), the list / create / edit / delete of the banners list after the change, the batch action through Sonata's batch form, the headers in another locale. After adding the routes the Sonata route cache had to be cleared (`bin/console cache:clear`), otherwise `hasRoute('export')` was false and the batch action was missing.

**Branch:** create `banners-csv` from `main`. Commit nothing unless the user asks.

## Global Constraints

- Columns, in this order: `id, priority, active, title, image_alt, link_type, link_url, link_page, link_article, link_target, link_no_follow`. The import accepts any order; `id` is required; an absent column is not changed; images are never read or written.
- File: UTF-8 with BOM, `;` delimiter, `"` enclosure (`AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`, never the literals), `escape: ''`, 2 MB limit; the guard and the unguard come from `App\Service\Csv\CsvFormat` (`guard()`, `unguard()`, `parse()`, `BOM`), no new copy of the regex. Guarded columns: `title`, `image_alt`, `link_url`.
- Import is update-only and all or nothing: every row is validated first, every error is reported with its line number (header is line 1), then the entities change.
- `title` and `image_alt` are translatable (Gedmo): set the translatable locale and `setTranslationFallback(false)` before loading; an unchanged cell writes nothing (no empty translation rows).
- Empty cell: `title`, `image_alt`, `link_url`, `link_target`, `link_page`, `link_article`, `link_type` clear the value; `priority` (whole number `0`..`999999999`), `active` and `link_no_follow` (`1`/`0`) empty is an error. `link_type` is `page`, `article`, `link` or `none`; `link_target` is `_top` or `_blank`.
- Link rule: when the file has `link_type`, the type decides the target (`page` needs `link_page`, `article` needs `link_article`, `link` needs `link_url`, `none` needs nothing) and the other targets are cleared; the effective cell is the row's cell, or the banner's current value when that column is absent. A slug that is not a page / article of this site is an error, and so is a type whose target is empty, except when the banner already has that type with an empty target (the default of a new banner is `link` without a url; the exported file must import back unchanged, an empty `link_url` cell is `null`). Without a `link_type` column, each present link column is set directly and the type is unchanged.
- Access: `export` / `import` permission and `BannerVoter::LIST` for the site (the existing `preList()`); `BannerVoter::UPDATE` is not checked per row (the voter does not support a class subject).
- A controller cannot call the protected `AbstractAdmin::trans()`; use `$this->admin->getTranslator()->trans($id, [], $this->admin->getTranslationDomain())`.
- `declare(strict_types=1);`, `use function` imports, `make lint-fix` rather than hand formatting.

## Review Focus

- A banner of another site, an unknown `id` and a duplicate `id` in the file are errors and nothing changes (all or nothing, also when only the last row is bad).
- A link row: `page` with a slug of another site or an empty `link_page`; `link` with an empty `link_url`; `link_type=none` clears the other targets; an unknown `link_type` or `link_target`.
- Languages: importing with `?tl=uk_UA` writes only the `uk_UA` translation, an unchanged cell creates no translation row, and the export of an untranslated language has empty `title` / `image_alt`.
- A `title` starting with `=`, `+`, `-`, `@` is exported with a leading `'` and the import removes it; a value with `;`, `"` and a newline round-trips.
- The banners list still works (list, filters, create, edit, delete, batch delete), "Export" is above "Delete", and a user without the `import` permission gets no button and is denied on the URL.

---

### Task 1: The CSV format (`BannerCsv`) and the import DTOs

**Files:**
- Create: `src/DTO/Banner/BannerImportError.php`, `src/DTO/Banner/BannerImportFile.php`, `src/DTO/Banner/BannerImportResult.php` (the shape of `src/DTO/Faq/Faq*`), `src/Service/Banner/BannerCsv.php`
- Scratch (not committed): `/tmp/claude-1000/s/639407197868/scratchpad/bannercsv.php`

**Interfaces:**
- Produces:
  - `BannerImportError(?int $line, string $key, array $params = [])`, `BannerImportFile(array $rows = [], array $errors = [])` with `rows` as `list<array{line: int, values: array<string, string>}>`, `BannerImportResult(int $updated = 0, int $unchanged = 0, array $errors = [])` (all `readonly`).
  - `BannerCsv::COLUMNS` (the 11 columns above), `BannerCsv::TEXT_COLUMNS = ['title', 'image_alt', 'link_url']`.
  - `BannerCsv::write(iterable $banners, $stream): void` writes the BOM, the header and one row per `Banner`: `id`, `priority`, `1`/`0` for `active` and `link_no_follow`, `link_page` / `link_article` as the slug of `getLinkPage()` / `getLinkArticle()` (empty when `null`), the text columns guarded.
  - `BannerCsv::read(string $path, string $delimiter = AbstractAdmin::CSV_DELIMITER, string $enclosure = AbstractAdmin::CSV_ENCLOSURE): BannerImportFile` with the same file-level errors as `FaqItemCsv::read` (`SAME_CHARACTERS`, `NOT_UTF8`, `EMPTY`, `NO_ID_COLUMN`, `UNKNOWN_COLUMN`, `DUPLICATE_COLUMN`, `COLUMN_COUNT`), keys `BANNER_IMPORT.ERROR.<NAME>`; text columns are unguarded, the others trimmed, `\r\n` becomes `\n`.
- Consumes: `CsvFormat` (inject it).

- [ ] **Step 1: Write the scratch check first** (`bannercsv.php`). It boots the autoloader and builds `Banner` objects in memory (no database): writes two banners (one with `title` `=cmd()`, a value `a;b "q"\nnext`, a page link) into `php://memory` and checks the BOM, the header, the guard, `1`/`0`, the slug cells; reads the same file back and checks that the values round-trip (guard removed, newline kept); reads a file with a reordered header, a file without `id`, an unknown column, a repeated column, a short row, an empty file, a non-UTF-8 file, equal delimiter and enclosure, and prints `OK` / `FAIL` per line.
- [ ] **Step 2: Run it and see it fail**
  Run: `docker compose exec -T php-fpm php < /tmp/claude-1000/s/639407197868/scratchpad/bannercsv.php`
  Expected: fatal error, class `App\Service\Banner\BannerCsv` not found.
- [ ] **Step 3: Implement the three DTOs and `BannerCsv`** (copy the structure of `FaqItemCsv` / `PageCsv`, with `CsvFormat` instead of a private guard).
- [ ] **Step 4: Run the scratch check again.** Expected: every line `OK`.
- [ ] **Step 5: `make lint-fix`, `make lint`, `bin/console lint:container`.** Expected: no fixable files, container OK.

### Task 2: The import command and handler

**Files:**
- Create: `src/Message/Command/Site/ImportSiteBannersCommand.php`, `src/MessageHandler/Command/Site/ImportSiteBannersHandler.php`
- Modify: `src/Repository/Site/BannerRepository.php`
- Scratch (not committed): `/tmp/claude-1000/s/639407197868/scratchpad/bannerimport.php`

**Interfaces:**
- Consumes: `BannerImportResult`, `BannerImportError` (Task 1); `PageRepository::findOneBySiteIdAndSlug(Uuid $siteId, string $slug, ?Uuid $exceptId = null): ?AbstractPage` and the same on `ArticleRepository`; Banner setters `setPriority`, `setActive`, `setTitle`, `setImageAlt`, `setLinkType`, `setLinkUrl`, `setLinkPage(?Page)`, `setLinkArticle(?Article)`, `setLinkTarget`, `setLinkNoFollow`, `preUpdate()`.
- Produces:
  - `BannerRepository::findByIdsAndSiteId(array $ids, Uuid $siteId): list<Banner>` (the same query as `FaqItemRepository::findByIdsAndSiteId`, with `b.site = :siteId`).
  - `readonly ImportSiteBannersCommand(Uuid $siteId, string $locale, array $rows)` and `ImportSiteBannersHandler implements CommandHandlerInterface`, `__invoke(ImportSiteBannersCommand): BannerImportResult`.
  - Error keys `BANNER_IMPORT.ERROR.<NAME>`: `INVALID_ID`, `DUPLICATE_ID`, `NOT_FOUND`, `TITLE_TOO_LONG`, `IMAGE_ALT_TOO_LONG`, `LINK_URL_TOO_LONG` (255 characters), `INVALID_PRIORITY`, `INVALID_ACTIVE`, `INVALID_NO_FOLLOW`, `INVALID_LINK_TYPE`, `INVALID_LINK_TARGET`, `LINK_PAGE_NOT_FOUND`, `LINK_ARTICLE_NOT_FOUND`, `LINK_TARGET_REQUIRED`.

- [ ] **Step 1: Write the scratch check first** (`bannerimport.php`). In a transaction rolled back in a `finally`: insert two banners for the dev site and one for a second site (plain SQL, fresh UUIDs), a page and an article of the dev site (or reuse existing ones); call the handler class directly (boot the kernel, get it from the container or build it with its repositories) with rows for: an update of `priority`, `active`, `title` (default locale); the same values again (counted as unchanged); an `uk_UA` title (the default-locale title stays); each error kind above on its own row (check the keys and line numbers); a file whose last row is bad (nothing changed, read the banners back); `link_type=page` with a good slug, then `none` (targets cleared). Print `OK` / `FAIL` per case and the number of banners and translations after the rollback.
- [ ] **Step 2: Run it and see it fail**
  Run: `docker compose exec -T php-fpm php < /tmp/claude-1000/s/639407197868/scratchpad/bannerimport.php`
  Expected: class `ImportSiteBannersHandler` not found.
- [ ] **Step 3: Implement the repository method, the command and the handler.** `loadBanners` as in `ImportSiteFaqItemsHandler::loadItems` (translatable locale, no fallback, `setLocale`, `refresh`); `validate` returns the error names for a row, with the id and the duplicate checks first; the link rule from Global Constraints is validated on the effective values; the slug lookups are cached per slug inside the call. `apply` sets only the values that differ and calls `preUpdate()` when something changed; the result is `updated` and `unchanged` counts.
- [ ] **Step 4: Run the scratch check again.** Expected: every line `OK`, the database has the same number of banners and translations as before.
- [ ] **Step 5: `make lint-fix`, `make lint`, `bin/console lint:container`.** Expected: clean.

### Task 3: The admin, the controller, the templates and the translations

**Files:**
- Modify: `src/Admin/Site/BannerAdmin.php` (as `FaqAdmin`: `configureRoutes` adds `export` and `import`, `getExportFormats()` returns `['csv']`, `getAccessMapping()` returns `['import' => 'IMPORT']`, `configureBatchActions` prepends `export` with `[...] + $actions`, `configureActionButtons` adds the import button on the list), `src/Controller/Admin/Site/BannerCrudController.php` (`#[Required] initCsv(...)`, `exportAction`, `batchActionExport`, `importAction`, `createExportResponse`, `createImportForm`, `getCsvCharacterOptions`, `resolveContentLocale`; the existing `pre*` methods stay), `translations/admin-messages.en_GB.yaml`
- Create: `templates/admin/CRUD/banner/button_import.html.twig`, `templates/admin/CRUD/banner/import.html.twig` (copy the structure of the FAQ templates; `BANNER_IMPORT.*` keys; the column list is `BannerCsv::COLUMNS`)
- Scratch (not committed): `/tmp/claude-1000/s/639407197868/scratchpad/bannerexport.php`

**Interfaces:**
- Consumes: `BannerCsv`, `ImportSiteBannersCommand`, `BannerImportResult` (Tasks 1-2); `BannerRepository` (the export loads `Banner` objects for the datagrid query result); `MessageBusHandler::handleCommand`.
- Produces: routes `export` and `import` on the banners admin, the batch action `export`.
- Translations to add: `BANNER_EXPORT.BATCH.LABEL: 'Export banners to CSV'`, and `BANNER_IMPORT` with `TITLE: 'Import site banners from CSV'`, `BUTTON.OPEN`, `LABEL.DELIMITER`, `LABEL.ENCLOSURE`, `LABEL.FILE`, `FLASH.SUCCESS` (`%UPDATED%`, `%UNCHANGED%`), the hint texts, and one `ERROR.*` message per key of Tasks 1 and 2, copied in style from `FAQ_IMPORT`.

- [ ] **Step 1: Write the scratch check first** (`bannerexport.php`, modelled on the earlier export scratches: boot the kernel, set the token through the admin's `tokenStorage`, push a request with a session, `configureAdmin` by reflection). In a rolled-back transaction it inserts two banners for the dev site (one with a link) and one for another site, runs `exportAction` as the supervisor and as `manager@example.com` (a manager of the dev site) and `plain`, and prints per user the status, the header line, the number of data rows and whether the other site's banner is in the file.
- [ ] **Step 2: Run it and see it fail**
  Run: `docker compose exec -T -e USER_EMAIL=<supervisor email> php-fpm php < /tmp/claude-1000/s/639407197868/scratchpad/bannerexport.php`
  Expected: the controller has no `exportAction` (error).
- [ ] **Step 3: Implement the admin, controller, templates and translations** as listed. `createExportResponse` sets the locale and no fallback, loads the banners of the datagrid query result (the query already lists the banners of the site), and streams `BannerCsv::write` with the file name `banners_<domain>_<locale>_<date>.csv`; the import action mirrors `FaqCrudController::importAction` and redirects to the list with `tl` after a success.
- [ ] **Step 4: Run the scratch check as the supervisor, the site manager and `plain`**
  Expected: supervisor and the site manager: status 200, the dev site's two banners, the other site's banner absent; `plain`: `AccessDeniedException ... action export`.
- [ ] **Step 5: Check the wiring**
  Run: `docker compose exec -T php-fpm bin/console cache:clear`, `bin/console debug:router | grep -i banner`, `lint:container`, `lint:yaml config/ translations/`, `lint:twig templates/`, `make lint-fix`, `make lint`.
  Expected: `export` and `import` routes next to the list, create, edit, delete and batch routes of the banners admin; every lint passes.
- [ ] **Step 6: Check the batch actions and the import end to end in the script**: `$admin->getBatchActions()` keys are `["export","delete"]` for the supervisor; then, in a rolled-back transaction, run `BannerCsv::read` on a temp file written by `BannerCsv::write` (changing one title cell) and pass the rows through the handler: the title changes, the other banner is unchanged.

### Task 4: Docs and the final check

**Files:**
- Modify: `README.md` ("CSV export and import" table: a Banners row, "Button and batch action | Updates rows by `id`; never creates or deletes | `id, priority, active, title, image_alt, link_type, link_url, link_page, link_article, link_target, link_no_follow`; no images"; the intro and the features line name banners; the architecture line lists `Service/Banner/BannerCsv`), `docs/AGENTS.md` ("Used for ..." line names banners; the format-service list names `Service/Banner/BannerCsv`), and this plan's status line.

- [ ] **Step 1: Edit the README and `docs/AGENTS.md`.**
- [ ] **Step 2: Run the full check once more**
  Run: `make lint`, `bin/console lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/`, the IDE diagnostics for the new PHP files, and the README link check.
  Expected: all clean (the `config/admin/*.yaml` key-name warnings of the IDE schema were there before).
- [ ] **Step 3: Write the status line in this plan** (what was run, what was not: no browser check, the list / create / edit / delete of the banners list after the change, the batch action through Sonata's batch form, the import page in a browser), then `git status` to confirm that only the files above are changed. Do not commit.
