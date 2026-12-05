# Migration Cleanup Plan

## Status
Rollback of V2 domain code is complete. All routes and views are removed.

## Remaining residues (Safe to keep or drop)
1. `pesanan.customer_id` (Column/FK/Index): added by V2 migration. Currently kept for data safety. Can be dropped in a future non-destructive migration if needed.
2. `customers` / `regions` / `finance_*` tables: added by V2. Data kept. Can be dropped if BI domain is never to be restored.
3. `bi.*` permissions: remain in `permissions` table.

## Next Steps
- Review `review/selective-bi-rollback` for PR.
- No further code changes required for the current scope.
