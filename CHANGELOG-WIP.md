# Release Notes for Shopify 9.0 (WIP)

> [!IMPORTANT]
> Shopify 9.0 requires Craft CMS 6 and PHP 8.5. See [UPGRADE.md](UPGRADE.md) for upgrade steps and breaking changes.

### System

- Shopify now requires Craft CMS 6.0 or later.
- Shopify now requires PHP 8.5 or later.
- Shopify now requires `craftcms/yii2-adapter`.
- Console commands are now Artisan commands, such as `php artisan shopify:sync:products`. The old command names still work as aliases.
- Shopify 9.0 can only be installed over Shopify 8.2.1 or later.
- Shopify must be re-authorized after the upgrade if Shopify 8 stored its access token in the database rather than in the `.env` file, because Craft 6 can’t decrypt it.
- Shopify’s config file is now `config/craft/shopify.php`.
- The product edit screen now shows the Shopify details in the sidebar’s metadata.
- Syncing products from Shopify no longer creates a revision of each product.
- Fixed a bug where garbage collection never deleted products that had been removed from Shopify.
- Fixed a SQL error when the product index was sorted by Variants or Shopify Edit. They’re no longer sort options.
- Fixed a bug where GraphQL queries returned `null` for products when the `gqlTypePrefix` config setting was set.
- The Variants, Options, Media and Meta fields elements on the product edit screen are now read-only Craft 6 tables. Media now lists each image with its alt text.
- Fixed a bug where `Product::getCheapestVariant()` returned the first variant rather than the cheapest one.
- Fixed a bug where Twig’s `column` filter returned empty values for variant properties, such as `product.variants|column('title')`.
- Fixed a bug where products without a template suffix had a template suffix of `null` on MySQL and MariaDB. Product attributes that Shopify sends as `null` are now `null` on every database.
- Fixed a bug where product data with a `null` total inventory couldn’t be saved on MySQL and MariaDB.
- Fixed a bug where the `:empty:` product query param only matched empty strings on MySQL, and `totalInventory(':empty:')` matched products with no inventory on MySQL.

### Extensibility

- Renamed `craft\shopify\Plugin` to `CraftCms\Shopify\Plugin`. The old class name is a deprecated alias.
- Renamed `craft\shopify\models\Settings` to `CraftCms\Shopify\Settings`, which now extends `CraftCms\Cms\Plugin\PluginSettings`. The old class name is a deprecated alias.
- Added `CraftCms\Shopify\Database\Table`.
- Added `CraftCms\Shopify\GarbageCollection\Actions\DeleteRemovedProducts`.
- Added `CraftCms\Shopify\GarbageCollection\Actions\PurgeBulkOperations`.
- `craft.shopify` and `craft.shopifyProducts()` are now `CraftCms\Cms\Twig\Variables\CraftVariable` macros.
- Removed `craft\shopify\web\twig\CraftVariableBehavior`.
- Added `CraftCms\Shopify\Api\Events\GqlQueryArgumentsResolving`, which replaces `craft\shopify\services\Api::EVENT_DEFINE_GQL_QUERY_ARGUMENTS`.
- Added `CraftCms\Shopify\Api\Events\ProductGqlFieldsResolving`, which replaces `craft\shopify\services\Api::EVENT_DEFINE_PRODUCT_GQL_FIELDS`.
- Added `CraftCms\Shopify\Product\Events\ProductSyncing`, which replaces `craft\shopify\services\Products::EVENT_BEFORE_SYNCHRONIZE_PRODUCT`.
- Renamed `craft\shopify\services\Api` to `CraftCms\Shopify\Api\Api`. The old class name is a deprecated alias.
- Renamed `craft\shopify\services\BulkOperations` to `CraftCms\Shopify\BulkOperation\BulkOperations`. The old class name is a deprecated alias.
- Renamed `craft\shopify\services\Products` to `CraftCms\Shopify\Product\Products`. The old class name is a deprecated alias.
- Renamed `craft\shopify\services\Store` to `CraftCms\Shopify\Store\Store`. The old class name is a deprecated alias.
- The Shopify services no longer extend `craft\base\Component`.
- Renamed `craft\shopify\records\AccessToken` to `CraftCms\Shopify\Api\Models\AccessToken`, which is now an Eloquent model. The old class name is a deprecated alias.
- Renamed `craft\shopify\records\BulkOperation` to `CraftCms\Shopify\BulkOperation\Models\BulkOperation`, which is now an Eloquent model. The old class name is a deprecated alias.
- Renamed `craft\shopify\records\Product` to `CraftCms\Shopify\Product\Models\Product`, which is now an Eloquent model. The old class name is a deprecated alias.
- Renamed `craft\shopify\records\ShopifyData` to `CraftCms\Shopify\Api\Models\ShopifyData`, which is now an Eloquent model. The old class name is a deprecated alias.
- Renamed `craft\shopify\helpers\Metafield` to `CraftCms\Shopify\Helpers\Metafield`. The old class name is a deprecated alias.
- Renamed `craft\shopify\helpers\ShopifyHelper` to `CraftCms\Shopify\Helpers\ShopifyHelper`. The old class name is a deprecated alias.
- `CraftCms\Shopify\Api\Api::getShopifyDataByType()` now returns `CraftCms\Shopify\Api\Models\ShopifyData` models when `$returnRecords` is `true`.
- `CraftCms\Shopify\Api\Api::getGqlClient()` and `CraftCms\Shopify\Store\Store::getUrl()` now throw a `RuntimeException` instead of `yii\base\InvalidConfigException`.
- `CraftCms\Shopify\BulkOperation\BulkOperations::MUTEX_NAME` now names a Laravel cache lock.
- `CraftCms\Shopify\Product\Products::handleChangedFieldLayout()` now accepts a `CraftCms\Cms\ProjectConfig\Events\ConfigEvent` object.
- Removed `craft\shopify\models\Settings::setAdditionalFeatures()`, `setApiVersion()`, `setClientId()`, `setClientSecret()`, `setContextualPricingCountries()`, `setCustomScopes()` and `setHostName()`. The settings are public properties now.
- Removed the `craft\shopify\controllers` and `craft\shopify\console\controllers` classes.
- Removed the `craft\shopify\migrations` classes.
- Removed `craft\shopify\events\DefineGqlFieldsEvent`.
- Removed `craft\shopify\events\DefineGqlQueryArgumentsEvent`.
- Removed `craft\shopify\events\ShopifyProductSyncEvent`.
- Removed `craft\shopify\services\Api::EVENT_DEFINE_GQL_QUERY_ARGUMENTS`.
- Removed `craft\shopify\services\Api::EVENT_DEFINE_PRODUCT_GQL_FIELDS`.
- Removed `craft\shopify\services\Products::EVENT_BEFORE_SYNCHRONIZE_PRODUCT`.
- `CraftCms\Shopify\Product\Queries\ProductQuery::statusCondition()` now returns a `Closure`.
- `CraftCms\Shopify\BulkOperation\BulkOperations::queueNextBulkOperation()` no longer returns `false` when the processing job can’t be queued.
- Removed `craft\shopify\elements\Product::init()`, `prepareEditScreen()`, `getSidebarHtml()`, `hasContent()`, `canView()`, `canSave()`, `canDelete()` and `canCreateDrafts()`.
- Removed `craft\shopify\elements\Product::searchableAttributes()`. `CraftCms\Shopify\Product\Elements\Product::defineSearchableAttributes()` is overridden instead.
- Removed `craft\shopify\elements\db\ProductQuery::beforePrepare()`.
- Removed `craft\shopify\elements\db\ProductQuery::populate()`. Shopify data is now eager-loaded from `afterHydrate()`.
- Renamed `craft\shopify\elements\Product` to `CraftCms\Shopify\Product\Elements\Product`, which now extends `CraftCms\Cms\Element\Element`. The old class name is a deprecated alias.
- Renamed `craft\shopify\elements\db\ProductQuery` to `CraftCms\Shopify\Product\Queries\ProductQuery`, which now extends `CraftCms\Cms\Element\Queries\ElementQuery`. The old class name is a deprecated alias.
- Renamed the `craft\shopify\elements\conditions\products` classes to `CraftCms\Shopify\Product\Conditions`. The old class names are deprecated aliases.
- Renamed `craft\shopify\helpers\Product` to `CraftCms\Shopify\Helpers\Product`. The old class name is a deprecated alias.
- Added `CraftCms\Shopify\Helpers\Product::metadata()`, which replaces `renderCardHtml()`.
- Added `CraftCms\Shopify\Product\Policies\ProductPolicy`.
- Added `CraftCms\Shopify\Product\Elements\Product::$syncing`.
- Added `CraftCms\Shopify\Product\Queries\ProductQuery::applyHandle()`, `applyProductType()`, `applyShopifyStatus()`, `applyTags()`, `applyTemplateSuffix()` and `applyVendor()`.
- The `ProductQuery` constructor no longer accepts an element type.
- Product condition rules now implement `CraftCms\Cms\Element\Conditions\Contracts\ElementQueryConditionRuleInterface`.
- `CraftCms\Shopify\Product\Elements\Product::getShopifyLink()` now returns an `Illuminate\Support\HtmlString` object.
- Renamed `craft\shopify\jobs\ProcessBulkOperationData` to `CraftCms\Shopify\BulkOperation\Jobs\ProcessBulkOperationData`, which now extends `CraftCms\Cms\Queue\BatchedJob` and takes its data as constructor arguments. The old class is deprecated, and dispatches the new job when it runs.
- Renamed `craft\shopify\api\BulkDataBatcher` to `CraftCms\Shopify\BulkOperation\BulkDataBatcher`, which now extends `CraftCms\Cms\Queue\JsonlBatcher`. Its `getSlice()` method returns decoded objects, and its `filePath`, `reverse` and `reversePosition` properties and `getReversePositionAfter()` method were removed. The old class name is a deprecated alias.
- Renamed `craft\shopify\webhooks\WebhookRegistry` to `CraftCms\Shopify\Webhook\WebhookRegistry`, which is now a singleton with instance methods. The old class is deprecated, and forwards its static methods to the new one.
- Renamed `craft\shopify\handlers\Webhook` to `CraftCms\Shopify\Webhook\WebhookHandler`, which now takes the Shopify services as constructor arguments. The old class name is a deprecated alias.
- Renamed `craft\shopify\enums\WebhookTopics` to `CraftCms\Shopify\Webhook\Enums\WebhookTopics`. The old enum name is a deprecated alias.
- Renamed the `craft\shopify\gql` classes to `CraftCms\Shopify\Gql`, which now extend Craft 6’s GraphQL classes. The old class names are deprecated aliases.
- The Shopify GraphQL object types now extend `CraftCms\Cms\Gql\Types\ObjectType`.
- `CraftCms\Shopify\Gql\Interfaces\Elements\Product::getType()` no longer accepts a `$fields` argument.
- `CraftCms\Shopify\Gql\Types\Generators\ProductType::generateTypes()` now returns `CraftCms\Cms\Gql\Types\ObjectType` objects.
- Renamed `craft\shopify\fields\Products` to `CraftCms\Shopify\Product\Fields\Products`, which now extends `CraftCms\Cms\Field\BaseRelationField`. The old class name is a deprecated alias.
- Renamed `craft\shopify\linktypes\Product` to `CraftCms\Shopify\Product\LinkTypes\ProductLinkType`, which now extends `CraftCms\Cms\Field\LinkTypes\BaseElementLinkType`. The old class name is a deprecated alias.
- Renamed the `craft\shopify\fieldlayoutelements` classes to `CraftCms\Shopify\Product\FieldLayoutElements`, which now extend `CraftCms\Cms\FieldLayout\LayoutElements\BaseNativeField` and render with `uiNode()` instead of `inputHtml()`. The old class names are deprecated aliases.
- Renamed `craft\shopify\models\Variant` to `CraftCms\Shopify\Product\Data\Variant`, which now extends `CraftCms\Cms\Component\Component`. The old class name is a deprecated alias.
- Renamed `craft\shopify\collections\VariantCollection` to `CraftCms\Shopify\Product\Collections\VariantCollection`. The old class name is a deprecated alias.
- Renamed `craft\shopify\utilities\Sync` to `CraftCms\Shopify\BulkOperation\Utilities\Sync`, which now extends `CraftCms\Cms\Utility\Utility` and renders a core Table node. The old class name is a deprecated alias.
- Renamed `craft\shopify\enums\BulkOperationStatus` to `CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus`. The old enum name is a deprecated alias.
- Removed `craft\shopify\web\assets\shopifycp\ShopifyCpAsset`.
- Removed `craft\shopify\models\BulkOperation`. `CraftCms\Shopify\BulkOperation\BulkOperations` now returns and saves `CraftCms\Shopify\BulkOperation\Models\BulkOperation` models.
- `CraftCms\Shopify\BulkOperation\Models\BulkOperation::$status` is now a `CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus` case.
- `CraftCms\Shopify\BulkOperation\BulkOperations::getAllBulkOperations()` now returns an `Illuminate\Database\Eloquent\Collection` object.
- `CraftCms\Shopify\BulkOperation\BulkOperations::saveBulkOperation()` no longer has a `$runValidation` argument.
