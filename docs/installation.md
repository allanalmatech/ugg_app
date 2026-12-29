# Installation

Tested on Ubuntu 24.04 with Apache 2.4, PHP-FPM 8.3 and MySQL 8.0. Oracle stopped supporting MySQL 8.0 in April 2026; prefer 8.4 LTS on a new server. It has not been tested on 8.4 yet.

## 1. Packages

```sh
apt install apache2 php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-intl php8.3-zip mysql-server
a2enmod ssl proxy_fcgi setenvif headers
```

Put the code in `/srv/ugg`. The running system needs no Composer packages; Composer is only for tests.

## 2. Database

Two accounts are used. The everyday one cannot change tables or empty the audit history.

```sql
SET PERSIST log_bin_trust_function_creators = 1;  -- lets the migration create the audit triggers
CREATE DATABASE ugg CHARACTER SET utf8mb4;
CREATE USER 'ugg_app'@'localhost' IDENTIFIED BY 'a long random password';
GRANT SELECT, INSERT, UPDATE, DELETE ON ugg.* TO 'ugg_app'@'localhost';
CREATE USER 'ugg_migrate'@'localhost' IDENTIFIED BY 'another long random password';
GRANT ALL ON ugg.* TO 'ugg_migrate'@'localhost';
```

## 3. Setup

Run as root from `/srv/ugg`:

```sh
php web/cli/install.php --web-group=www-data
UGG_MIGRATE_USER=ugg_migrate UGG_MIGRATE_PASSWORD='...' php web/cli/migrate.php
php web/cli/create-admin.php
```

Setup writes `.env` outside the web folder and refuses to run again. Keep a copy of `APP_KEY` away from the server and its backups: without it the audit history cannot be checked. `create-admin.php --roles=secretary` also gives the first administrator another role.

## 4. Web server

Copy `deploy/apache-vhost.conf` to `/etc/apache2/sites-available/ugg.conf`, set the name, paths and certificate, then `a2ensite ugg` and reload Apache. Production refuses plain HTTP.

Behind a reverse proxy, list its address in `TRUSTED_PROXIES` and enable Apache's `mod_remoteip`. Otherwise everyone shares one address and one sign-in limit.

## 5. Check

- `/.env` must return 403 and `/app/bootstrap.php` 404.
- Settings, System status should show no warning except Backups.

## Upgrades

1. Back up by hand: `mysqldump --single-transaction --triggers ugg`, plus `.env` and `web/storage`.
2. Replace the code, keeping `.env` and `web/storage`.
3. Run `migrate.php --status`, then `migrate.php --backup-done`.

MySQL cannot undo table changes. If a migration stops part-way, the system refuses to continue: restore the backup and the previous code. The automated, encrypted backup and its restore test belong to Phase 8.

## Local development

```sh
php web/cli/install.php --env=development
php -S localhost:8080 -t web/public
```
