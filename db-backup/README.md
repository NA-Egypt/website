# Database Backups

`backup.sh` dumps the MySQL database to a gzipped file **outside this repository**
(default `~/db-backups/<database>/`) and keeps the last 14 days.

Backups contain personal data (users, sessions, WhatsApp messages and subscribers).
**Never commit a dump to git.** `*.sql` and `*.sql.gz` are ignored in this folder.

## Settings (optional, in `.env`)
- `BACKUP_DIR`: where dumps are written. Must be outside the repo.
- `BACKUP_RETENTION_DAYS`: days of dumps to keep (default 14).

## Manual run
```bash
./db-backup/backup.sh
```

## Restore
```bash
gunzip -c ~/db-backups/<database>/<file>.sql.gz | mysql -u <user> -p <database>
```

## Cron (daily at 02:00)
```cron
0 2 * * * /var/www/new/db-backup/backup.sh >> $HOME/db-backups/backup.log 2>&1
```

## Off-site copies
A backup on the same disk doesn't protect against losing the server. Copy the
dumps to encrypted off-site storage (for example S3, Backblaze B2 or rclone to
a private drive) on a schedule.
