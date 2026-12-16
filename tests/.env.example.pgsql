APP_ID=CraftCMS
SECURITY_KEY=UPzGqJJMCTM4n07jkqaFNaVoof6j_Xgo

DB_DRIVER=pgsql
DB_SERVER=127.0.0.1
DB_PORT=5432
DB_DATABASE=craft_test
DB_USER=root
DB_PASSWORD=
DB_SCHEMA="public"

# Set this to the `entryUrl` param in the `codeception.yml` file.
DEFAULT_SITE_URL="https://test.craftcms.test/index.php"
FROM_EMAIL_NAME="Craft CMS"
FROM_EMAIL_ADDRESS="info@craftcms.com"

# Optional: credentials for tests tagged `@group live` (see tests/_support/Helper/RequiresLiveApi.php),
# which exercise the real Shopify API instead of fixtures. Point these at a Shopify Partner
# development store, not a production one. If the host name, client ID, or secret is unset, live
# tests are skipped. This is how they're skipped in CI, which has no access to real credentials.
# SHOPIFY_LIVE_ACCESS_TOKEN is optional. Without it, the tests get a 24-hour token through Shopify's
# client credentials grant, which only works when the app and the dev store belong to the same
# Shopify organization in the Dev Dashboard. For a store outside your organization, set it to a
# token from an app that has completed the plugin's OAuth flow. Tokens from apps created on or
# after December 1, 2026 expire after an hour.
# SHOPIFY_LIVE_HOST_NAME=your-dev-store.myshopify.com
# SHOPIFY_LIVE_CLIENT_ID=
# SHOPIFY_LIVE_CLIENT_SECRET=
# SHOPIFY_LIVE_ACCESS_TOKEN=
# Optional: pins live tests to a specific Shopify API version instead of the plugin's default.
# Useful for checking the plugin against a version ahead of or behind the default, to catch
# API changes early. Must be one of craft\shopify\enums\ApiVersion's supported values.
# SHOPIFY_LIVE_API_VERSION=