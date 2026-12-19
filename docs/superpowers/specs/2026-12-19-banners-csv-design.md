# Site banners CSV export / import: design

## Context

The banners of a site (`App\Admin\Site\BannerAdmin`, `/admin/site/{id}/site-banner/list`, entity `App\Entity\Site\Banner`, table `site_banners`) can only be edited one by one in the form. FAQ items, pages and articles already have a CSV export and an update-by-key import (`2026-12-17-faq-items-csv-design.md`, `2026-12-19-pages-articles-csv-design.md`); banners have none: no `export` / `import` route, no batch action, no custom actions in `BannerCrudController`.

Decided with you:
- Banners get the same CSV export and import as the FAQ items: a download button, an "Export" batch action listed before "Delete", and an import page.
- The import **updates only**, by `id`. It never creates or deletes banners (a banner without images is of little use, and banners are created in the form where the images are uploaded).
- One language per file: the content language picked on the list page (`?tl=`).
- Images are not part of the CSV.

**Goal:** CSV export and update-by-id import of a site's banners.
**Architecture:** A CSV format service (no database), an import command and handler, and the `export` / `import` / `batchActionExport` actions on `BannerAdmin` and `BannerCrudController`, mirroring the FAQ items. **Tech:** Symfony 8.2, Sonata Admin 4, Gedmo Translatable, `fgetcsv`/`fputcsv`. No new packages, no migration.

## Approaches

1. **Own format service + command handler behind the banner admin (chosen).** The same layers as the FAQ items; full control of the columns, the link rules and the errors.
2. Sonata's built-in export (`configureExportFields`) plus a custom import. The built-in export cannot write the translated texts of one chosen language or the link targets as slugs. Not chosen.
3. Allow the import to create banners (empty or unknown `id`). More power, but the new rows would have no images, and a mistyped `id` would silently become a new banner. Not chosen.

## Behaviour

Columns: `id, priority, active, title, image_alt, link_type, link_url, link_page, link_article, link_target, link_no_follow` (the export writes them in this order; the import accepts any order).

| Rule | Value |
|---|---|
| Export scope | All banners of the site matching the current list filters, all pages, in the list order (`priority` descending) |
| Batch export | "Export banners to CSV" (`BANNER_EXPORT.BATCH.LABEL`) in the batch actions, above "Delete": the selected banners, or all the filtered ones with "select all"; same file format, language (`?tl=`) and access check as the export button |
| Export format | UTF-8 with BOM, `;` delimiter, `"` enclosure (`AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`), `active` and `link_no_follow` as `1`/`0`, `link_page` / `link_article` as the `slug` of the target |
| Formula guard | A `title`, `image_alt` or `link_url` cell starting with `=`, `+`, `-`, `@`, a tab or a carriage return gets a leading `'` (`CsvFormat::guard`); the import removes it (`unguard`) |
| Untranslated | Empty cells for `title` and `image_alt` (no fallback to en_GB) |
| Import | Updates only; never creates or deletes |
| Required column | `id`. Other columns are optional; an absent column is not changed |
| Empty cell | `title`, `image_alt`, `link_url`, `link_target`, `link_page`, `link_article`: clears the value. `priority`, `active`, `link_no_follow`: error |
| Unchanged cell | Written nowhere (no empty translation rows) |
| `id` rules | Must be the `id` of a banner of this site; an unknown `id`, an `id` of another site and a duplicate `id` in the file are errors |
| `priority` | A whole number, `0` or more |
| `active`, `link_no_follow` | `1` or `0` |
| `link_type` | `page`, `article`, `link` or `none`; an empty cell clears it (no link) |
| Link targets | The type decides which target is used and the others are cleared: `page` needs `link_page`, `article` needs `link_article`, `link` needs `link_url` (and may have `link_target`), `none` clears all of them. A type whose target is empty, or a slug that is not a page / article of this site, is an error, except when the banner already has that type with an empty target (the default of a new banner is `link` without a url, and a file the export wrote must import back unchanged) |
| `link_target` | `_top` or `_blank` (`LinkTarget`), or empty |
| Errors | All or nothing: any error means no change; every error is listed with its line number |
| Import delimiter and enclosure | Chosen on the import page, one byte each, prefilled with the constants; no auto-detection |
| Limits | 2 MB file, UTF-8 only |
| Access | Export: the `export` permission and `BannerVoter::LIST` for the site. Import: the `import` permission and `BannerVoter::LIST` for the site. `BannerVoter::UPDATE` is not checked per row: it only repeats the site check (the user manages the site and the banner belongs to it), and the handler loads only the banners of this site; with a class subject only `LIST` and `CREATE` work. `ROLE_ADMIN_SITE_BANNER_ALL` already covers the actions |

Not included: the image files (`desktop_image`, `mobile_image`; the `image_alt` text is exported), creating or deleting banners, importing other languages in the same file and a dry-run preview are not included.

## Builder notes (my calls)

- `App\Service\Banner\BannerCsv` (format only, no database): the column list, `export()` rows from banners (with the content locale set and `setTranslationFallback(false)` before loading), and `read(string $path, string $delimiter, string $enclosure)` with the result shape of `FaqItemCsv` (rows plus errors). It uses `Service/Csv/CsvFormat` for the BOM, the guard and the parser.
- `App\Message\Command\Site\ImportSiteBannersCommand` and its handler in `MessageHandler/Command/Site`, same shape as `ImportSiteFaqItemsCommand`: validate every row first, report every error with its line number, then change. The command bus wraps the handler in a transaction. The link slugs are resolved with the existing `PageRepository` / `ArticleRepository` (the form uses `getChoiceListBySiteId`; check whether a lookup by slug exists, or add a small one).
- `BannerAdmin` is the first admin to need both: it has no `configureRoutes()` or `getAccessMapping()` override, so add them directly as `FaqAdmin` does: `add('export')`, `add('import')`, `['import' => 'IMPORT']`, `getExportFormats()`, `configureBatchActions` with `[...] + $actions`, and the import button template (`templates/admin/CRUD/banner/button_import.html.twig`, `import.html.twig`, copied in style from `templates/admin/CRUD/faq/`). Do not create a shared trait now; the FAQ, page and banner admins stay independent.
- `BannerCrudController` adds `exportAction`, `batchActionExport`, `importAction` and the private helpers as in `FaqCrudController`; the existing `pre*` methods stay.
- The import page: short centered delimiter and enclosure inputs with a 5px label offset, and the content language as the short label "English (GB)" (`short_locale_name` Twig filter), as on the FAQ import page.
- Translations in `translations/admin-messages.en_GB.yaml`: `BANNER_EXPORT.BATCH.LABEL`, `BANNER_IMPORT.*` (title, button, flash, hints, error messages with the line number), reusing the FAQ wording.
- Dev has no banners, so the checks insert banners in a rolled-back transaction.
- README: a Banners row in the "CSV export and import" table; `docs/AGENTS.md`: update the line that lists what the CSV export covers.
- There is no PHPUnit. Check with `make lint`, `lint:container`, `lint:twig`, `lint:yaml`, `debug:router`, a scratch script for `BannerCsv` (columns, a guarded cell, the parser errors), the handler in a rolled-back transaction (update, unchanged, every error kind, all-or-nothing), the real export action as an admin and as a site manager of another site, and say what was and was not checked; no browser check unless asked.
