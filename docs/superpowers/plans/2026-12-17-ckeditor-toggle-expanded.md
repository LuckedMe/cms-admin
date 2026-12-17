# Admin CKEditor toggleExpanded: plan

Design: [../specs/2026-12-17-ckeditor-toggle-expanded-design.md](../specs/2026-12-17-ckeditor-toggle-expanded-design.md)

## Steps

1. **Docs**: save the Design section to `docs/superpowers/specs/2026-12-17-ckeditor-toggle-expanded-design.md` and these steps to `docs/superpowers/plans/2026-12-17-ckeditor-toggle-expanded.md`.

2. **New `templates/admin/Form/ckeditor.toggle.html.twig`**: block `ckeditor_row` that, unless `attr.class` contains `toggle-expanded-off`,
   - merges into `row_attr.class`: `toggle-expanded`, plus `is-collapsed` when the value is empty and there are no errors;
   - merges into `label_attr`: `role="button"`, `tabindex="0"`, `aria-expanded`;
   - then renders `{{ block('form_row') }}`, so Sonata's row markup is reused as is.

3. **Register the theme** in `config/packages/fos_ckeditor.yaml`, in the existing `twig.form_themes` list.

4. **`templates/admin/layout.admin.html.twig`**: in the existing `$(document).ready` script, add a delegated `$(document).on('click keydown', '.toggle-expanded > label', …)` that calls `preventDefault()`, toggles `is-collapsed` and updates `aria-expanded`. Delegation covers inline rows added later.

5. **`assets/scss/admin-ckeditor-toggle.scss`** (linked in the admin layout): pointer cursor and a ▸/▾ caret (`::before`) on the label; the collapsed rule on `.toggle-expanded.is-collapsed > .sonata-ba-field`.

## Verification
- `make yarn-dev`, `bin/console cache:clear`, `lint:twig templates/`, `lint:yaml config/`, `lint:container` (via `docker compose exec -T php-fpm`).
- In the browser:
  - Page and article edit: filled fields open, empty ones closed; toggle by mouse and keyboard.
  - Open an empty field: the editor has full width and toolbar; type, save, reload, and the field renders open.
  - Save with a collapsed filled field: the value is kept.
  - FAQ edit: existing inline items and a newly added one behave the same.
  - Temporarily add `toggle-expanded-off` to one field: it renders as before.
- No automated test suite exists, so these checks are manual. No commit unless asked.
