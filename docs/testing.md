# Testing

Tests erase their databases, so they only accept names ending in `_test`. All people in them are fictional.

```sh
composer install
# create ugg_unit_test, ugg_integration_test and ugg_http_test, and grant ALL on them to ugg_migrate
UGG_TEST_DB_PASSWORD='...' composer test
```

The three suites run side by side. For one test: `UGG_TEST_DB=ugg_http_test vendor/bin/phpunit --filter testApiContract`.

| Section 15 requirement | Covered in Phase 1 by |
|---|---|
| Login and permissions | `WebTest::testPagePermissions`, `AccountsTest::testEveryFunctionRefusesAMember` |
| Concurrency | `testStaleEditIsRefused`, `testParallelGuessesAndEditsStaySafe` |
| Audit trail persists | `SecurityTest::testAuditHistoryCannotBeChangedAndTamperingShows` |

The other rows of Section 15 belong to later phases.

Also done by hand on 29 December 2026: a clean install on Apache, PHP-FPM and MySQL over HTTPS with a self-signed certificate, and a run through the pages in Chrome at 1200 and 360 pixels wide. Not done: other browsers, a screen reader, a public server.
