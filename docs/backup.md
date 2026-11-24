# Backup and recovery

## What to back up

1. The MySQL database (all data).
2. `storage/app/private` (goal pictures).
3. The `.env` file, and above all `APP_KEY`: encrypted columns (notes, descriptions, reasons)
   and sessions cannot be read without it. Store it separately from the backups.

## Policy

- Daily encrypted database dump, kept 30 days; files weekly.
- Backups stored off the server, encrypted (e.g. `gpg` or `age`, or the provider's encrypted
  storage).
- A restore test once a month on a separate machine (checklist below).
- Deleted workspaces are erased from the live database 30 days after deletion; backups age out
  30 days later, so a deleted account is fully gone within about 60 days.

## Example (Linux)

```bash
mysqldump --single-transaction --routines --no-tablespaces -u backup -p mybudgetway \
  | gzip | gpg --encrypt -r backups@example.com > /backups/mybudgetway-$(date +%F).sql.gz.gpg
find /backups -name 'mybudgetway-*.sql.gz.gpg' -mtime +30 -delete
```

On Windows/WAMP (local use): `C:\wamp64\bin\mysql\mysql9.1.0\bin\mysqldump.exe -u root mybudgetway > backup.sql`,
then keep the file in an encrypted location.

## Monthly restore test

1. Create an empty database `mybudgetway_restore`.
2. `gpg --decrypt <file> | gunzip | mysql -u root mybudgetway_restore`
3. Point a copy of the app to it with the **same** `APP_KEY`.
4. Log in with a test account, open the dashboard of a household and check that the balances
   load and an encrypted note is readable.
5. Note the date and result in the operations log; drop the restore database.

## Recovering a deleted workspace (within 30 days)

Workspaces are soft deleted. An operator can restore one:

```bash
php artisan tinker --execute="App\Modules\Workspaces\Models\Workspace::withTrashed()->where('public_id','<ULID>')->restore();"
```

then re-add its members (memberships of a deleted account are not kept).
