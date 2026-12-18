<?php

declare(strict_types=1);

use CraftCms\Cms\Element\Elements;
use CraftCms\Cms\Gql\Data\GqlSchema;
use CraftCms\Cms\Gql\Gql;
use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Support\Facades\Gql as GqlFacade;
use CraftCms\Shopify\Api\Api;
use CraftCms\Shopify\Api\Models\ShopifyData;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;
use CraftCms\Shopify\BulkOperation\Models\BulkOperation;
use CraftCms\Shopify\Product\Elements\Product;
use CraftCms\Shopify\Product\Products;
use CraftCms\Shopify\Settings;
use CraftCms\Shopify\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(TestCase::class)->in('Feature');

pest()->beforeEach(function () {
    // Nothing in the suite may reach Shopify or any other host.
    Http::preventStrayRequests();
})->in('Feature');

const SHOPIFY_TEST_SECRET = 'test-client-secret';

/**
 * Connects the plugin to a fake store. Every Admin GraphQL request is answered by `$respond`, which gets the query
 * and its variables and returns the `data` payload's first field (as `Api::query()` returns it), or a full response
 * body when it returns an array with a `data` or `errors` key. Returns the list of requests made, as
 * `['query' => string, 'variables' => ?array]`.
 *
 * Only the store's Admin GraphQL URL is faked, so other requests still hit `Http::preventStrayRequests()`.
 *
 * @param  callable(string, ?array): mixed  $respond
 */
function fakeShopify(callable $respond): ArrayObject
{
    $settings = app(Settings::class);
    $settings->clientId = 'test-client-id';
    $settings->clientSecret = SHOPIFY_TEST_SECRET;
    $settings->hostName = 'test-store.myshopify.com';
    $settings->setAccessToken('test-access-token');

    $requests = new ArrayObject;

    // `Http::fake()` stubs stack and the first match answers, so a second call in a test swaps the responder of the
    // stub registered by the first, as the test expects, instead of adding a stub that never answers.
    static $fakes = new WeakMap;
    $factory = Http::getFacadeRoot();

    if (! isset($fakes[$factory])) {
        $fake = $fakes[$factory] = new stdClass;

        Http::fake(['https://test-store.myshopify.com/admin/api/*/graphql.json' => function (Request $request) use ($fake) {
            $payload = $request->data();
            $fake->requests[] = ['query' => $payload['query'], 'variables' => $payload['variables'] ?? null];

            $result = ($fake->respond)($payload['query'], $payload['variables'] ?? null);
            $body = is_array($result) && (array_key_exists('data', $result) || array_key_exists('errors', $result))
                ? $result
                : ['data' => ['result' => $result]];

            return Http::response($body);
        }]);
    }

    $fakes[$factory]->respond = $respond;
    $fakes[$factory]->requests = $requests;

    return $requests;
}

/**
 * Connects the plugin to a real store with the `SHOPIFY_LIVE_*` credentials from `tests/.env`, or skips the test when
 * any of the four required ones is missing, as in CI. Use a development store: live tests must only read from it,
 * since nothing reverts a change made through Shopify's API.
 *
 * `SHOPIFY_LIVE_ACCESS_TOKEN` must come from an app that has completed the plugin's OAuth flow. Set
 * `SHOPIFY_LIVE_API_VERSION` to test against an API version other than the plugin's default.
 */
function connectLiveShopify(): void
{
    $credentials = [
        'hostName' => env('SHOPIFY_LIVE_HOST_NAME'),
        'clientId' => env('SHOPIFY_LIVE_CLIENT_ID'),
        'clientSecret' => env('SHOPIFY_LIVE_CLIENT_SECRET'),
        'accessToken' => env('SHOPIFY_LIVE_ACCESS_TOKEN'),
    ];

    if (in_array(null, $credentials, true) || in_array('', $credentials, true)) {
        test()->markTestSkipped('Set SHOPIFY_LIVE_HOST_NAME, SHOPIFY_LIVE_CLIENT_ID, SHOPIFY_LIVE_CLIENT_SECRET and SHOPIFY_LIVE_ACCESS_TOKEN in tests/.env to run the live Shopify API tests.');
    }

    Http::allowStrayRequests();

    $settings = app(Settings::class);
    $settings->hostName = $credentials['hostName'];
    $settings->clientId = $credentials['clientId'];
    $settings->clientSecret = $credentials['clientSecret'];
    $settings->setAccessToken($credentials['accessToken']);

    if ($apiVersion = env('SHOPIFY_LIVE_API_VERSION')) {
        expect($apiVersion)->toBeIn(app(Api::class)->getSupportedApiVersions());
        $settings->apiVersion = $apiVersion;
    }
}

/**
 * Signs a webhook body the way Shopify does.
 */
function shopifyHmac(string $body, string $secret = SHOPIFY_TEST_SECRET): string
{
    return base64_encode(hash_hmac('sha256', $body, $secret, true));
}

/**
 * Saves a bulk operation row. `dateUpdated` can be moved into the past, as Eloquent stamps it with the current time.
 */
function bulkOperation(BulkOperationStatus $status, array $attributes = [], ?DateTimeInterface $updated = null): BulkOperation
{
    $bulkOperation = new BulkOperation(array_merge([
        'query' => 'query { products { edges { node { id } } } }',
        'clearData' => BulkOperation::CLEAR_DATA_NONE,
    ], $attributes));
    $bulkOperation->status = $status;
    $bulkOperation->save();

    if ($updated) {
        DB::table($bulkOperation->getTable())->where('id', $bulkOperation->id)->update([
            'dateUpdated' => $updated->format('Y-m-d H:i:s'),
        ]);
    }

    return $bulkOperation->fresh();
}

/**
 * Path of the 60-line bulk operation result for one product: the product, then 58 children and a nested metafield.
 */
function bulkDataFixture(): string
{
    return __DIR__.'/Fixtures/bulk-operation-single-product.jsonl';
}

/**
 * Stores a product's data row and saves its element, as a sync does. `$data` overrides the fixture product's data,
 * so a JSON null can be stored the way Shopify sends it.
 */
function syncProduct(int $id, array $data = [], bool $enabled = true): Product
{
    $product = json_decode(file(bulkDataFixture())[0], true);
    $product = ['id' => "gid://shopify/Product/$id", 'handle' => "product-$id", 'title' => "Product $id", ...$data] + $product;

    ShopifyData::query()->updateOrCreate(['shopifyGid' => $product['id']], [
        'type' => 'Product',
        'data' => $product,
    ]);

    expect(app(Products::class)->createOrUpdateProduct($product))->toBeTrue();

    $element = Product::find()->shopifyGid($product['id'])->status(null)->one();

    if (! $enabled) {
        $element->enabled = false;
        app(Elements::class)->saveElement($element);
    }

    return $element;
}

/**
 * Stores the rows of a bulk operation result directly, as a finished sync leaves them.
 */
function storeShopifyData(string $path): void
{
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $item = json_decode($line, true);
        ShopifyData::query()->create([
            'shopifyGid' => $item['id'],
            'type' => explode('/', str_replace('gid://shopify/', '', $item['id']))[0],
            'parentId' => $item['__parentId'] ?? null,
            'data' => $item,
        ]);
    }
}

/**
 * Runs a query against a schema with the given scope, as Commerce 6's suite does: straight through
 * `Gql::executeQuery()`, as a routed request doesn't resolve a site in this Testbench app.
 */
function graphQL(string $query, ?array $scope = null): array
{
    app(Gql::class)->flushCaches();
    $schema = new GqlSchema([
        'name' => 'Test schema',
        'scope' => $scope ?? GqlHelper::createFullAccessSchema()->scope,
    ]);
    GqlFacade::setActiveSchema($schema);

    // Debug mode turns on the validation rules that reject unknown fields.
    return GqlFacade::executeQuery($schema, $query, debugMode: true);
}
