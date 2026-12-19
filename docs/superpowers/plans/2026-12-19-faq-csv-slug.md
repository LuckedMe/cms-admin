# Site FAQ CSV by slug Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Export and import site FAQ questions keyed by `slug` + `position` (columns `slug, faq_title, position, active, question, answer`), creating missing FAQs and questions from a default-language file.

**Architecture:** `Service/Faq/FaqItemCsv` (no database) defines the format; `ImportSiteFaqItemsHandler` validates every row, then creates or updates; `FaqCrudController` exports and blocks an export of FAQs without a slug. Routes, the batch action ("Export" above "Delete"), the access mapping and the import form already exist.

**Tech Stack:** PHP 8.4, Symfony 8.2, Sonata Admin 4, Doctrine ORM, Gedmo Translatable. No PHPUnit: checks are scratch scripts run in the container (`docker compose exec -T php-fpm php < script.php`) inside a rolled-back transaction, plus `make lint` and the `lint:*` commands.

**Spec:** `docs/superpowers/specs/2026-12-19-faq-csv-slug-design.md`

## Global Constraints

- Starting point: 11 uncommitted files on `main` (import by `faq_slug`, API by slug). Build on them with `Edit`, never overwrite or revert them except where a task says so. Do not commit; the user asks for that. Work on a new branch `faq-csv-slug`.
- Columns, in this order: `slug, faq_title, position, active, question, answer`. No `id`.
- Delimiter and enclosure only through `AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`; `escape: ''` as in the existing code.
- Slug rule: `/^[A-Za-z0-9_-]{1,255}$/`, compared case-insensitively (`mb_strtolower`).
- Creating only when the file's locale equals `default_locale`. `declare(strict_types=1)`, `use function` imports, `make lint-fix` instead of hand formatting.
- Translation keys in `translations/admin-messages.en_GB.yaml` only. The container clock differs from the host: no migration is needed here.
- Scratch scripts go to `/tmp/claude-1000/s/639407197868/scratchpad/`. Say what was and was not checked.

## Review Focus

- A row slug `Foo` when the FAQ is stored as `foo` (the database is case-insensitive): the same FAQ, no unique-index exception.
- A FAQ with two questions at the same position (all 9 dev FAQs): the row errors, nothing changes.
- A `uk_UA` file for a slug that does not exist: one error per row, nothing created.
- A FAQ without questions: exports one FAQ-only row and imports back unchanged.
- A row with `question` filled and an empty `position`: error, not a FAQ-only row.
- An export that includes a FAQ without a slug: no file, an error flash naming it.

---

### Task 1: Restore the banners translations and check the API change

**Files:**
- Modify: `translations/admin-messages.en_GB.yaml` (`BANNER_IMPORT` block, about lines 389-440)

**Interfaces:**
- Produces: a clean `BANNER_IMPORT` block, equal to `HEAD`; the six FAQ keys it holds are re-added under `FAQ_IMPORT.ERROR` in Task 3.

- [ ] **Step 1: Create the branch** `git checkout -b faq-csv-slug`. Expected: the 11 modified files stay modified.
- [ ] **Step 2: In `BANNER_IMPORT`** restore `FLASH.SUCCESS` to `'Import done: %UPDATED% updated, %UNCHANGED% unchanged'`, `ERROR.NO_ID_COLUMN` to `'The "id" column is missing. Check that the delimiter and enclosure match the file.'`, and delete `NO_KEY`, `INVALID_SLUG`, `POSITION_REQUIRED`, `DUPLICATE_ROW`, `FAQ_TITLE_REQUIRED`, `QUESTION_REQUIRED` from it.
- [ ] **Step 3: Verify** `git diff -U0 translations/admin-messages.en_GB.yaml | grep '^@@'`. Expected: no hunk header mentions `BANNER_IMPORT`; `lint:yaml config/ translations/` passes.
- [ ] **Step 4: Verify the API change builds:** `bin/console lint:container` passes and `bin/console debug:router | grep faqs` shows `/api/sites/{id}/faqs/{faqSlug}`. A call with a JWT is not run (state it in the report).

### Task 2: The CSV format service

**Files:**
- Modify: `src/Service/Faq/FaqItemCsv.php`
- Scratch: `/tmp/claude-1000/s/639407197868/scratchpad/faqcsvformat.php`

**Interfaces:**
- Produces: `FaqItemCsv::COLUMNS = ['slug', 'faq_title', 'position', 'active', 'question', 'answer']`; `FaqItemCsv::write(iterable $faqs, iterable $items, $stream): void` where `$faqs` are `Faq` in list order and `$items` are `FaqItem` grouped by FAQ then by position (what `FaqItemRepository::findByFaqIds` returns); `read(string $path, string $delimiter, string $enclosure): FaqImportFile` as before, rows are `['line' => int, 'values' => array<string,string>]`.

- [ ] **Step 1: Write the scratch script first** with these named checks, then run it and see them fail: `columns are the six in order`; `a FAQ with two questions gives two rows with the FAQ title on each`; `a FAQ without questions gives one row with empty position, active, question, answer`; `a cell starting with = is written as '=... and read back as =...`; `a file without the slug column is MISSING_COLUMN`; `a file without the position column is MISSING_COLUMN`; `an id column is UNKNOWN_COLUMN`; `a BOM, CRLF and any column order are read`; `a blank line is skipped`.
- [ ] **Step 2: Change `COLUMNS`, `write()` and the `read()` header checks** in `FaqItemCsv`: `write` groups `$items` by `(string) $item->getFaq()->getId()` and walks `$faqs`; the `NO_ID_COLUMN` check becomes `MISSING_COLUMN` with `'%COLUMNS%' => 'slug'` / `'position'` for the missing required ones (all missing names joined with `, `). The formula guard, BOM and parser stay.
- [ ] **Step 3: Run the script.** Expected: every check `OK`.

### Task 3: The import handler

**Files:**
- Modify: `src/MessageHandler/Command/Site/ImportSiteFaqItemsHandler.php`, `translations/admin-messages.en_GB.yaml` (`FAQ_IMPORT`)
- Scratch: `/tmp/claude-1000/s/639407197868/scratchpad/faqimport.php`

**Interfaces:**
- Consumes: `FaqItemCsv::read` rows (Task 2); `FaqRepository::findBySiteIdAndSlugs(Uuid $siteId, array $slugs): array`.
- Produces: `__invoke(ImportSiteFaqItemsCommand): FaqImportResult(updated, unchanged, errors, created)`; the constructor gains `#[Autowire(param: 'default_locale')] private string $defaultLocale`. Error keys (`FAQ_IMPORT.ERROR.<KEY>`): `SLUG_REQUIRED`, `INVALID_SLUG`, `INVALID_POSITION`, `INVALID_ACTIVE`, `QUESTION_TOO_LONG`, `ANSWER_TOO_LONG`, `DUPLICATE_ROW`, `AMBIGUOUS_POSITION`, `FAQ_NOT_FOUND`, `ITEM_NOT_FOUND`, `FAQ_TITLE_REQUIRED`, `QUESTION_REQUIRED`, `FAQ_TITLE_TOO_LONG`.

- [ ] **Step 1: Write the scratch script first** (creates two FAQs' data in a transaction it rolls back; a helper builds the command with `$locale` and rows) with these checks, run it and see it fail: `update by slug+position changes question, answer, active`; `a row with the slug in other case finds the same FAQ`; `an unchanged row counts as unchanged and writes no translation`; `default locale: a missing FAQ is created with its title and active`; `default locale: a missing question is created, active unless 0`; `uk_UA: a missing FAQ is FAQ_NOT_FOUND on every row and nothing is created`; `uk_UA: a missing question of an existing FAQ is ITEM_NOT_FOUND`; `uk_UA: an existing question gets the uk_UA translation, the en_GB text is unchanged`; `two existing questions at one position is AMBIGUOUS_POSITION`; `the same slug+position twice is DUPLICATE_ROW on the second row`; `question filled with empty position is INVALID_POSITION`; `a FAQ-only row sets the FAQ title and touches no question`; `a new FAQ whose first row has no faq_title is FAQ_TITLE_REQUIRED`; `one bad row among good ones changes nothing (counts before = after)`.
- [ ] **Step 2: Remove the `id` path** (`loadItems`, the id branch of `validate`, `INVALID_ID`, `DUPLICATE_ID`, `NOT_FOUND`, `NO_KEY`) and rewrite on the slug path: `loadFaqs(command)` keys by `mb_strtolower($faq->getSlug())` and holds `items` as `array<int, list<FaqItem>>`, loaded in `$command->locale` with `refresh` as now; `validate(...)` returns the keys above for one row (slug rule from Global Constraints, position `ctype_digit`, the existing question/answer length and `active` rules, `DUPLICATE_ROW` through `$seen`); `applyBySlug` creates only when `$command->locale === $this->defaultLocale`. Count a FAQ-only row as changed when the title changed.
- [ ] **Step 3: Replace the `FAQ_IMPORT` texts:** `HELP.COLUMNS` (`slug` and `position` required, a missing column is not changed), `HELP.UPDATE_ONLY` (rows are found by slug and position, new FAQs and questions are created only from the default language, nothing is deleted, any error changes nothing), `ERROR.MISSING_COLUMN: 'The required columns are missing: %COLUMNS%. Check that the delimiter and enclosure match the file.'`, and one message per error key above; delete `NO_ID_COLUMN`, `INVALID_ID`, `DUPLICATE_ID`, `NOT_FOUND`.
- [ ] **Step 4: Run the script and `make lint`.** Expected: every check `OK`, 0 fixable files.

### Task 4: The export guard and the round trip

**Files:**
- Modify: `src/Controller/Admin/Site/FaqCrudController.php` (`createExportResponse`), `translations/admin-messages.en_GB.yaml` (`FAQ_EXPORT.ERROR.NO_SLUG`)
- Scratch: `/tmp/claude-1000/s/639407197868/scratchpad/faqroundtrip.php`

**Interfaces:**
- Consumes: `FaqItemCsv::write(faqs, items, stream)`, the import handler (Task 3).

- [ ] **Step 1: Write the scratch script first** with checks: `the export of FAQs with slugs and unique positions, read and imported back, gives 0 created, 0 updated`; `a FAQ without questions round trips`; `a question starting with = round trips`; `the export order is FAQ list order then position`; `a FAQ with no slug stops the export: no CSV, error flash naming the FAQ, redirect to the list`; `FaqAdmin batch actions list "export" before "delete"`. Run it and see the first ones fail.
- [ ] **Step 2: In `createExportResponse`** collect the FAQs of `$query->execute()` (already iterated for the ids), and when any has an empty slug call `addErrorFlash('FAQ_EXPORT.ERROR.NO_SLUG', ['%FAQS%' => <their titles joined with ", ", at most 10, then "…">])` and redirect to the list route as `importAction` does (`['id' => site id, 'tl' => $locale]`); otherwise pass the FAQs and the items to `FaqItemCsv::write`. Add the `FAQ_EXPORT.ERROR.NO_SLUG` text.
- [ ] **Step 3: Run the script, then** `make lint`, `bin/console lint:container`, `lint:yaml config/ translations/`, `lint:twig templates/`, `bin/console cache:clear` and `debug:router | grep -i faq` (routes `export`, `import`, `batch` present). Expected: all pass.

### Task 5: Documentation

**Files:**
- Modify: `README.md` (FAQ CSV mention under Features; keep the user's API row edit), `docs/AGENTS.md` (CSV section: FAQ items now keyed by slug + position, create-only-in-default-locale, export blocked for FAQs without slug), `docs/superpowers/specs/2026-12-17-faq-items-csv-design.md` (one line at the top: superseded for the format and the key by `2026-12-19-faq-csv-slug-design.md`), `tests/_https/` untouched.

- [ ] **Step 1: Edit with `Edit`** (never a full rewrite; the README has uncommitted edits of the user). Describe the columns, the key, the creation rule and the empty-slug guard.
- [ ] **Step 2: Verify** every file and route mentioned exists (`ls`, `debug:router`), and `git status` shows only the intended files plus the user's earlier edits.
- [ ] **Step 3: Report** what was run and what was not (no browser, no JWT API call, no other locale checked in the UI, the `fix-cms-pages` skill still writes the old format), and ask whether to commit. Do not commit.
