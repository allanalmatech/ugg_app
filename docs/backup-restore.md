# Backup and restore

A backup is one encrypted file holding the database and all documents. `deploy/ugg.cron` makes one each night. The newest of each of the last 7 days, 4 weeks and 12 months is kept.

**It does not contain** `.env` (with `APP_KEY`) or the backup key. Keep a copy of both away from the server, with a second officer. A backup without its key cannot be opened by anybody.

Copy the `.uggb` files to a second place every week. A backup on the same server does not survive the loss of that server.

## Restore test, at least every three months

```sql
CREATE DATABASE ugg_restore CHARACTER SET utf8mb4;
GRANT ALL ON ugg_restore.* TO 'ugg_migrate'@'localhost';
```

```sh
mkdir /srv/ugg-restore
UGG_RESTORE_USER=ugg_migrate UGG_RESTORE_PASSWORD='...' php web/cli/restore.php \
  --file=/srv/ugg-backups/ugg-DATE.uggb --database=ugg_restore --storage=/srv/ugg-restore --record
```

It checks the row counts, every document's checksum, the protective triggers, the audit history and the balance of the journal. `--record` shows the date under System status. Afterwards remove the test database and folder: they hold real private records.

## After losing the server

1. Install the same version of the code up to and including the database accounts. Do not run `migrate.php`.
2. Put back `.env` and the backup key.
3. Restore as above, with the empty new database and storage folder as targets. `.env` must name a different database while restoring.
4. Set `DB_NAME` to the restored database and give `ugg_app` and `ugg_backup` the same rights on it as in the installation guide. Move the restored files into `web/storage`, and give the files to the web group: `chgrp -R www-data web/storage && chmod -R g+rwX web/storage`.
5. Run `php web/cli/audit-verify.php`, sign in, and open a few documents.

Anything entered after that backup is lost. Enter it again from the papers.
