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

`ComponentsTest` checks the view components and `InterfaceTest` the menus of each role.

## Phone, tablet and desktop

**By program.** This opens the pages of five roles at 320, 390, 820, 1024 and 1440 px. It fails if anything passes the edge, an accessibility rule is broken, a page has an error, or the menus and the confirmation dialog do not work from the keyboard. It saves no records. Use a site filled by `demo-data.php`, never the real one:

```sh
npm install --no-save playwright axe-core && npx playwright install chromium
UGG_URL=http://localhost:8080 UGG_PASSWORD='the demo password' node web/tests/browser/check.cjs
```

**By hand.** In Chrome or Edge press F12, then Ctrl+Shift+M, and type the width. In Firefox press Ctrl+Shift+M.

| Width | What you should see |
|---|---|
| 390 (phone) | Menu at the bottom, tables as cards, filters behind a button, one column of fields |
| 320 (small phone) | The same, with nothing cut off |
| 820 (tablet) | Narrow column of icons with labels |
| 1440 (desktop) | Full menu with group headings |

At each width: sign in, open Overview, a list, one record, a form and a report. Nothing should scroll sideways. Then:

- **Keyboard:** use only Tab, Enter and Escape. The first Tab shows "Skip to content", and you always see where you are.
- **Larger text:** zoom to 200% on a desktop. The tablet or phone layout appears and all is still usable.
- **Less motion:** switch on "Reduce motion" in the device settings. Dialogs and menus appear at once.
- **Real devices:** also try one Android phone and one iPhone. The program uses Chromium only.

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
