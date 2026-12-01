<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Table as CraftTable;
use CraftCms\Shopify\Api\Models\ShopifyData;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;
use CraftCms\Shopify\BulkOperation\Models\BulkOperation;
use CraftCms\Shopify\Webhook\Enums\WebhookTopics;
use CraftCms\Shopify\Webhook\WebhookRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
});

/**
 * Posts a webhook the way Shopify delivers one.
 */
function postWebhook(string $uri, WebhookTopics $topic, array $body, ?string $hmac = null)
{
    $json = json_encode($body);

    return test()->call('POST', $uri, server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SHOPIFY_TOPIC' => $topic->value,
        'HTTP_X_SHOPIFY_SHOP_DOMAIN' => 'test-store.myshopify.com',
        'HTTP_X_SHOPIFY_HMAC_SHA256' => $hmac ?? shopifyHmac($json),
    ], content: $json);
}

/**
 * Records what each topic's handler receives, in place of the default handler.
 */
function recordingHandler(): object
{
    return new class
    {
        public array $calls = [];

        public function handle(WebhookTopics $topic, string $shop, array $body): void
        {
            $this->calls[] = [$topic, $shop, $body];
        }
    };
}

describe('the webhook routes', function () {
    it('accepts a signed webhook anonymously at every URL Shopify stores', function (string $uri) {
        fakeShopify(fn () => ['edges' => []]);
        $handler = recordingHandler();
        app(WebhookRegistry::class)->addHandler(WebhookTopics::ShopUpdate, $handler);

        postWebhook($uri, WebhookTopics::ShopUpdate, ['id' => 1])->assertOk();

        expect($handler->calls)->toBe([[WebhookTopics::ShopUpdate, 'test-store.myshopify.com', ['id' => 1]]]);
    })->with([
        'actions/shopify/webhook/handle',
        'admin/actions/shopify/webhook/handle',
        'shopify/webhook/handle',
    ]);

    it('rejects a webhook with a bad signature', function (callable $hmac) {
        fakeShopify(fn () => ['edges' => []]);
        $handler = recordingHandler();
        app(WebhookRegistry::class)->addHandler(WebhookTopics::ShopUpdate, $handler);

        postWebhook('actions/shopify/webhook/handle', WebhookTopics::ShopUpdate, ['id' => 1], $hmac())->assertStatus(500);

        expect($handler->calls)->toBeEmpty();
    })->with([
        'wrong secret' => [fn () => shopifyHmac('{"id":1}', 'another-secret')],
        'other body' => [fn () => shopifyHmac('{"id":2}')],
        'garbage' => [fn () => 'not-a-signature'],
    ]);

    it('rejects webhooks until Shopify is connected', function () {
        postWebhook('actions/shopify/webhook/handle', WebhookTopics::ShopUpdate, ['id' => 1])->assertStatus(405);
    });
});

describe('WebhookRegistry::process()', function () {
    beforeEach(function () {
        fakeShopify(fn () => ['edges' => []]);
        $this->registry = app(WebhookRegistry::class);
        $this->body = '{"id":1}';
        $this->headers = [
            'X-Shopify-Topic' => 'products/update',
            'X-Shopify-Shop-Domain' => 'test-store.myshopify.com',
            'X-Shopify-Hmac-SHA256' => shopifyHmac($this->body),
        ];
    });

    it('registers the default handler for every subscribed topic', function () {
        foreach (WebhookTopics::cases() as $topic) {
            expect($this->registry->getHandler($topic))->not->toBeNull();
        }
    });

    it('accepts lowercase header names and array values, as Laravel passes them', function () {
        $handler = recordingHandler();
        $this->registry->addHandler(WebhookTopics::ProductsUpdate, $handler);
        $headers = array_map(fn ($value) => [$value], array_change_key_case($this->headers));

        $this->registry->process($headers, $this->body, SHOPIFY_TEST_SECRET);

        expect($handler->calls)->toHaveCount(1);
    });

    it('throws on a missing header or an unknown topic', function (string $header, ?string $value, string $message) {
        $headers = [...$this->headers, $header => $value];

        expect(fn () => $this->registry->process(array_filter($headers), $this->body, SHOPIFY_TEST_SECRET))
            ->toThrow(RuntimeException::class, $message);
    })->with([
        ['X-Shopify-Topic', null, 'Missing required'],
        ['X-Shopify-Shop-Domain', null, 'Missing required'],
        ['X-Shopify-Hmac-SHA256', null, 'Missing required'],
        ['X-Shopify-Topic', 'orders/create', 'Unknown webhook topic'],
    ]);
});

describe('the default handler', function () {
    it('queues a sync of the product for products/update', function () {
        $requests = fakeShopify(fn (string $query, ?array $variables) => isset($variables['query'])
            ? ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/1', 'status' => 'CREATED', 'type' => 'QUERY'], 'userErrors' => []]
            : ['edges' => []]);

        // Shopify sends IDs as JSON numbers.
        postWebhook('actions/shopify/webhook/handle', WebhookTopics::ProductsUpdate, ['id' => 6656149192755])->assertOk();

        $bulkOperation = BulkOperation::sole();
        expect($bulkOperation->clearData)->toBe('gid://shopify/Product/6656149192755')
            ->and($bulkOperation->status)->toBe(BulkOperationStatus::Created)
            ->and(collect($requests)->pluck('variables.query')->filter()->sole())->toContain('products(query: "id:6656149192755")');
    });

    it('deletes the product, its data and its queued syncs for products/delete', function () {
        fakeShopify(fn () => ['edges' => []]);
        storeShopifyData(bulkDataFixture());
        $product = syncProduct(6656149192755);
        $queued = bulkOperation(BulkOperationStatus::Queued, ['clearData' => 'gid://shopify/Product/6656149192755']);

        postWebhook('actions/shopify/webhook/handle', WebhookTopics::ProductsDelete, ['id' => 6656149192755])->assertOk();

        // Shopify deleted it for good, so the element is hard deleted. `Product::find()` would miss an orphaned
        // element, since it joins the data rows the webhook removes.
        expect(DB::table(CraftTable::ELEMENTS)->where('id', $product->id)->exists())->toBeFalse()
            ->and(ShopifyData::query()->count())->toBe(0)
            ->and($queued->fresh())->toBeNull();
    });

    it('stores the finished operation for bulk_operations/finish', function () {
        fakeShopify(fn () => ['status' => 'COMPLETED', 'url' => 'https://storage.example/1.jsonl', 'objectCount' => '60', 'errorCode' => null]);
        $created = bulkOperation(BulkOperationStatus::Created, ['shopifyGid' => 'gid://shopify/BulkOperation/1']);

        postWebhook('actions/shopify/webhook/handle', WebhookTopics::BulkOperationsFinish, ['admin_graphql_api_id' => 'gid://shopify/BulkOperation/1'])->assertOk();

        expect($created->fresh()->url)->toBe('https://storage.example/1.jsonl');
    });
});
