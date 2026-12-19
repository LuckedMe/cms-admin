# Site contacts: batch export

## Context

The CSV download of the site contacts exists (`ContactAdmin`, `ContactCrudController::exportAction`). This adds the same export as a batch action of the contacts list.

## Behaviour

| Rule | Value |
|---|---|
| Batch action | "Export contacts to CSV": the selected contacts, or all the filtered ones with "select all" |
| Order | "Export" is listed before "Delete" |
| File | The same as the export button: BOM, `;` delimiter, `"` enclosure |
| Access | The same as the export button: `export` permission and the site check (`ContactVoter::LIST`) |
| Confirmation | None |
| Context columns | The context (JSON from the public form) is split into one column per key. Columns: Created At, Site, then the context keys in the order they first appear across the exported rows; a row without a key has an empty cell |
| Values | An array value is written as JSON (unescaped unicode); a cell starting with `= + - @ TAB CR` gets a leading `'` (formula guard) |
| Key clash | A context key equal to a fixed header (e.g. `Site`) is written as `Site (context)` |

## Approach

Reuse Sonata's exporter for the writer, the file name and the response; the rows come from `App\Service\Contact\ContactExportRows`, because the context keys differ per row and fixed export fields cannot express that. Sonata narrows the datagrid query to the selected rows before it calls `batchActionExport`, and the export iterator reads that query, so `batchActionExport` calls `exportAction`, which reads that query. Not chosen: a separate batch export path (it would duplicate the columns and the file name).
