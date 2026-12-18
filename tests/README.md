# Tests

The suite uses [Pest](https://pestphp.com). Tests in `Feature/` need a database; tests in `Unit/` boot Craft without installing it.

## Database

The tests need their own database. At the start of each run, they wipe it and install Craft and the plugin into it, and each test runs in a transaction that is rolled back afterwards. Never point the tests at a project's database.

1. Create the database. With DDEV:

   ```sh
   ddev mysql -uroot -proot -e 'CREATE DATABASE test; GRANT ALL ON test.* TO "db"@"%";'
   ```

2. Copy `tests/_craft/.env.example.mysql` (or `.env.example.pgsql`) to `tests/_craft/.env`, and update the credentials if yours differ.

The tests read their connection from the `CRAFT_DB_*` variables in `tests/_craft/.env`. They must use these names (not `DB_*`), so they overwrite the `CRAFT_DB_*` variables DDEV sets for the host project, which point at the project's database. The tests won't start if the file is missing or doesn't set `CRAFT_DB_DRIVER`, `CRAFT_DB_SERVER`, and `CRAFT_DB_DATABASE`.

## Running

```sh
composer test
```

To run part of the suite:

```sh
./vendor/bin/pest tests/Unit
./vendor/bin/pest --filter=BulkOperationsTest
```

## Live Shopify API tests

Tests in the `live` group call the real Shopify API instead of using fixtures. They’re skipped unless `SHOPIFY_LIVE_HOST_NAME`, `SHOPIFY_LIVE_CLIENT_ID`, and `SHOPIFY_LIVE_CLIENT_SECRET` are set in `tests/_craft/.env` (see the `.env.example.*` files), so CI skips them. To run only those:

```sh
./vendor/bin/pest --group=live
```
