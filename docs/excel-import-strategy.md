# Excel migration strategy

Status: **designed, not implemented** (the design document schedules the importer after the
V1 core). Nothing in this repository reads a personal workbook; all development and tests use
invented data.

## Mapping (from the Phase 1 analysis)

| Workbook | MyBudgetWay |
|---|---|
| Planning sheet: one row per category, one column per month | Categories + plan entries (one per category and month), source `import` |
| Planned income cell | Income source + plan entries |
| Monthly expense sheet: one block per person, sums typed as `=a+b+c` | One summary transaction per category, person and month, marked "imported" (the workbook has no transaction detail) |
| Category label row / dropdown | Category matching step (exact name, then manual choice) |
| Merchant columns (2025) | Merchant rules (merchant → category) |
| "Monthly deficit" row | Not imported: recomputed by the engine; shown for comparison in the preview |
| Previous-year closing typed as a constant | Workspace opening balance at the first imported month |
| Project sheets (house, wedding, furniture) | Goals with items and funding sources |

## Planned flow

1. Upload (xlsx only, size-limited, parsed with PhpSpreadsheet in read-only mode, formulas
   evaluated to values, never executed as macros).
2. Detect the category column and the month columns of a planning sheet.
3. Preview: categories matched / to create, amounts per month, totals per month compared with
   the workbook's own totals (so a missing column in a workbook total is visible).
4. Confirm → everything is written in one `import_batches` row; undo deletes the whole batch.
5. A generic CSV template covers other sources.

The `transactions.import_batch_id` column and the `import` revision source already exist for this.
