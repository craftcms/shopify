DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=craft_test
DB_USERNAME=root
DB_PASSWORD=

# Optional: credentials for the live tests (`vendor/bin/pest --group=live`), which read from a real store instead of
# faked responses. They're skipped unless the first four are set, as in CI. Use a development store, not a production
# one. The access token must come from an app that has completed the plugin's OAuth flow. To run them on SQLite, put
# only these lines in tests/.env.
# SHOPIFY_LIVE_HOST_NAME=your-dev-store.myshopify.com
# SHOPIFY_LIVE_CLIENT_ID=
# SHOPIFY_LIVE_CLIENT_SECRET=
# SHOPIFY_LIVE_ACCESS_TOKEN=
# Optional: an API version other than the plugin's default, such as the next one Shopify has announced.
# SHOPIFY_LIVE_API_VERSION=
