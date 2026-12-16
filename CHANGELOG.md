# Release Notes for Shopify

## Unreleased

- The plugin now requests expiring access tokens, which Shopify requires for apps created on or after December 1, 2026, and refreshes them automatically. ([#279](https://github.com/craftcms/shopify/issues/279))
- Existing non-expiring access tokens keep working. They can be upgraded from **Shopify** → **Settings** or with the new `shopify/token/upgrade` command. Shopify invalidates the old token during the upgrade, so any other environment using it stops syncing. See [Expiring Access Tokens](https://github.com/craftcms/shopify#expiring-access-tokens-85) for details.
- An access token can now only be used and refreshed by the app and environment that authorized it. Each environment should have its own app in the Dev Dashboard.
- New and upgraded access tokens are stored in the database, instead of the `SHOPIFY_API_ACCESS_TOKEN` environment variable.
- The control panel now shows an alert when the access token is rejected by Shopify or belongs to another environment.
- Added the `shopify/token/refresh` and `shopify/token/upgrade` commands.
- Added `craft\shopify\jobs\RefreshAccessToken`.
- Added `craft\shopify\records\AccessToken::isExpiring()`.
- Added `craft\shopify\services\Api::canClaimAccessToken()`.
- Added `craft\shopify\services\Api::claimAccessToken()`.
- Added `craft\shopify\services\Api::getAccessTokenProblem()`.
- Added `craft\shopify\services\Api::getAccessTokenRecord()`.
- Added `craft\shopify\services\Api::getEnvironmentSiteUrl()`.
- Added `craft\shopify\services\Api::hasNonExpiringAccessToken()`.
- Added `craft\shopify\services\Api::isAccessTokenFromAnotherSite()`.
- Added `craft\shopify\services\Api::isAccessTokenStale()`.
- Added `craft\shopify\services\Api::refreshAccessToken()`.
- Added `craft\shopify\services\Api::upgradeAccessToken()`.
- Fixed a bug where products that were draft or archived in Shopify showed as Live. ([#274](https://github.com/craftcms/shopify/pull/274))
- Fixed a bug where the “Shopify Status” condition rule didn’t match products correctly. ([#274](https://github.com/craftcms/shopify/pull/274))
- Fixed a bug where the `shopifyStatus` product query param was case-sensitive on PostgreSQL. ([#274](https://github.com/craftcms/shopify/pull/274))

## 8.4.0 - 2026-11-30

- Added translations for every language Craft ships with. ([#248](https://github.com/craftcms/shopify/pull/248))
- Bulk operation processing jobs are now retried up to three times. ([#242](https://github.com/craftcms/shopify/issues/242))
- Added `craft\shopify\jobs\ProcessBulkOperationData::MAX_ATTEMPTS`.
- Added `craft\shopify\services\BulkOperations::failProcessingBulkOperation()`.
- Fixed a bug where some control panel strings couldn’t be translated. ([#248](https://github.com/craftcms/shopify/pull/248))
- Fixed a bug where a failed bulk operation processing job blocked the sync queue for 24 hours. ([#242](https://github.com/craftcms/shopify/issues/242))
- Fixed a bug where a finished bulk operation could block the sync queue for 24 hours. ([#242](https://github.com/craftcms/shopify/issues/242))

## 8.3.1 - 2026-11-17

- Fixed a bug where bulk operations could fail if the temp directory didn’t exist. ([#243](https://github.com/craftcms/shopify/issues/243))

## 8.3.0 - 2026-11-03

- Added `craft\shopify\services\BulkOperations::deleteQueuedBulkOperationsByShopifyGid()`.
- Improved bulk operation queuing for products.
- Fixed a bug where a bulk operation that matched no objects could block the sync queue. ([#238](https://github.com/craftcms/shopify/issues/238))

## 8.2.1 - 2026-10-19

- Added `craft\shopify\records\ShopifyData::$position`.
- Fixed a bug where product images, variants, and metafields were synced in reverse order. ([#161](https://github.com/craftcms/shopify/issues/161))

## 8.2.0 - 2026-10-08

- Improved the memory usage of bulk operation processing.
- Added `craft\shopify\api\BulkDataBatcher::$reverse`.
- Added `craft\shopify\api\BulkDataBatcher::$reversePosition`.
- Added `craft\shopify\api\BulkDataBatcher::getReversePositionAfter()`.
- Added `craft\shopify\jobs\ProcessBulkOperationData::$dataFilePosition`.
- Fixed a bug where products were saved before their metafields, variants, and images were synced. ([#230](https://github.com/craftcms/shopify/issues/230))
- Fixed a bug where the last item of a bulk operation could be skipped, and another item processed twice, when processing was split into multiple batches.

## 8.1.0 - 2026-09-09

- Fixed a bug where a flood of product/inventory webhooks could deadlock the bulk operation queue. ([#224](https://github.com/craftcms/shopify/issues/224))
- Bulk operations stuck in a non-terminal state for more than 24 hours are now marked as failed.
- Added `craft\shopify\enums\BulkOperationStatus::Failed`.
- Added `craft\shopify\services\BulkOperations::MUTEX_NAME`.

## 8.0.0 - 2026-08-25

> [!IMPORTANT]
> Ensure the Craft queue is empty before upgrading. Any pending sync jobs will be unable to update their status after the migration runs.
>
> If you change the **Additional Features** or **Custom Scopes** settings after the app is already authorized, you must update the scopes in your Shopify app configuration and then re-authorize the app.

This is primarily a maintenance release, focusing on Shopify API compatibility, authorization, and overall consistency.

Developers should review their templates and extensions for potentially breaking changes to products’ and variants’ `shopifyId` property.
See [Upgrading](https://github.com/craftcms/shopify/blob/8.x/README.md#upgrading) for details.

### Store Management

- Added support for syncing product translations from Shopify. ([#215](https://github.com/craftcms/shopify/issues/215))
- It’s now possible to view the required API scopes in the plugin settings.
- It’s now possible to extend the API scopes with opt-in additional features and custom scopes.
- Added support for Shopify API versions `2026-04` and `2026-07`.
- Product inventory is now synced when Shopify sends `inventory_items/update` webhooks.

### Extensibility

- Added `craft\shopify\auth\OAuthFlow`.
- Added `craft\shopify\clients\GraphqlClient`.
- Added `craft\shopify\controllers\SettingsController::actionGetScopes()`.
- Added `craft\shopify\enums\ApiVersion`.
- Added `craft\shopify\enums\WebhookTopics`.
- Added `craft\shopify\exceptions\InvalidOAuthException`.
- Added `craft\shopify\exceptions\ShopifyApiCommunicationException`.
- Added `craft\shopify\exceptions\ShopifyApiException`.
- Added `craft\shopify\helpers\Metafield`.
- Added `craft\shopify\helpers\ShopifyHelper`.
- Added `craft\shopify\models\Settings::REQUIRED_SCOPES`.
- Added `craft\shopify\models\Settings::getAdditionalFeatures()`.
- Added `craft\shopify\models\Settings::getAdditionalFeaturesOptions()`.
- Added `craft\shopify\models\Settings::getCustomScopes()`.
- Added `craft\shopify\models\Settings::getScopes()`.
- Added `craft\shopify\models\Settings::setAdditionalFeatures()`.
- Added `craft\shopify\models\Settings::setCustomScopes()`.
- Added `craft\shopify\models\Variant::$shopifyGid`.
- Added `craft\shopify\services\Api::connect()`.
- Added `craft\shopify\services\Api::getShopLocalesGql()`.
- Added `craft\shopify\services\Api::getWebhookTopics()`.
- Added `craft\shopify\services\BulkOperations::getBulkOperationByShopifyGid()`.
- Added `craft\shopify\services\Products::deleteProductByShopifyGid()`.
- Added `craft\shopify\services\Products::deleteShopifyDataByShopifyGid()`.
- Added `craft\shopify\services\Products::syncProductByShopifyGid()`.
- Added `craft\shopify\webhooks\WebhookRegistry`.
- `craft\shopify\elements\Product::setMetafields()` and `craft\shopify\models\Variant::setMetafields()` now require a list-shaped array of `{key, value}` objects (or a JSON-encoded string of the same), and throw `\InvalidArgumentException` for anything else. Previously, an associative `key => value` map was also accepted without validation.
- `craft\shopify\handlers\Webhook::handle()` no longer implements `Shopify\Webhooks\Handler`, and its `$topic` argument is now a `craft\shopify\enums\WebhookTopics` enum instead of a string.
- `craft\shopify\models\Variant::$shopifyId` now holds the numeric Shopify ID. The full GID is now available via `$shopifyGid`.
- `craft\shopify\records\ShopifyData::$shopifyId` is now a generated (read-only) column containing the numeric Shopify ID. The full GID is now available via `$shopifyGid`.
- `craft\shopify\services\Api::getGqlClient()` now returns a `craft\shopify\clients\GraphqlClient` instance instead of `Shopify\Clients\Graphql`.
- API and webhook errors are now thrown as `craft\shopify\exceptions\ShopifyApiException` and `craft\shopify\exceptions\InvalidOAuthException`, rather than the `Shopify\Exception\*` classes from the (now-removed) `shopify/shopify-api` package.
- Renamed `craft\shopify\jobs\ProcessBulkOperationData::$bulkOperationShopifyId` to `$bulkOperationShopifyGid`.
- Renamed `craft\shopify\models\BulkOperation::$shopifyId` to `$shopifyGid`.
- Deprecated `craft\shopify\services\BulkOperations::getBulkOperationByShopifyId()`. Use `getBulkOperationByShopifyGid()` instead.
- Deprecated `craft\shopify\services\Products::deleteProductByShopifyId()`. Use `deleteProductByShopifyGid()` instead.
- Deprecated `craft\shopify\services\Products::deleteShopifyDataByShopifyId()`. Use `deleteShopifyDataByShopifyGid()` instead.
- Deprecated `craft\shopify\services\Products::syncProductByShopifyId()`. Use `syncProductByShopifyGid()` instead.
- Removed `craft\shopify\console\controllers\SyncController::$throttle`.
- Removed `craft\shopify\models\Settings::getApiKey()`. Use `getClientId()` instead.
- Removed `craft\shopify\models\Settings::getApiSecretKey()`. Use `getClientSecret()` instead.
- Removed `craft\shopify\models\Settings::setApiKey()`. Use `setClientId()` instead.
- Removed `craft\shopify\models\Settings::setApiSecretKey()`. Use `setClientSecret()` instead.
- Removed `craft\shopify\services\Api::WEBHOOK_TOPICS`. Use `getWebhookTopics()` instead.
- Removed `craft\shopify\services\Api::getSession()`. Use `connect()` instead.
- Removed `craft\shopify\services\Api::initializeContext()`.

### System

- Shopify for Craft now requires Craft CMS 5.10.7 or later. Craft 4 is no longer supported.
- The `shopify_data` table’s `shopifyId` column has been renamed to `shopifyGid`. A new `shopifyId` generated column has been added, set to the numeric ID at the end of the GID.
- The `shopify_bulkoperations` table’s `shopifyId` column has been renamed to `shopifyGid`.
- Removed the `shopify/shopify-api` Composer dependency.
- Fixed a bug where validation errors for the “Context Pricing Countries” setting weren’t displaying correctly.
- Fixed a bug where `inventory_levels/update` webhooks weren’t triggering a product sync.

## 7.5.0 - 2026-11-30

- Bulk operation processing jobs are now retried up to three times. ([#242](https://github.com/craftcms/shopify/issues/242))
- Added `craft\shopify\jobs\ProcessBulkOperationData::MAX_ATTEMPTS`.
- Added `craft\shopify\services\BulkOperations::failProcessingBulkOperation()`.
- Fixed a bug where a failed bulk operation processing job blocked the sync queue for 24 hours. ([#242](https://github.com/craftcms/shopify/issues/242))
- Fixed a bug where a finished bulk operation could block the sync queue for 24 hours. ([#242](https://github.com/craftcms/shopify/issues/242))

## 7.4.1 - 2026-11-17

- Fixed a bug where bulk operations could fail if the temp directory didn’t exist. ([#243](https://github.com/craftcms/shopify/issues/243))

## 7.4.0 - 2026-11-03

- Added `craft\shopify\services\BulkOperations::deleteQueuedBulkOperationsByShopifyGid()`.
- Improved bulk operation queuing for products.
- Fixed a bug where a bulk operation that matched no objects could block the sync queue. ([#238](https://github.com/craftcms/shopify/issues/238))

## 7.3.1 - 2026-10-19

- Added `craft\shopify\records\ShopifyData::$position`.
- Fixed a bug where product images, variants, and metafields were synced in reverse order. ([#161](https://github.com/craftcms/shopify/issues/161))

## 7.3.0 - 2026-10-08

- Improved the memory usage of bulk operation processing.
- Added `craft\shopify\api\BulkDataBatcher::$reverse`.
- Added `craft\shopify\api\BulkDataBatcher::$reversePosition`.
- Added `craft\shopify\api\BulkDataBatcher::getReversePositionAfter()`.
- Added `craft\shopify\jobs\ProcessBulkOperationData::$dataFilePosition`.
- Fixed a bug where products were saved before their metafields, variants, and images were synced. ([#230](https://github.com/craftcms/shopify/issues/230))
- Fixed a bug where the last item of a bulk operation could be skipped, and another item processed twice, when processing was split into multiple batches.

## 7.2.0 - 2026-09-09

- Fixed a bug where a flood of product/inventory webhooks could deadlock the bulk operation queue. ([#224](https://github.com/craftcms/shopify/issues/224))
- Bulk operations stuck in a non-terminal state for more than 24 hours are now marked as failed.
- Added `craft\shopify\enums\BulkOperationStatus::Failed`.
- Added `craft\shopify\services\BulkOperations::MUTEX_NAME`.

## 7.1.4 - 2026-08-17

- It is now possible to view plugin settings as an admin on environments that do not allow admin changes.
- Fixed a bug where CSRF validation wasn’t being enforced for the settings, product sync, and sync-deletion actions.
- Fixed a bug where Shopify product element permissions weren’t being enforced.

## 7.1.3 - 2026-06-18

- Fixed a bug where product titles weren't syncing correctly across sites. ([#198](https://github.com/craftcms/shopify/issues/198), [#201](https://github.com/craftcms/shopify/issues/201))
- Fixed a PHP error that could occur when running Craft 4. ([#218](https://github.com/craftcms/shopify/issues/218))

## 7.1.2 - 2026-06-03

- Fixed a PHP error that occurred when editing settings in Craft 4. ([#216](https://github.com/craftcms/shopify/issues/216))

## 7.1.1 - 2026-05-12

- `shopifyId` and `shopifyGid` fields are now available when querying product variants via GraphQL. ([#211](https://github.com/craftcms/shopify/issues/211))

## 7.1.0 - 2026-04-08

- Added support for querying for products via GraphQL. ([#49](https://github.com/craftcms/shopify/discussions/49), [#203](https://github.com/craftcms/shopify/issues/203), [#206](https://github.com/craftcms/shopify/pull/206))
- Added the `totalInventory` product query param.
- Added `craft\shopify\elements\Product::$totalInventory`.
- Added `craft\shopify\elements\db\ProductQuery::$totalInventory`.
- Added `craft\shopify\elements\db\ProductQuery::totalInventory()`.
- Added `craft\shopify\gql\arguments\elements\Product`.
- Added `craft\shopify\gql\interfaces\elements\Product`.
- Added `craft\shopify\gql\types\Image`.
- Added `craft\shopify\gql\types\Metafield`.
- Added `craft\shopify\gql\types\Option`.
- Added `craft\shopify\gql\types\Variant`.
- Added `craft\shopify\gql\types\elements\Product`.

## 7.0.2 - 2026-03-24

- Fixed a PHP error that could occur when authorizing the Shopify app. ([#204](https://github.com/craftcms/shopify/issues/204))

## 7.0.1 - 2026-03-20

- Fixed a PHP error that could occur when retrieving products. ([#202](https://github.com/craftcms/shopify/issues/202))

## 7.0.0 - 2026-03-19

> [!IMPORTANT]
> Shopify for Craft 7.x uses a new app-based authorization system.
> Follow the [upgrade instructions](https://github.com/craftcms/shopify/blob/7.x/README.md#upgrading) to get new credentials.

- Shopify for Craft now requires version `2026-01` of Shopify’s GraphQL Admin API.
- Shopify for Craft now requires Shopify PHP SDK 6.0 or later.
- Added support for setting the base webhook and auth URL using the `SHOPIFY_PUBLIC_DEV_URL` environment variable. ([#185](https://github.com/craftcms/shopify/issues/185))
- Product conditions can now have a “Template Suffix” rule.
- Added the “Shopify Sync” permission.
- Added the `templateSuffix` product query param.
- Added `craft\shopify\collections\VariantCollection`.
- Added `craft\shopify\console\controllers\ApiController`.
- Added `craft\shopify\controllers\AuthController`.
- Added `craft\shopify\db\Table::ACCESS_TOKENS`.
- Added `craft\shopify\elements\conditions\products\TemplateSuffixConditionRule`.
- Added `craft\shopify\elements\db\ProductQuery::$templateSuffix`.
- Added `craft\shopify\elements\db\ProductQuery::templateSuffix()`.
- Added `craft\shopify\events\DefineGqlFieldsEvent`.
- Added `craft\shopify\events\DefineGqlQueryArgumentsEvent`.
- Added `craft\shopify\fieldlayoutelements\MediaField`.
- Added `craft\shopify\fieldlayoutelements\MetafieldsField`.
- Added `craft\shopify\fieldlayoutelements\OptionsField`.
- Added `craft\shopify\fieldlayoutelements\VariantsField`.
- Added `craft\shopify\models\Settings::getAuthUrl()`.
- Added `craft\shopify\models\Settings::getClientId()`.
- Added `craft\shopify\models\Settings::getClientSecret()`.
- Added `craft\shopify\models\Settings::setClientId()`.
- Added `craft\shopify\models\Settings::setClientSecret()`.
- Added `craft\shopify\models\Variant`.
- Added `craft\shopify\records\AccessToken`.
- Added `craft\shopify\services\Api::API_ACCESS_TOKEN_ENV_VAR`.
- Added `craft\shopify\services\Api::EVENT_DEFINE_GQL_QUERY_ARGUMENTS`.
- Added `craft\shopify\services\Api::EVENT_DEFINE_PRODUCT_GQL_FIELDS`.
- Added `craft\shopify\services\Api::getAccessToken()`.
- Added `craft\shopify\services\Api::initializeContext()`.
- `craft\shopify\elements\Product::getCheapeastVariant()` now returns a `craft\shopify\models\Variant` object.
- `craft\shopify\elements\Product::getDefaultVariant()` now returns a `craft\shopify\models\Variant` object.
- `craft\shopify\elements\Product::getVariants()` now returns a collection.
- Deprecated the `--throttle` option for `shopify/sync` commands.
- Deprecated `craft\shopify\models\Settings::getApiKey()`. `getClientId()` should be used instead.
- Deprecated `craft\shopify\models\Settings::getApiSecretKey()`. `getClientSecret()` should be used instead.
- Deprecated `craft\shopify\models\Settings::setApiKey()`. `setClientId()` should be used instead.
- Deprecated `craft\shopify\models\Settings::setApiSecretKey()`. `setClientSecret()` should be used instead.
- Removed the `publishedOnCurrentPublication` product query param.
- Removed `craft\shopify\controllers\ProductsController::actionRenderCardHtml()`.
- Removed `craft\shopify\elements\Product::$publishedOnCurrentPublication`.
- Removed `craft\shopify\elements\Product::getBodyHtml()`.
- Removed `craft\shopify\elements\Product::setBodyHtml()`.
- Removed `craft\shopify\elements\db\ProductQuery::$publishedOnCurrentPublication`.
- Removed `craft\shopify\elements\db\ProductQuery::publishedOnCurrentPublication()`.
- Removed `craft\shopify\handlers\Product`.
- Removed `craft\shopify\helpers\Metafields`.
- Removed `craft\shopify\models\Settings::$syncProductMetafields`.
- Removed `craft\shopify\models\Settings::$syncVariantMetafields`.
- Removed `craft\shopify\services\Products::syncAllProducts()`.
- Fixed a bug where product slugs weren’t syncing correctly.

## 6.1.3 - 2026-01-19

- Fixed a PHP error that could occur when contextual pricing countries aren’t set. ([#191](https://github.com/craftcms/shopify/issues/191))

## 6.1.2 - 2025-12-08

- Fixed a bug where syncing queue jobs could run indefinitely. ([#189](https://github.com/craftcms/shopify/issues/189))
- Fixed a bug where syncing products could fail if the sync file had downloaded incorrectly.

## 6.1.1 - 2025-11-06

- Fixed a bug where file storage could be maxed out when using multiple queue workers.
- Fixed a bug where contextual pricing countries weren’t being force to be capitalized.

## 6.1.0 - 2025-10-24

- Shopify for Craft now supports version `2025-07` of Shopify’s GraphQL Admin API.
- Fixed a PHP error that could occur with missing environment variables. ([#178](https://github.com/craftcms/shopify/issues/178))

## 6.0.5 - 2025-09-09

- Fixed a bug where Shopify data could be overwritten when syncing products. ([#177](https://github.com/craftcms/shopify/issues/177))

## 6.0.4.1 - 2025-08-08

- Fixed a PHP error that could occur when upgrading. ([#176](https://github.com/craftcms/shopify/issues/176))

## 6.0.4 - 2025-08-08

- Fixed a PHP error that occurred when setting the Shopify host name to a non `myshopify` domain. ([#168](https://github.com/craftcms/shopify/issues/168))
- Fixed a PHP error that occurred when creating product drafts. ([#176](https://github.com/craftcms/shopify/issues/176))

## 6.0.3 - 2025-05-27

- Fixed a SQL error that occurred when syncing products on MariaDB. ([#166](https://github.com/craftcms/shopify/issues/166))
- Fixed a SQL error that could occur when upgrading.

## 6.0.2 - 2025-05-19

- Fixed a bug where image sort order wasn’t being respected when syncing products. ([#161](https://github.com/craftcms/shopify/issues/161))

## 6.0.1 - 2025-04-29

- Fixed a PHP error that could occur when viewing Shopify utilities. ([#156](https://github.com/craftcms/shopify/issues/156))
- Fixed a bug where `image` was missing from Shopify variant data.

## 6.0.0 - 2025-04-17

> [!IMPORTANT]
> After updating, go to **Shopify** → **Webhooks** and create the missing webhooks.

- Shopify for Craft now uses the [GraphQL Admin API](https://shopify.dev/docs/api/admin-graphql) to interact with Shopify.
- Shopify now requires Craft CMS 4.15.0+ or 5.0.0+.
- Data syncing is now done via the queue.
- Added the `shopify/data/reset` command.
- Added `craft\shopify\Plugin::getBulkOperation()`.
- Added `craft\shopify\api\BulkDataBatcher`.
- Added `craft\shopify\console\controllers\DataController`.
- Added `craft\shopify\controllers\Sync`.
- Added `craft\shopify\db\ProductQuery::$publishedOnCurrentPublication`.
- Added `craft\shopify\db\ProductQuery::$shopifyGid`.
- Added `craft\shopify\db\ProductQuery::$withAll`.
- Added `craft\shopify\db\ProductQuery::$withImages`.
- Added `craft\shopify\db\ProductQuery::$withMetafields`.
- Added `craft\shopify\db\ProductQuery::$withVariants`.
- Added `craft\shopify\db\ProductQuery::publishedOnCurrentPublication()`.
- Added `craft\shopify\db\ProductQuery::shopifyGid()`.
- Added `craft\shopify\db\ProductQuery::withAll()`.
- Added `craft\shopify\db\ProductQuery::withImages()`.
- Added `craft\shopify\db\ProductQuery::withMetafields()`.
- Added `craft\shopify\db\ProductQuery::withVariants()`.
- Added `craft\shopify\db\Table::DATA`.
- Added `craft\shopify\elements\Product::$publishedOnCurrentPublication`.
- Added `craft\shopify\elements\Product::$shopifyGid`.
- Added `craft\shopify\elements\Product::getData()`.
- Added `craft\shopify\elements\Product::getDescriptionHtml()`.
- Added `craft\shopify\elements\Product::setData()`.
- Added `craft\shopify\elements\Product::setDescriptionHtml()`.
- Added `craft\shopify\helpers\Product::shopifyPublishedHtml()`.
- Added `craft\shopify\helpers\Product::shopifyStatusHtml()`.
- Added `craft\shopify\jobs\ProcessBulkOperationData`.
- Added `craft\shopify\models\BulkOperation`.
- Added `craft\shopify\records\BulkOperation`.
- Added `craft\shopify\records\ShopifyData`.
- Added `craft\shopify\services\Api::WEBHOOK_TOPICS`.
- Added `craft\shopify\services\Api::createQuery()`.
- Added `craft\shopify\services\Api::deleteWebhookById()`.
- Added `craft\shopify\services\Api::getGqlClient()`.
- Added `craft\shopify\services\Api::getProductGql()`.
- Added `craft\shopify\services\Api::getShop()`.
- Added `craft\shopify\services\Api::getShopGql()`.
- Added `craft\shopify\services\Api::getShopifyDataByType()`.
- Added `craft\shopify\services\Api::getWebhooks()`.
- Added `craft\shopify\services\Api::query()`.
- Added `craft\shopify\services\BulkOperations`.
- Added `craft\shopify\services\Products::deleteShopifyDataByShopifyId()`.
- Added `craft\shopify\services\Products::eagerLoadImagesForProducts()`.
- Added `craft\shopify\services\Products::eagerLoadMetafieldsForProducts()`.
- Added `craft\shopify\services\Products::eagerLoadVariantsForProducts()`.
- Added `craft\shopify\services\Products::normalizeShopifyGid()`.
- `craft\shopify\events\ShopifyProductSyncEvent::$source` now has a type of `array`.
- `craft\shopify\services\Products::createOrUpdateProduct()` no longer has `$metafields` and `$variants` arguments.
- `craft\shopify\services\Products::createOrUpdateProduct()`’s `$product` argument now has a type of `array`.
- Renamed `craft\shopify\handlers\Product` to `Webhook`.
- Deprecated `craft\shopify\elements\Product::getBodyHtml()`. `getDescriptionHtml()` should be used instead.
- Deprecated `craft\shopify\elements\Product::getShopifyStatusHtml()`.  `craft\shopify\helpers\Product::shopifyStatusHtml()` should be used instead.
- Deprecated `craft\shopify\elements\Product::setBodyHtml()`. `setDescriptionHtml()` should be used instead.
- Deprecated `craft\shopify\helpers\Metafields`.
- Deprecated `craft\shopify\models\Settings::$syncProductMetafields`. Metafields are _always_ included when synchronizing product data.
- Deprecated `craft\shopify\models\Settings::$syncVariantMetafields`. Metafields are _always_ included when synchronizing variant data.
- Deprecated `craft\shopify\services\Api::get()`. `query()` should be used instead.
- Deprecated `craft\shopify\services\Api::getAll()`. `query()` should be used instead.
- Deprecated `craft\shopify\services\Api::getAllProducts()`.
- Deprecated `craft\shopify\services\Api::getClient()`. `getGqlClient()` should be used instead.
- Deprecated `craft\shopify\services\Api::getMetafieldsByIdAndOwnerResource()`.
- Deprecated `craft\shopify\services\Api::getMetafieldsByProductId()`.
- Deprecated `craft\shopify\services\Api::getMetafieldsByVariantId()`.
- Deprecated `craft\shopify\services\Api::getProductByShopifyId()`.
- Deprecated `craft\shopify\services\Api::getProductIdByInventoryItemId()`.
- Deprecated `craft\shopify\services\Api::getVariantsByProductId()`.
- Removed `craft\shopify\db\Table::PRODUCTDATA`.
- Removed `craft\shopify\elements\Product::$publishedScope`.
- Removed `craft\shopify\elements\db\ProductQuery::$publishedScope`.
- Removed `craft\shopify\elements\db\ProductQuery::publishedScope()`.
- Removed `craft\shopify\jobs\UpdateProductMetadata`.
- Removed `craft\shopify\records\ProductData`.
- Removed `craft\shopify\services\Api::SHOPIFY_API_VERSION`.
- Removed `craft\shopify\services\Products::$sleepSeconds`.
- Removed `craft\shopify\services\Products::$throttle`.

## 5.4.1 - 2025-02-12

- Fixed a PHP error that could occur when updating. ([#133](https://github.com/craftcms/shopify/issues/133))

## 5.4.0 - 2025-02-06

- It is now possible to associate Shopify products with elements imported in Feed Me. ([#116](https://github.com/craftcms/shopify/issues/116))
- Added `craft\shopify\feedme\fields\Products`.

## 5.3.1 - 2025-01-28

- Fixed a PHP error that could occur when trying to create webhooks. ([#129](https://github.com/craftcms/shopify/issues/129))

## 5.3.0 - 2024-12-20

- Shopify now requires Craft CMS 4.3.0+ or 5.0.0+.
- Added the “API Version” setting. ([#128](https://github.com/craftcms/shopify/issues/128), [#121](https://github.com/craftcms/shopify/issues/121))
- Added support for selecting products in Link fields. (Craft 5 only.)
- Product syncing now uses presentment prices by default. ([#122](https://github.com/craftcms/shopify/issues/122))
- Added `craft\shopify\linktypes\Product`.
- Added `craft\shopify\models\Settings::getApiVersion()`.
- Added `craft\shopify\models\Settings::setApiVersion()`.
- Added `craft\shopify\services\Api::getMetaFieldClass()`.
- Added `craft\shopify\services\Api::getProductClass()`.
- Added `craft\shopify\services\Api::getSupportedApiVersions()`.
- Added `craft\shopify\services\Api::getVariantClass()`.
- Deprecated `craft\shopify\services\Api::SHOPIFY_API_VERSION`.
- Fixed a bug where variant column data could be larger than a MySQL TEXT column.

## 5.2.0 - 2024-06-18

- `shopify/sync` commands now support a `--throttle` option.
- Fixed a bug where syncing Shopify variants would be limited to 50. ([#115](https://github.com/craftcms/shopify/issues/115))
- Added `craft\shopify\console\controllers\SyncController::$throttle`.
- Added `craft\shopify\services\Products::$throttle`.
- Added `craft\shopify\services\Products::$sleepSeconds`.

## 5.1.2 - 2024-04-24

- Fixed a bug where syncing meta fields would cause Shopify API rate limiting.
- Fixed a bug where variant meta fields weren’t being unpacked.

## 5.1.1 - 2024-04-15

- Fixed a PHP error that could occur when syncing products with emojis. ([#107](https://github.com/craftcms/shopify/issues/107))
- Fixed a PHP error that could occur when syncing products. ([#105](https://github.com/craftcms/shopify/issues/105))

## 5.1.0 - 2024-04-03

- Added support for syncing variant meta fields. ([#99](https://github.com/craftcms/shopify/issues/99))
- Added the `syncProductMetafields` and `syncVariantMetafields` config settings, which can be enabled to sync meta fields.
- Added `craft\shopify\models\Settings::$syncProductMetafields`.
- Added `craft\shopify\models\Settings::$syncVariantMetafields`.

## 5.0.0 - 2024-03-20

- Shopify now requires Craft CMS 5.0.0-beta.10 or later.

## 4.1.2 - 2024-04-15

- Fixed a PHP error that could occur when syncing products with emojis. ([#107](https://github.com/craftcms/shopify/issues/107))
- Fixed a PHP error that could occur when syncing products. ([#105](https://github.com/craftcms/shopify/issues/105))

## 4.1.1 - 2024-04-09

- Fixed a bug where syncing meta fields would cause Shopify API rate limiting.
- Fixed a bug where variant meta fields weren’t being unpacked.

## 4.1.0 - 2024-04-03

- Added support for syncing variant meta fields. ([#99](https://github.com/craftcms/shopify/issues/99))
- Added the `syncProductMetafields` and `syncVariantMetafields` config settings, which can be enabled to sync meta fields.
- Added `craft\shopify\models\Settings::$syncProductMetafields`.
- Added `craft\shopify\models\Settings::$syncVariantMetafields`.

## 4.0.0 - 2023-11-02

> [!IMPORTANT]
> After updating, visit your Shopify store and go to **Settings** → **Apps and sales channels** → **Develop apps** → [your app] → **Configuration**, and update the **Webhook version** setting to `2023-10`.

- Syncing meta fields is no longer performed via a queue job.
- Shopify products’ reference handle is now `shopifyproduct`. ([#77](https://github.com/craftcms/shopify/issues/77))
- Deprecated `craft\shopify\jobs\UpdateProductMetadata`.
- Removed `craft\shopify\events\ShopifyProductSyncEvent::$metafields`. `ShopifyProductSyncEvent::$element->getMetaFields()` can be used instead.
- shopify/shopify-api 5.2.0 or later is now required. ([#81](https://github.com/craftcms/shopify/issues/81), [#84](https://github.com/craftcms/shopify/issues/84))
- Fixed a bug where routes weren’t saving the chosen template.

## 3.2.0 - 2023-06-12

- Added support for syncing variant inventory levels. ([#61](https://github.com/craftcms/shopify/issues/61))
- Added `craft\shopify\elements\db\ProductQuery::publishedScope()`. ([#65](https://github.com/craftcms/shopify/issues/65))
- Fixed a PHP error that occurred when saving the plugin settings in headless mode. ([#68](https://github.com/craftcms/shopify/issues/68))
- Fixed a bug where changes to the product field layout in the project config weren’t applying correctly. ([#52](https://github.com/craftcms/shopify/issues/52))
- Fixed an error that occurred when installing the plugin on PostgreSQL. ([#58](https://github.com/craftcms/shopify/issues/58))

## 3.1.1 - 2023-01-20

- Fixed a SQL error that occurred when syncing products with several tags. ([#54](https://github.com/craftcms/shopify/issues/54))
- Product metadata is now synced via a queue job to avoid the Shopify API rate limiting.

## 3.1.0 - 2022-12-14

- Added the `resave/shopify-products` console command. ([#47](https://github.com/craftcms/shopify/issues/47))
- Products are now automatically re-saved when the “Product URI Format” setting is changed. ([#47](https://github.com/craftcms/shopify/issues/47))
- The product field layout is now stored in the project config.

## 3.0.1 - 2022-11-16

- Fixed a PHP error that occurred when saving invalid settings. ([#39](https://github.com/craftcms/shopify/pull/39), [#40](https://github.com/craftcms/shopify/pull/40))
- Added `craft\shopify\elements\Product::getCheapestVariant()`.
- Added `craft\shopify\elements\Product::getDefaultVariant()`.

## 3.0.0.1 - 2022-11-08

- Fixed a namespacing bug.

## 3.0.0 - 2022-11-08

- Initial release under new management. If you’re upgrading from Shopify Product Fetcher, see [Migrating from v2.x](https://github.com/craftcms/shopify#migrating-from-v2x).
