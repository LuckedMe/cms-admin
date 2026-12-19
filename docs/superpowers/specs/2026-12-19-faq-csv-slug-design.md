# Site FAQ CSV export / import by slug: design

## Context

The site FAQ list (`App\Admin\Site\Faq\FaqAdmin`, `FaqCrudController`) already has a CSV export (button and batch action, "Export" above "Delete") and an update-only import keyed by the item `id` (`docs/superpowers/specs/2026-12-17-faq-items-csv-design.md`). A FAQ now has a `slug` (`SluggableEntityTrait`, unique per site, `uniq_site_slug`), and the website and the API find a FAQ by it. This change makes the slug the key of the CSV, so a file can be written by hand or by a tool (the `fix-cms-pages` skill) without CMS ids, and can create FAQs and questions.

Uncommitted work already in the tree is the base: the import by `faq_slug` + `position` in `ImportSiteFaqItemsHandler` / `FaqItemCsv`, `FaqRepository::findBySiteIdAndSlugs`, `FaqImportResult::created`, and the FAQ details API read by slug. This design finishes and narrows it.

## Goals

- Export and import FAQ questions with the columns `slug, faq_title, position, active, question, answer` (the export writes them in this order; import accepts any order).
- Import updates existing rows and creates missing ones, found by `slug` (the FAQ) and `position` (the question in it).
- An exported file imports back unchanged (0 created, 0 updated).

## Non-goals

- No deleting. No `id` column. No dry run. FAQ settings other than the title (`showTitle`, `active` of the FAQ) are not in the file.

## Approaches

- A. Find a question by its text: rewording creates a new question, and a translated file never matches. Rejected.
- B (chosen). Find it by `slug` + `position`: the same in every language, so a `uk_UA` file updates what `en_GB` created. Cost: positions must be unique inside a FAQ.

## Behaviour

| Rule | Value |
|---|---|
| Required | Columns `slug` and `position`; `slug` in every row. Other columns are optional, an absent column is not changed |
| Slug | `[A-Za-z0-9_-]{1,255}` (what the API route accepts); compared case-insensitively, as the database does |
| Row | `slug` + `position` identify the question. Two rows with the same pair, or two existing questions of a FAQ with the same position: error (fix the positions first) |
| FAQ-only row | `position`, `active`, `question`, `answer` all empty: only the FAQ title is set. Used for a FAQ without questions |
| `faq_title` | Sets the title of the FAQ in the file's language. An empty cell leaves it unchanged |
| Creating | Only from a default-language file (`DEFAULT_LOCALE`). A new FAQ needs `faq_title` in its first row, a new question needs `question`; a new FAQ is active, a new question is active unless `active` says `0`. In another language a missing FAQ or question is an error ("import the default language first") |
| Empty cell | `question` / `answer`: clears the value. `position` / `active` (when the row is not FAQ-only): error |
| Unchanged cell | Written nowhere (no empty translation rows) |
| Errors | All or nothing; every error is listed with its line number |
| Result flash | "created, updated, unchanged" counts of rows |
| Export scope | The questions of the FAQs of the list (filters, or the selected rows for the batch action), FAQ list order then `position`; a FAQ without questions gives one FAQ-only row |
| Export blocked | A FAQ without a slug: no file, an error flash naming those FAQs, back to the list |
| Format | Unchanged: UTF-8 BOM, `;` and `"` from `AbstractAdmin`, `active` as `1`/`0`, formula guard, no translation fallback |

## Builder notes (my calls)

- The `id` column is removed (the request lists the columns without it); old files with `id` are rejected as an unknown column.
- The import slug rule follows the API route, not the stricter lowercase rule of the draft, so everything the API can address can be imported.
- The batch action, routes, access mapping and import form exist; only the format, the handler and the export guard change.
- The banners import translations were damaged by the draft edit (`%CREATED%`, `faq_slug` texts in `BANNER_IMPORT`) and are restored.
- The `fix-cms-pages` skill (other project) still writes the old FAQ format; it is a follow-up there.
