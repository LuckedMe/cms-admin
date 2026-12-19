# Site pages and articles CSV export / import: design

## Context

Editing the texts of many pages or articles one form at a time is slow. On a site's page list and article list an admin should be able to download the rows as CSV, edit them in a spreadsheet, and upload the file to update the existing rows and create the new ones. This follows the FAQ items CSV feature (`2026-12-17-faq-items-csv-design.md`) and the contacts export (`2026-12-19-contacts-batch-export-design.md`); the layers, the delimiter and enclosure constants and the error style are reused.

Decided with you:
- Pages (`PageAdmin`) and articles (`ArticleAdmin`) are separate lists, each with its own export and import. They share one implementation.
- One language per file: the content language picked on the list page (`?tl=`).
- `slug` is the key and is required. A row whose slug does not exist is created, but only when the file language is the default language (option B). In any other language an unknown slug is an error.
- No image and no related articles in the CSV.
- The column order: `slug`, `active`, then all the other columns. It is one constant, so it is easy to rearrange.

**Goal:** CSV export (button and batch action) and import (update by slug, create when missing) of a site's pages and of a site's articles.
**Architecture:** One CSV service (format only), one command handler (validation, update, create), and the actions on the two admins and their CRUD controllers. **Tech:** Symfony 8.2, Sonata Admin 4, Gedmo Translatable, `fgetcsv`/`fputcsv`. No new packages, no migration.

## Approaches

1. **Own service + command handler behind the two admins, shared by type (chosen).** Follows the project layers and the FAQ implementation; full control of the columns, the language and the errors.
2. Sonata's built-in export for the export side. Its columns are fixed per admin and it cannot read a single language without the fallback to the default language, so the export and import formats would differ.
3. A separate import admin screen. Adds a menu entry for no gain.

## Behaviour

Both entities are rows of the table `pages` (single-table inheritance, discriminator `Page` / `Article`). The key is `slug` within the site (`uniq_site_slug`).

Columns, in this order (one constant, `PageCsv::COLUMNS`; the import accepts any order):

`slug, active, title, sub_title, description, content, sub_content, meta_title, meta_keywords, meta_description, og_title, og_description, redirect, code_block, indexed, sitemap_change_frequency, sitemap_priority`

Pages only: `related_articles_title`, after `sitemap_priority`.

Left out: `id`, `homepage` (it has its own action), `og_image`, and for articles `image`, `image_alt` and the related articles.

| Rule | Value |
|---|---|
| Export scope | All pages (or all articles) of the site matching the current list filters, all pages of the list; list order. Batch action "Export": the selected rows, or all the filtered ones with "select all"; "Export" is listed before "Delete" |
| Export format | UTF-8 with BOM, `;` delimiter, `"` enclosure (`AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`), `escape: ''`, booleans as `1`/`0`, content as raw HTML, `sitemap_priority` as `0.1`..`1.0` |
| Formula guard | A text cell starting with `= + - @ TAB CR` gets a leading `'`; import removes it |
| Untranslated | Empty cells (no fallback to the default language) |
| Access | `export`/`import` permission plus the site check of `PageVoter` (the article controller uses it too); import also needs `CREATE` when the file creates rows (`UPDATE` cannot be checked on the class) |
| Required column | `slug`. Other columns are optional; an absent column is not changed |
| Match | Within the site, by exact `slug`, in the same type only |
| Slug | Not blank, at most 255 characters, trimmed, appears once in the file |
| Existing row | Updated: only the columns present in the file; an empty `title`, `sub_title`, `description`, `content`, `sub_content`, SEO, `redirect`, `code_block` cell clears the value (in the file language) |
| Missing row | Created when the file language is the default language: it belongs to the site, is inactive unless `active` says `1`, and gets the other defaults of the entity. In any other language: error |
| Type clash | A slug that exists in the other type (a page slug used by an article, or the reverse) is an error: the table has one slug per site |
| Homepage | The import never sets or changes the homepage. The automatic "first active page becomes the homepage" step of `PageAdmin::prePersist` is not run. For the current homepage a changed `active` or `redirect` is an error, as the admin form locks them |
| Typed cells | `active`: `1`/`0` (`true`/`false`, `yes`/`no` also accepted); an empty cell is an error. `indexed`, `sitemap_change_frequency`, `sitemap_priority`: an empty cell means "not set" and the default value of the entity is used (`indexed` 1, `weekly`, `0.5`), also on an existing row; otherwise `indexed` is `1`/`0`, the frequency one of `PageSitemapChangeFrequency`, the priority one of `0.1`..`1.0`. `redirect`: a valid URL (as the admin form) or empty |
| Lengths | Column lengths of the entity (`title`, `sub_title`, `meta_title`, `og_title`, `redirect`: 255; `meta_keywords`, `meta_description`: 1000; text columns: 65535 bytes) |
| Unchanged cell | Written nowhere (no empty translation rows) |
| Errors | All or nothing: any error means no change and no new rows; every error is listed with its line number |
| Import delimiter and enclosure | Chosen on the import page, one byte each, prefilled with the constants, short centered inputs as in the FAQ import; no auto-detection |
| Limits | 2 MB file, UTF-8 only |
| Result | A flash with the number of rows created, updated and unchanged |

The import page shows the content language as the short label (`English (GB)`, the `short_locale_name` filter), the columns, and the rule "unknown slugs are created only in `<default language>`".

Not included: deleting rows, changing the slug (the slug is the key), images, related articles, a dry-run preview, and importing both types from one file.

## Builder notes (my calls)

- Share the code through a small interface or a type parameter (`PageType::Page` / `PageType::Article`) rather than copying the FAQ classes; the column list differs only by `related_articles_title`.
- The translated fields are Gedmo-translatable: write them with the translatable locale set to the file language, and read them without the fallback, as `FaqCrudController` does. Fields that are not translatable (`active`, `indexed`, `sitemap_*`, `redirect`, `code_block`) are written the same in every language; a file in a non-default language that changes them is allowed.
- Created rows are persisted with the default-language values first, then the translated values, so the translation table is only written for non-default locales.
- Voter and roles: both `PageCrudController` and `ArticleCrudController` use `PageVoter` (`LIST`, `CREATE`) with `VoterSubject($siteId, AbstractPage::class)`; `UPDATE` supports only a page instance, not the class, so the import uses `LIST` (the user manages the site, which is what `UPDATE` means for the rows of the site) and `CREATE` when the file creates rows. Roles `ROLE_ADMIN_SITE_PAGE_ALL` and `ROLE_ADMIN_SITE_ARTICLE_ALL` already exist, and the repositories have `findOneBySiteIdAndSlug(Uuid $siteId, string $slug, ?Uuid $exceptId = null)` (per type, so the type-clash check needs the other repository).
- Translation keys go into `translations/admin-messages.en_GB.yaml`; messages in the same style as `FAQ_IMPORT.*`.
- Update `README.md` (one line) and the `.http` examples are not needed (the admin routes are session based).
