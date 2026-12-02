# Upgrading to Shopify 9.0 (Craft 6)

This guide lists what changed in Shopify 9.0 and what you need to update in your project, templates and custom code.

## Requirements

- Craft CMS 6.0.0-beta.3 or later
- PHP 8.5 or later

Shopify 9 doesn't need `craftcms/yii2-adapter`. `craft6-revamp` adds the adapter to your project for your own templates and modules, and you can remove it once nothing else needs it.

## Upgrade steps

1. Update Shopify to 8.2.1 or later on Craft 5, and run its migrations.
2. Make sure the Craft queue is empty, so no Shopify sync jobs are pending.
3. Upgrade Craft and Shopify together, following [Upgrading to Craft 6.x](https://craftcms.com/docs/6.x/upgrade.html). Shopify 8 requires Craft 5 and Shopify 9 requires Craft 6, so change both constraints in your project's `composer.json` before you run `composer update`: set `craftcms/shopify` to `^9.0` at the same point you set `craftcms/cms` to Craft 6. The `craft6-revamp` tool doesn't change plugin constraints for you.
4. If you have a `config/shopify.php` file, update it before you run `composer update` (see [Config file](#config-file)). `craft6-revamp` moves it to `config/craft/shopify.php`; move it yourself if you upgrade by hand.
5. Run `php artisan craft:up`.
6. If Shopify kept its access token in the database rather than in your `.env` file, re-authorize the app (see [Access token](#access-token)).
7. Re-create webhooks that Shopify sends to an `index.php?p=` URL, in each environment (see [Webhook URLs](#webhook-urls)).
8. Run `php artisan craft:resave:shopify-products --update-search-index`, so searching products matches their option values (see [Search](#search)).
9. Update cron jobs and deploy scripts that run Shopify console commands (see below).
10. Review the breaking changes below and update your code.

The OAuth callback URL (`{cpTrigger}/shopify/auth`) is unchanged, so your Shopify app configuration doesn't need updating.

## Breaking changes

Every `craft\shopify\…` class moved to the `CraftCms\Shopify` namespace or was removed. The sections below list each one with its new name. The old names don't exist any more, not even as aliases, so code that still uses one fails with "Class not found". `php artisan craft:up` renames the class names Shopify stores in the database and project config itself.

### Access token

When Shopify 8 authorizes the app, it saves the access token to the `SHOPIFY_API_ACCESS_TOKEN` variable in your `.env` file. If it can't write to the file, it stores the token in the `shopify_accesstokens` table instead, encrypted with Craft 5's security key. Craft 6 encrypts data with `APP_KEY` instead, so it can't decrypt that token.

If the `accessToken` column in `shopify_accesstokens` holds `$SHOPIFY_API_ACCESS_TOKEN`, nothing changes. Otherwise, the Shopify settings screen says "Unable to connect to custom app" after the upgrade, and syncing and webhooks stop until you re-authorize:

1. Open the app from the **Apps** section of your store's Shopify admin. Shopify sends you to the app's auth URL in the Craft control panel.
2. Press **Authorize**.

See [Install in a Store](README.md#install-in-a-store) for the full flow. The new token is saved the same way as before.

### Webhook URLs

Shopify 9 still handles webhooks at `actions/shopify/webhook/handle`, `{cpTrigger}/actions/shopify/webhook/handle` and `shopify/webhook/handle`. Craft 6 doesn't route `index.php?p=` URLs, though. A subscription whose URL looks like `https://example.com/index.php?p=admin/actions/shopify/webhook/handle` gets an error response instead of reaching Shopify's handler, so Shopify's changes stop reaching Craft. Shopify 8 created URLs in that form on many sites.

The Webhooks screen in the control panel only lists subscriptions whose URL matches the one Shopify 9 creates, such as `https://example.com/admin/actions/shopify/webhook/handle`. After the upgrade, it shows the old subscriptions as missing. In each environment:

1. Go to **Shopify** → **Webhooks** and click **Create all webhooks**, or **Create missing webhooks** if some are listed.
2. List your app's subscriptions, and find the ones whose `uri` contains `index.php?p=`:

   ```bash
   php artisan shopify:api:query 'query { webhookSubscriptions(first: 100) { nodes { id topic uri } } }'
   ```

3. Delete each of those by its ID:

   ```bash
   php artisan shopify:api:query 'mutation { webhookSubscriptionDelete(id: "gid://shopify/WebhookSubscription/123456789") { deletedWebhookSubscriptionId userErrors { field message } } }'
   ```

Subscriptions belong to the app, not the environment, so the list includes every environment's subscriptions. Only delete the ones for the environment you're upgrading. Run a full sync from the **Shopify Sync** utility afterwards, to pick up changes Shopify sent while the webhooks failed.

While your project still requires `craftcms/yii2-adapter` (`craft6-revamp` adds it), the adapter routes `index.php?p=` URLs, and the old subscriptions keep working. Re-create them anyway, so they don't stop working when you remove the adapter.

### Console commands

Console commands are Artisan commands now. The old command names still work as aliases, but cron jobs and deploy scripts should switch to the new names.

| Before | After |
| --- | --- |
| `php craft shopify/sync/products` | `php artisan shopify:sync:products` |
| `php craft shopify/sync/all` | `php artisan shopify:sync:all` |
| `php craft shopify/api/query` | `php artisan shopify:api:query` |
| `php craft shopify/data/reset` | `php artisan shopify:data:reset` |
| `php craft resave/shopify-products` | `php artisan craft:resave:shopify-products` |

### Config file

Shopify's config file is `config/craft/shopify.php` now. `craft6-revamp` moves `config/shopify.php` there; move it yourself if you upgrade by hand.

Use `env()` instead of `craft\helpers\App::env()` to read environment variables in it. `craft\helpers\App` only exists while the Yii 2 adapter is installed, and Shopify 9 doesn't need the adapter. Without it, a config file that still uses the class stops every Artisan command, including the ones `composer update` runs, with `Class "craft\helpers\App" not found`.

Before:

```php
use craft\helpers\App;

return [
    'template' => App::env('SHOPIFY_PRODUCT_TEMPLATE') ?: 'shop/_product',
];
```

After:

```php
return [
    'template' => env('SHOPIFY_PRODUCT_TEMPLATE') ?: 'shop/_product',
];
```

### Plugin and settings classes

| Before | After |
| --- | --- |
| `craft\shopify\Plugin` | `CraftCms\Shopify\Plugin` |
| `craft\shopify\models\Settings` | `CraftCms\Shopify\Settings` |

`CraftCms\Shopify\Settings` extends `CraftCms\Cms\Plugin\PluginSettings`. Settings that can reference environment variables are public properties that hold the raw value, such as `$SHOPIFY_CLIENT_ID`. Their getters return the parsed value. These setters were removed, so assign the property instead:

- `setApiVersion()`
- `setClientId()`
- `setClientSecret()`
- `setHostName()`
- `setAdditionalFeatures()`
- `setCustomScopes()`
- `setContextualPricingCountries()`


### Services

The services are plain classes now, with new names. Resolve them from the container, or type-hint them in a constructor or method that Laravel calls:

| Before | After |
| --- | --- |
| `craft\shopify\services\Api` | `CraftCms\Shopify\Api\Api` |
| `craft\shopify\services\BulkOperations` | `CraftCms\Shopify\BulkOperation\BulkOperations` |
| `craft\shopify\services\Products` | `CraftCms\Shopify\Product\Products` |
| `craft\shopify\services\Store` | `CraftCms\Shopify\Store\Store` |

Before:

```php
use craft\shopify\Plugin;

$shop = Plugin::getInstance()->getApi()->getShop();
```

After:

```php
use CraftCms\Shopify\Api\Api;

$shop = app(Api::class)->getShop();
```

`Plugin::getApi()`, `getBulkOperations()`, `getProducts()` and `getStore()` still return the services.

The services no longer extend `craft\base\Component`, so they have no Yii behaviors, events or `__get()` property access. Other changes:

- `Products::handleChangedFieldLayout()` takes a `CraftCms\Cms\ProjectConfig\Events\ConfigEvent` instead of a `craft\events\ConfigEvent`.
- `Api::getGqlClient()` and `Store::getUrl()` throw a `RuntimeException` instead of a `yii\base\InvalidConfigException` when Shopify isn't configured.
- `BulkOperations::MUTEX_NAME` names a Laravel cache lock (`Cache::lock()`) instead of a Craft mutex. Use `Cache::lock(BulkOperations::MUTEX_NAME)` if your code needs to hold the same lock.

### API client, OAuth and exceptions

| Before | After |
| --- | --- |
| `craft\shopify\clients\GraphqlClient` | `CraftCms\Shopify\Api\GraphqlClient` |
| `craft\shopify\auth\OAuthFlow` | `CraftCms\Shopify\Api\OAuthFlow` |
| `craft\shopify\enums\ApiVersion` | `CraftCms\Shopify\Api\Enums\ApiVersion` |
| `craft\shopify\exceptions\ShopifyApiException` | `CraftCms\Shopify\Api\Exceptions\ShopifyApiException` |
| `craft\shopify\exceptions\ShopifyApiCommunicationException` | `CraftCms\Shopify\Api\Exceptions\ShopifyApiCommunicationException` |
| `craft\shopify\exceptions\InvalidOAuthException` | `CraftCms\Shopify\Api\Exceptions\InvalidOAuthException` |
| `craft\shopify\db\Table` | `CraftCms\Shopify\Database\Table` |

`GraphqlClient` sends requests with Laravel's HTTP client (`Http::create()`) instead of a Guzzle client from `Craft::createGuzzleClient()`. The `craft.guzzle` config and the `httpProxy` setting still apply, and tests can fake Shopify's API with `Http::fake()`. It throws `ShopifyApiCommunicationException` for HTTP errors and connection failures, as before.

### Records and helpers

The Active Record classes are Eloquent models now, with new names:

| Before | After |
| --- | --- |
| `craft\shopify\records\AccessToken` | `CraftCms\Shopify\Api\Models\AccessToken` |
| `craft\shopify\records\BulkOperation` | `CraftCms\Shopify\BulkOperation\Models\BulkOperation` |
| `craft\shopify\records\Product` | `CraftCms\Shopify\Product\Models\Product` |
| `craft\shopify\records\ShopifyData` | `CraftCms\Shopify\Api\Models\ShopifyData` |
| `craft\shopify\helpers\Metafield` | `CraftCms\Shopify\Helpers\Metafield` |
| `craft\shopify\helpers\ShopifyHelper` | `CraftCms\Shopify\Helpers\ShopifyHelper` |

Query the models with Eloquent instead of `find()` and `findOne()`:

Before:

```php
use craft\shopify\records\ShopifyData;

$shop = ShopifyData::findOne(['type' => 'Shop']);
$variants = ShopifyData::find()->where(['parentId' => $product->shopifyGid])->all();
```

After:

```php
use CraftCms\Shopify\Api\Models\ShopifyData;

$shop = ShopifyData::query()->where('type', 'Shop')->first();
$variants = ShopifyData::query()->where('parentId', $product->shopifyGid)->get();
```

`ShopifyData::$data` is still decoded to an array. `Api::getShopifyDataByType()` returns `ShopifyData` models when `$returnRecords` is `true`. The `Product` model's `getElement()` and `getData()` relations are now the `element()` and `data()` Eloquent relations.

### Events

The plugin's Yii events were replaced by Laravel events. Listen for the event class with `Event::listen()`. There is no `sender`.

| Before | After |
| --- | --- |
| `Products::EVENT_BEFORE_SYNCHRONIZE_PRODUCT` with `craft\shopify\events\ShopifyProductSyncEvent` | `CraftCms\Shopify\Product\Events\ProductSyncing` |
| `Api::EVENT_DEFINE_PRODUCT_GQL_FIELDS` with `craft\shopify\events\DefineGqlFieldsEvent` | `CraftCms\Shopify\Api\Events\ProductGqlFieldsResolving` |
| `Api::EVENT_DEFINE_GQL_QUERY_ARGUMENTS` with `craft\shopify\events\DefineGqlQueryArgumentsEvent` | `CraftCms\Shopify\Api\Events\GqlQueryArgumentsResolving` |

The event classes have the same properties as before (`$element` and `$source`, `$fields`, and `$fieldName` and `$arguments`). Set `$event->isValid = false` on `ProductSyncing` to skip saving the product, as before.

Before:

```php
use craft\shopify\events\DefineGqlFieldsEvent;
use craft\shopify\events\DefineGqlQueryArgumentsEvent;
use craft\shopify\events\ShopifyProductSyncEvent;
use craft\shopify\services\Api;
use craft\shopify\services\Products;
use yii\base\Event;

Event::on(
    Products::class,
    Products::EVENT_BEFORE_SYNCHRONIZE_PRODUCT,
    function(ShopifyProductSyncEvent $event) {
        if ($event->element->getMetafields()['do_not_sync'] ?? false) {
            $event->isValid = false;
        }
    }
);

Event::on(
    Api::class,
    Api::EVENT_DEFINE_PRODUCT_GQL_FIELDS,
    function(DefineGqlFieldsEvent $event) {
        $event->fields['edges']['node']['category'] = ['id', 'name'];
    }
);

Event::on(
    Api::class,
    Api::EVENT_DEFINE_GQL_QUERY_ARGUMENTS,
    function(DefineGqlQueryArgumentsEvent $event) {
        if ($event->fieldName === 'products') {
            $event->arguments['query'] = 'collection_id:108179161409';
        }
    }
);
```

After:

```php
use CraftCms\Shopify\Api\Events\GqlQueryArgumentsResolving;
use CraftCms\Shopify\Api\Events\ProductGqlFieldsResolving;
use CraftCms\Shopify\Product\Events\ProductSyncing;
use Illuminate\Support\Facades\Event;

Event::listen(function(ProductSyncing $event): void {
    if ($event->element->getMetafields()['do_not_sync'] ?? false) {
        $event->isValid = false;
    }
});

Event::listen(function(ProductGqlFieldsResolving $event): void {
    $event->fields['edges']['node']['category'] = ['id', 'name'];
});

Event::listen(function(GqlQueryArgumentsResolving $event): void {
    if ($event->fieldName === 'products') {
        $event->arguments['query'] = 'collection_id:108179161409';
    }
});
```

Register listeners in a service provider's `boot()` method, or a plugin's.

### Twig

`craft.shopify` and `craft.shopifyProducts()` work the same in templates. They're registered as macros on `CraftCms\Cms\Twig\Variables\CraftVariable` now, so `craft\shopify\web\twig\CraftVariableBehavior` was removed. Code that referenced the behavior should call `CraftCms\Shopify\Product\Elements\Product::find()` instead.

### Garbage collection

Shopify's garbage collection tasks run from `CraftCms\Shopify\GarbageCollection\Actions\PurgeBulkOperations` and `DeleteRemovedProducts`. `php artisan craft:gc:run` lists them as tasks, along with core’s “deleting partial Shopify product data” task.

### Controllers

The `craft\shopify\controllers\*` and `craft\shopify\console\controllers\*` classes were removed. The control panel controllers are in `CraftCms\Shopify\Http\Controllers`, and the console commands are in `CraftCms\Shopify\Console\Commands`. The control panel and action URLs are unchanged.

### Migrations

The `craft\shopify\migrations\*` classes were removed. To upgrade to Shopify 9.0, a project must first be on Shopify 8.2.1 or later.

### Product element

The product element, its query and its condition rules have new class names:

| Before | After |
| --- | --- |
| `craft\shopify\elements\Product` | `CraftCms\Shopify\Product\Elements\Product` |
| `craft\shopify\elements\db\ProductQuery` | `CraftCms\Shopify\Product\Queries\ProductQuery` |
| `craft\shopify\elements\conditions\products\ProductCondition` | `CraftCms\Shopify\Product\Conditions\ProductCondition` |
| `craft\shopify\elements\conditions\products\HandleConditionRule` | `CraftCms\Shopify\Product\Conditions\HandleConditionRule` |
| `craft\shopify\elements\conditions\products\ProductTypeConditionRule` | `CraftCms\Shopify\Product\Conditions\ProductTypeConditionRule` |
| `craft\shopify\elements\conditions\products\ShopifyStatusConditionRule` | `CraftCms\Shopify\Product\Conditions\ShopifyStatusConditionRule` |
| `craft\shopify\elements\conditions\products\TagsConditionRule` | `CraftCms\Shopify\Product\Conditions\TagsConditionRule` |
| `craft\shopify\elements\conditions\products\TemplateSuffixConditionRule` | `CraftCms\Shopify\Product\Conditions\TemplateSuffixConditionRule` |
| `craft\shopify\elements\conditions\products\VendorConditionRule` | `CraftCms\Shopify\Product\Conditions\VendorConditionRule` |
| `craft\shopify\helpers\Product` | `CraftCms\Shopify\Helpers\Product` |

`php artisan craft:up` renames the element type stored in the database and project config, so existing products, relations, field layouts, element index sources and saved conditions keep working.

`craft.shopifyProducts()`, the product query params, statuses and element properties work as before. These changes only affect custom code that extends or calls the classes above:

| Before | After |
| --- | --- |
| `new ProductQuery(Product::class, $config)` | `new ProductQuery($config)`, or `Product::find()` |
| `ProductQuery::beforePrepare()` | Removed. The query joins its tables in the constructor and applies its params in a `beforeQuery()` callback. |
| `ProductQuery::populate()` | Removed. Shopify data is eager-loaded in `ProductQuery::afterHydrate()`. |
| `ProductQuery::statusCondition()` returning a condition array | `ProductQuery::statusCondition()` returning a `Closure` that modifies the query builder |
| Condition rules’ `modifyQuery(ElementQueryInterface $query)` and `getExclusiveQueryParams()` | `modifyQuery(Illuminate\Database\Query\Builder $query, ElementQueryInterface $elementQuery)`, which calls the new static `ProductQuery::applyProductType()`, `applyShopifyStatus()`, `applyHandle()`, `applyVendor()`, `applyTags()` and `applyTemplateSuffix()` methods |
| `Product::canView()`, `canSave()`, `canDelete()` and `canCreateDrafts()` | `CraftCms\Shopify\Product\Policies\ProductPolicy`. Check permissions with `$user->can('save', $product)`. |
| `Product::prepareEditScreen()` | `Product::crumbs()` |
| `Product::getSidebarHtml()` with `helpers\Product::renderCardHtml()` | The Shopify details are a metadata group, from `Product::getMetadataGroups()` and `CraftCms\Shopify\Helpers\Product::metadata()` |
| `Product::getShopifyLink()` returning `Twig\Markup` | `Product::getShopifyLink()` returning `Illuminate\Support\HtmlString` |
| `Product::init()` | `Product::__construct()` |
| `Product::searchableAttributes()` | `Product::defineSearchableAttributes()` (protected) |
| `Product::hasContent()` | Removed. Craft 6 elements have no such method. |

Syncs and webhooks no longer create product revisions. A revision only kept the product’s title, slug, status and custom fields, and the next sync replaced them, so saves from Shopify set the new `Product::$syncing` property, and `Product::hasRevisions()` returns `false` while it’s set. Saving a product in the control panel still creates a revision. Existing revisions are kept.

The product edit screen shows the Shopify details in the sidebar’s metadata, below the product’s own, instead of in a card with its own styles.

On MySQL and MariaDB, product attributes that Shopify sends as `null`, such as `templateSuffix` for most products, were the string `null`. They're `null` now, as on Postgres, so a migration updates the `shopify_data` columns. Queries and conditions that matched `'null'`, such as `templateSuffix('null')`, match nothing now; use `templateSuffix(':empty:')`. Product query params also behave the same on every database: `:empty:` matches `null` and empty strings, and `totalInventory(':empty:')` no longer matches products with an inventory of `0`.

### Search

Shopify 9 adds each product's option values, such as “Large”, to the search index, so `craft.shopifyProducts().search('*Large*')` finds products by option value. Shopify 8 indexed them as empty, and Craft only re-indexes an attribute when it changes, so products synced before the upgrade stay unsearchable by option value until you run:

```bash
php artisan craft:resave:shopify-products --update-search-index
```

### Queue job

The job that processes a sync's data is a Laravel job now, with a new name:

| Before | After |
| --- | --- |
| `craft\shopify\jobs\ProcessBulkOperationData` | `CraftCms\Shopify\BulkOperation\Jobs\ProcessBulkOperationData` |
| `craft\shopify\api\BulkDataBatcher` | `CraftCms\Shopify\BulkOperation\BulkDataBatcher` |

The job extends `CraftCms\Cms\Queue\BatchedJob`, and takes its data as constructor arguments instead of a config array. It still processes the data in batches of 100 objects.

Before:

```php
use craft\helpers\Queue;
use craft\shopify\jobs\ProcessBulkOperationData;

Queue::push(new ProcessBulkOperationData([
    'bulkOperationShopifyGid' => $gid,
    'dataUrl' => $url,
    'objectCount' => $objectCount,
]));
```

After:

```php
use CraftCms\Shopify\BulkOperation\Jobs\ProcessBulkOperationData;

dispatch(new ProcessBulkOperationData(
    bulkOperationShopifyGid: $gid,
    dataUrl: $url,
    objectCount: $objectCount,
));
```

`BulkDataBatcher` now extends Craft's `CraftCms\Cms\Queue\JsonlBatcher`, which reads the file from the end and decodes each line. It takes the file path, object count and position as constructor arguments, and `getSlice()` returns decoded objects instead of JSON strings. The `filePath`, `total`, `reverse` and `reversePosition` properties and `getReversePositionAfter()` were removed. Use the `path`, `total` and `position` properties instead.

Craft 6's upgrade deletes the Craft 5 queue, so a sync that was still processing when you upgraded never finishes. Its bulk operation stays in the Processing status, and blocks later syncs until the plugin marks it Failed, 24 hours after its last update. That's why [the upgrade steps](#upgrade-steps) ask you to empty the queue first.

### Webhooks

The webhook classes have new names:

| Before | After |
| --- | --- |
| `craft\shopify\webhooks\WebhookRegistry` | `CraftCms\Shopify\Webhook\WebhookRegistry` |
| `craft\shopify\handlers\Webhook` | `CraftCms\Shopify\Webhook\WebhookHandler` |
| `craft\shopify\enums\WebhookTopics` | `CraftCms\Shopify\Webhook\Enums\WebhookTopics` |

`WebhookRegistry` is a singleton with instance methods now, and it registers `WebhookHandler` for every topic itself. To replace the handler for a topic, call `addHandler()` from a service provider's `boot()` method.

Before:

```php
use craft\shopify\enums\WebhookTopics;
use craft\shopify\webhooks\WebhookRegistry;

WebhookRegistry::addHandler(WebhookTopics::ProductsUpdate, new MyHandler());
```

After:

```php
use CraftCms\Shopify\Webhook\Enums\WebhookTopics;
use CraftCms\Shopify\Webhook\WebhookRegistry;

app(WebhookRegistry::class)->addHandler(WebhookTopics::ProductsUpdate, new MyHandler());
```

`WebhookHandler` takes the Shopify services as constructor arguments, so resolve it with `app(WebhookHandler::class)` instead of `new`.

### GraphQL

The `shopifyProducts`, `shopifyProduct` and `shopifyProductCount` queries, their arguments and fields, and the “Shopify Products › View products” schema scope (`ShopifyProduct:read`) work as before. Existing schemas and tokens don’t need to change.

The GraphQL classes are built on Craft 6’s GraphQL classes, and have new names:

| Before | After |
| --- | --- |
| `craft\shopify\gql\arguments\elements\Product` | `CraftCms\Shopify\Gql\Arguments\Elements\Product` |
| `craft\shopify\gql\interfaces\elements\Product` | `CraftCms\Shopify\Gql\Interfaces\Elements\Product` |
| `craft\shopify\gql\queries\Product` | `CraftCms\Shopify\Gql\Queries\Product` |
| `craft\shopify\gql\resolvers\elements\Product` | `CraftCms\Shopify\Gql\Resolvers\Elements\Product` |
| `craft\shopify\gql\types\elements\Product` | `CraftCms\Shopify\Gql\Types\Elements\Product` |
| `craft\shopify\gql\types\generators\ProductType` | `CraftCms\Shopify\Gql\Types\Generators\ProductType` |
| `craft\shopify\gql\types\Image` | `CraftCms\Shopify\Gql\Types\Image` |
| `craft\shopify\gql\types\Metafield` | `CraftCms\Shopify\Gql\Types\Metafield` |
| `craft\shopify\gql\types\Option` | `CraftCms\Shopify\Gql\Types\Option` |
| `craft\shopify\gql\types\Variant` | `CraftCms\Shopify\Gql\Types\Variant` |

The object types extend `CraftCms\Cms\Gql\Types\ObjectType` instead of `craft\gql\base\ObjectType`, and `ProductType::generateTypes()` returns `CraftCms\Cms\Gql\Types\ObjectType` objects. `ShopifyProductInterface::getType()` no longer accepts a `$fields` argument, and its `resolveType` callback is `resolveElementTypeName()`, which adds the `gqlTypePrefix`.

To add fields to the product and other Shopify types, listen for Craft’s `GqlTypeFieldsResolving` event instead of `TypeManager::EVENT_DEFINE_GQL_TYPE_FIELDS`:

Before:

```php
use craft\events\DefineGqlTypeFieldsEvent;
use craft\gql\TypeManager;
use craft\shopify\elements\Product;
use yii\base\Event;

Event::on(TypeManager::class, TypeManager::EVENT_DEFINE_GQL_TYPE_FIELDS, function(DefineGqlTypeFieldsEvent $event) {
    if ($event->typeName === Product::GQL_TYPE_NAME) {
        $event->fields['myField'] = [/* ... */];
    }
});
```

After:

```php
use CraftCms\Cms\Gql\Events\GqlTypeFieldsResolving;
use CraftCms\Shopify\Product\Elements\Product;
use Illuminate\Support\Facades\Event;

Event::listen(function(GqlTypeFieldsResolving $event): void {
    if ($event->typeName === Product::GQL_TYPE_NAME) {
        $event->fields['myField'] = [/* ... */];
    }
});
```

The product queries’ element arguments now come from Craft’s element query params for products, so their descriptions say “Shopify products” instead of “elements”. Products have no drafts, so the draft arguments (`drafts`, `draftOf` and so on) still never match a product. They’re kept for schemas that can query drafts, so existing queries that pass them keep working.

### Products field and product link type

The Shopify Products field and the product link type for Link fields extend Craft 6’s relation field and element link type, and have new names:

| Before | After |
| --- | --- |
| `craft\shopify\fields\Products` | `CraftCms\Shopify\Product\Fields\Products` |
| `craft\shopify\linktypes\Product` | `CraftCms\Shopify\Product\LinkTypes\ProductLinkType` |

`php artisan craft:up` renames the field type stored in the database and project config, so existing Products fields keep their settings, selection conditions and related products. Link fields store the link type by its ID (`shopifyproduct`), which hasn’t changed.

The field’s settings screen and product select input are Craft 6’s, as for Entries fields. In GraphQL, a Products field’s query complexity now also counts each `relatedTo*` argument, as Craft’s relation fields do.

### Product field layout elements and variants

The Variants, Options, Media and Meta fields elements for the product field layout, and the variant classes, have new names:

| Before | After |
| --- | --- |
| `craft\shopify\fieldlayoutelements\VariantsField` | `CraftCms\Shopify\Product\FieldLayoutElements\VariantsField` |
| `craft\shopify\fieldlayoutelements\OptionsField` | `CraftCms\Shopify\Product\FieldLayoutElements\OptionsField` |
| `craft\shopify\fieldlayoutelements\MediaField` | `CraftCms\Shopify\Product\FieldLayoutElements\MediaField` |
| `craft\shopify\fieldlayoutelements\MetafieldsField` | `CraftCms\Shopify\Product\FieldLayoutElements\MetafieldsField` |
| `craft\shopify\models\Variant` | `CraftCms\Shopify\Product\Data\Variant` |
| `craft\shopify\collections\VariantCollection` | `CraftCms\Shopify\Product\Collections\VariantCollection` |

`php artisan craft:up` renames the elements stored in the product field layout and in project config (`shopify.productFieldLayout`), and keeps their labels, instructions and positions.

The four elements extend Craft 6’s `BaseNativeField` and render read-only tables with `uiNode()`, instead of HTML from `inputHtml()`. Media now lists each image with its alt text.

`Variant` extends `CraftCms\Cms\Component\Component` instead of Yii’s `Model`, and has no `defineRules()`. Shopify’s variant fields, such as `title`, `sku` and `price`, can still be read as properties, and `isset()`, `array_column()` and Twig’s `column` filter now read them too. `VariantCollection::cheapest()` and `Product::getCheapestVariant()` now return the cheapest variant; before, they returned the first one.

Read Shopify’s `displayName` as a property (`variant.displayName`, or `$variant->data['displayName']` in PHP). Calling it as a method, `variant.displayName()`, now runs `Component::displayName()` and returns `Variant`.

### Sync utility and control panel assets

The Sync utility and the bulk operation status enum have new names:

| Before | After |
| --- | --- |
| `craft\shopify\utilities\Sync` | `CraftCms\Shopify\BulkOperation\Utilities\Sync` |
| `craft\shopify\enums\BulkOperationStatus` | `CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus` |

The utility’s ID is still `shopify-sync`, so its URL (`admin/utilities/shopify-sync`), the `utility:shopify-sync` permission and `disabledUtilities` settings are unchanged, and users and groups that had the permission keep it.

The utility’s content is now a core Table node, with the same bulk operations and the same Sync all and delete actions. Deleting a row sends a `DELETE` request to `actions/shopify/sync/delete`, which accepts `POST` as before.

`craft\shopify\web\assets\shopifycp\ShopifyCpAsset` and the webpack build were removed, and the plugin has no control panel scripts or styles of its own. The bundle held styles for the product card that Shopify 9 no longer renders, and an empty `Craft.Shopify` object.

`BulkOperationStatus::statusLabelHtml()` now returns a `<craft-badge>`.

### Bulk operations

`craft\shopify\models\BulkOperation` was removed. The `BulkOperations` service now returns and saves the `CraftCms\Shopify\BulkOperation\Models\BulkOperation` Eloquent model, whose `status` is cast to the `BulkOperationStatus` enum. Their APIs differ:

| Before | After |
| --- | --- |
| `$bulkOperation->getStatus()` | `$bulkOperation->status` |
| `$bulkOperation->setStatus($status)` | `$bulkOperation->status = $status` (a `BulkOperationStatus` case or its string value) |
| `$bulkOperation->statusLabelHtml()` | `$bulkOperation->status->statusLabelHtml()` |
| `$bulkOperation->validate()` | Removed |

Changed `CraftCms\Shopify\BulkOperation\BulkOperations` methods:

- `getAllBulkOperations()` returns an Eloquent collection of models, newest first.
- `getBulkOperationByShopifyGid()` and the deprecated `getBulkOperationByShopifyId()` return a model or `null`.
- `saveBulkOperation()` takes a model and no longer has a `$runValidation` argument. It still saves to the row with the model's ID, or its Shopify GID if it has no ID, and creates a row if neither exists. Afterwards the model holds the saved row, including its ID, dates and UID.

`dateCreated` and `dateUpdated` are Carbon dates. The model's `status` is a `BulkOperationStatus` case instead of a string.

### Feed Me

Shopify 9 doesn't integrate with Feed Me. `craft\shopify\feedme\fields\Products` was removed, so Feed Me can no longer match a feed value to Shopify products by title, slug, Shopify ID or ID when it imports into a Shopify Products field. Feed Me now imports into that field with its `DefaultField` handler, as it does for any field type it doesn't know. The handler doesn't look up products. It JSON-encodes an array value, then passes the value through the field's `normalizeValue()` and `serializeValue()`.

Feed Me runs on Craft 6 through the Yii 2 adapter, which Shopify 9 doesn't use. Support for Shopify Products fields may be added to Feed Me itself later.

## Need help?

Open an issue at https://github.com/craftcms/shopify/issues.
