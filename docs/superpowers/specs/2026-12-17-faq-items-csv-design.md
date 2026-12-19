# FAQ items CSV export / import: design

> The format and the key of the import (the `id` column, update only) were replaced by [2026-12-19-faq-csv-slug-design.md](2026-12-19-faq-csv-slug-design.md): rows are found by the FAQ `slug` and the question `position`, and missing FAQs and questions are created from a default-language file.

## Context

Editing FAQ questions and answers one FAQ form at a time is slow. On a site's FAQ list (`/admin/site/{id}/site-faq/list`) an admin should be able to download all questions and answers as CSV, edit them in a spreadsheet, and upload the file to update the same rows.

Decided with you:
- One CSV row is one question/answer (`FaqItem`), not an FAQ group.
- One language per file: the content language picked on the list page (`?tl=`), not the interface language in the top menu.

**Goal:** CSV export and update-by-id import of a site's FAQ items.
**Architecture:** A CSV service (format only), a command handler (validation and update), and two actions on the existing FAQ admin. **Tech:** Symfony 8.2, Sonata Admin 4, Gedmo Translatable, `fgetcsv`/`fputcsv`. No new packages, no migration.

## Approaches

1. **Own service + command handler behind the FAQ admin (chosen).** Follows the project layers; full control of the columns and errors.
2. Sonata's built-in export plus a custom import. The built-in export iterates the admin's model (`Faq`), so it cannot list items.
3. A separate FaqItem list admin with its own export/import. Adds a second screen and menu wiring for no gain.

## Behaviour (spec)

Columns: `id, faq_title, position, active, question, answer` (the export writes them in this order; import accepts any order)

| Rule | Value |
|---|---|
| Export scope | All items of the FAQs matching the current list filters, all pages; FAQ list order, then `position` |
| Batch export | "Export questions and answers to CSV" in the list's batch actions, above "Delete": the selected FAQs, or all the filtered ones with "all elements"; same file format, language (`?tl=`) and access check as the export button |
| Export format | UTF-8 with BOM, `;` delimiter, `"` enclosure (`AbstractAdmin::CSV_DELIMITER` / `CSV_ENCLOSURE`), `escape: ''`, `active` as `1`/`0`, answer as raw HTML |
| Formula guard | A `question`/`answer`/`faq_title` cell starting with `= + - @ TAB CR` gets a leading `'`; import removes it |
| Untranslated | Empty cells (no fallback to en_GB) |
| Import | Updates only; never creates or deletes |
| Required column | `id`. Other columns are optional; an absent column is not changed |
| `faq_title` | Ignored on import (context only) |
| Empty cell | `question`/`answer`: clears the value. `position`/`active`: error |
| Unchanged cell | Written nowhere (no empty translation rows) |
| Errors | All or nothing: any error means no change; every error is listed with its line number |
| Import delimiter and enclosure | Chosen on the import page, one byte each, prefilled with the constants; no auto-detection |
| Limits | 2 MB file, UTF-8 only |

## Import form

- The delimiter and enclosure inputs are short (about 5 characters wide, `maxlength="1"`) and their text is centered (`text-align: center`, set inline on the field, no new SCSS), and the label of each input has a 5px offset on the right (`label_attr` `margin-right: 5px`).
- The content language on the import page is shown as a short label, "English (GB)", not "English (United Kingdom)". It uses the same rule as `AbstractAdmin::transLocaleTitle` and the locale switcher template, in one shared Twig helper.

`faq_title` is not editable, FAQ groups are not imported, and there is no dry-run preview.

