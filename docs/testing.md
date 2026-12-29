# Testing

Tests erase their databases, so they only accept names ending in `_test`. All people in them are invented.

## Website and API

```sql
GRANT ALL ON `ugg\_%\_test`.* TO 'ugg_migrate'@'localhost';
```

```sh
composer install
UGG_TEST_DB_PASSWORD='...' sh web/tests/run.sh
```

Each file gets its own database and several run at once, about half a minute in all. One file: `UGG_TEST_DB=ugg_financetest_test UGG_TEST_DB_PASSWORD='...' vendor/bin/phpunit web/tests/Integration/FinanceTest.php`. They need Tesseract, Poppler and `mysqldump`.

## Android app

```sh
cd mobile && flutter analyze && flutter test
```

The live test opens the real screens against a server filled by `demo-data.php`:

```sh
flutter test test_live --update-goldens --dart-define=LIVE_URL=http://127.0.0.1:8080 \
  --dart-define=LIVE_PASSWORD='the demo password' --dart-define=FONTS=$FLUTTER/bin/cache/artifacts/material_fonts
```

It leaves pictures of the screens in `test_live/shots`. The camera, file picker and Keystore need a real phone.

The requirements of Section 15 and their tests are listed in [roadmap.md](roadmap.md).
