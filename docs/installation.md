# Installation

Tested on Ubuntu 24.04 with Apache 2.4, PHP-FPM 8.3 and MySQL 8.0. Oracle stopped supporting MySQL 8.0 in April 2026; prefer 8.4 LTS on a new server. It has not been tested on 8.4 yet.

## 1. Packages

```sh
apt install apache2 php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-intl php8.3-zip php8.3-gd php8.3-xml mysql-server \
  tesseract-ocr poppler-utils
a2enmod ssl proxy_fcgi setenvif headers
```

Put the code in `/srv/ugg`. Then install the two packages that make PDF and Word files:

```sh
composer install --no-dev --optimize-autoloader
```

The rest of the system works without them. PHP 8.3 is what the tests run on. The website's pages and downloads were also checked on PHP 8.6.

## 2. Database

Three accounts are used. The everyday one cannot change tables or empty the audit history.

```sql
SET PERSIST log_bin_trust_function_creators = 1;  -- lets the migration create the audit triggers
CREATE DATABASE ugg CHARACTER SET utf8mb4;
CREATE USER 'ugg_app'@'localhost' IDENTIFIED BY 'a long random password';
GRANT SELECT, INSERT, UPDATE, DELETE ON ugg.* TO 'ugg_app'@'localhost';
CREATE USER 'ugg_migrate'@'localhost' IDENTIFIED BY 'another long random password';
GRANT ALL ON ugg.* TO 'ugg_migrate'@'localhost';
CREATE USER 'ugg_backup'@'localhost' IDENTIFIED BY 'a third long random password';
GRANT SELECT, TRIGGER, SHOW VIEW, LOCK TABLES ON ugg.* TO 'ugg_backup'@'localhost';
```

## 3. Setup

Run as root from `/srv/ugg`:

```sh
install -d -o www-data -g www-data -m 700 /srv/ugg-backups
php web/cli/backup.php --new-key=/etc/ugg-backup.key
chown root:www-data /etc/ugg-backup.key && chmod 640 /etc/ugg-backup.key
php web/cli/install.php --web-group=www-data
UGG_MIGRATE_USER=ugg_migrate UGG_MIGRATE_PASSWORD='...' php web/cli/migrate.php
php web/cli/create-admin.php
```

Setup writes `.env` outside the web folder and refuses to run again. Keep a copy of `APP_KEY` away from the server and its backups: without it the audit history cannot be checked. In `.env`, set `BACKUP_DIR`, `BACKUP_KEY_FILE`, `BACKUP_DB_USER` and `BACKUP_DB_PASSWORD`. Copy the backup key off the server too: without it no backup can be opened.

`create-admin.php --roles=secretary` also gives the first administrator another role.

## 4. Web server

Copy `deploy/apache-vhost.conf` to `/etc/apache2/sites-available/ugg.conf`, set the name, paths and certificate, then `a2ensite ugg` and reload Apache. Copy `deploy/php-ugg.ini` to `/etc/php/8.3/fpm/conf.d/90-ugg.ini` and restart PHP-FPM; without it uploads over 2 MB fail. Production refuses plain HTTP.

Copy `deploy/ugg.cron` to `/etc/cron.d/ugg`. It reads documents every minute, makes a backup every night and checks the audit history every week.

Behind a reverse proxy, list its address in `TRUSTED_PROXIES` and enable Apache's `mod_remoteip`. Otherwise everyone shares one address and one sign-in limit.

## 5. Check

- `/.env` must return 403 and `/app/bootstrap.php` 404.
- Make a backup and restore it (see `backup-restore.md`).
- Settings, System status should then show no warning.
- Under Bank and accounts, All accounts, add the suggested accounts. They are drafts until the Chairman approves them.

## Upgrades

1. Make a backup: `php web/cli/backup.php` as `www-data`. From version 0.1.0, which has none, use `mysqldump --single-transaction --triggers ugg` and copy `.env` and `web/storage`.
2. Replace the code, keeping `.env` and `web/storage`. Run `composer install --no-dev --optimize-autoloader`. From 0.1.0, also install the new system packages (section 1), the PHP and cron files, and add the new settings shown in `.env.example`.
3. Run `migrate.php --status`, then `migrate.php --backup-done`.

MySQL cannot undo table changes. If a migration stops part-way, the system refuses to continue: restore the backup and the previous code.

## Local development

```sh
php web/cli/install.php --env=development
php web/cli/migrate.php
php web/cli/demo-data.php --password='a practice password'   # invented people and records
php -d upload_max_filesize=21M -d post_max_size=105M -S localhost:8080 -t web/public
```
