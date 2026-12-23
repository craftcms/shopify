CRAFT_DB_DRIVER=pgsql
CRAFT_DB_SERVER=db
CRAFT_DB_PORT=5432
CRAFT_DB_DATABASE=test
CRAFT_DB_USER=db
CRAFT_DB_PASSWORD=db
CRAFT_DB_SCHEMA=public
CRAFT_DB_TABLE_PREFIX=

# Optional: credentials for the `live` group tests (see tests/Helpers/RequiresLiveApi.php), which
# call the real Shopify API. Point them at a Shopify Partner development store, not a production
# one. The live tests are skipped unless the host name, client ID and client secret are set, which
# is how CI skips them.
# SHOPIFY_LIVE_ACCESS_TOKEN is optional. Without it, the tests get a 24-hour token through Shopify's
# client credentials grant, which only works when the app and the dev store belong to the same
# Shopify organization in the Dev Dashboard. For a store outside your organization, set it to a
# token from an app that has completed the plugin's OAuth flow (see the README's "Connect to
# Shopify" section). Tokens from apps created on or after December 1, 2026 expire after an hour.
# SHOPIFY_LIVE_HOST_NAME=your-dev-store.myshopify.com
# SHOPIFY_LIVE_CLIENT_ID=
# SHOPIFY_LIVE_CLIENT_SECRET=
# SHOPIFY_LIVE_ACCESS_TOKEN=
# Optional: pins the live tests to a Shopify API version other than the plugin's default. Must be
# one of craft\shopify\enums\ApiVersion's values.
# SHOPIFY_LIVE_API_VERSION=
