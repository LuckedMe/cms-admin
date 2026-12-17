# Admin CKEditor toggleExpanded: design

## Context
Entity edit pages stack several tall CKEditor fields, most of them often empty. Each CKEditor field gets a toggle where its label is: **closed** when the value is empty/null, **open** when it has a value.

## Design

### Approaches
- **Form theme block `ckeditor_row` (chosen).** `CKEditorType` has the block prefix `ckeditor`, so one Twig block covers all 8 current fields and future ones. No change in `src/Admin`.
- Opt-in option/helper per field: more control, but every field must be edited and new ones are easy to miss.
- JS only (wait for CKEditor, inspect the value): editors flash open before closing, and dynamically added inline rows need extra hooks.

### Behaviour
- On by default for every `CKEditorType` field, including inline FAQ items.
- Turn off per field with a CSS class:
  ```php
  'attr' => ['class' => self::CLASS_TOGGLE_EXPANDED_OFF], // 'toggle-expanded-off'
  ```
  No class is needed to turn it on.
- `TextareaType` fields are opt-in: `'attr' => ['class' => 'toggle-expanded-on']` (`self::CLASS_TOGGLE_EXPANDED_ON` in admins). Used by the three Site Settings code block fields. Other field types are not affected.
- Empty means `null` or an empty/whitespace string after `trim`.
- A field with validation errors renders open.
- Clicking the label (or Enter/Space on it) toggles. State is not remembered after reload, and is not re-evaluated while typing.
- Collapsed content is hidden with `height: 0; overflow: hidden; visibility: hidden`, not `display: none`, so CKEditor 4 still initialises with the right width. The value is still submitted.

