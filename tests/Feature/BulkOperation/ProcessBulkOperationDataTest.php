<?php

declare(strict_types=1);

use CraftCms\Cms\Asset\AssetsHelper;
use CraftCms\Shopify\Api\Api;
use CraftCms\Shopify\Api\Models\ShopifyData;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;
use CraftCms\Shopify\BulkOperation\Jobs\ProcessBulkOperationData;
use CraftCms\Shopify\BulkOperation\Models\BulkOperation;
use CraftCms\Shopify\Product\Elements\Product;
use CraftCms\Shopify\Product\Events\ProductSyncing;
use CraftCms\Shopify\Settings;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const BULK_OP_GID = 'gid://shopify/BulkOperation/process-test';
const PRODUCT_GID = 'gid://shopify/Product/6656149192755';

beforeEach(function () {
    // Starting the next operation asks Shopify whether one is running.
    fakeShopify(fn () => ['edges' => []]);
    $this->bulkOperation = bulkOperation(BulkOperationStatus::Created, ['shopifyGid' => BULK_OP_GID]);
});

/**
 * A job whose data file is already downloaded, as the first batch leaves it.
 */
function jobFor(string $path, string $clearData = BulkOperation::CLEAR_DATA_ALL, int $batchSize = 100): ProcessBulkOperationData
{
    $tempFile = AssetsHelper::tempFilePath('jsonl');
    File::copy($path, $tempFile);

    $job = new ProcessBulkOperationData(BULK_OP_GID, 'https://storage.example/data.jsonl', count(file($path, FILE_SKIP_EMPTY_LINES)), $clearData);
    $job->tempFilePath = $tempFile;
    $job->batchSize = $batchSize;

    return $job;
}

function jsonlFile(array $lines): string
{
    $path = AssetsHelper::tempFilePath('jsonl');
    File::put($path, implode("\n", array_map(fn (array $line) => json_encode($line), $lines))."\n");

    return $path;
}

function syncedProduct(string $gid): ?Product
{
    return Product::find()->shopifyGid($gid)->status(null)->one();
}

it('processes every line once across batches, and completes the operation', function (int $batchSize) {
    $job = jobFor(bulkDataFixture(), batchSize: $batchSize);

    dispatch_sync($job);

    expect(ShopifyData::query()->count())->toBe(60)
        ->and(ShopifyData::query()->where('parentId', PRODUCT_GID)->count())->toBe(58)
        ->and(syncedProduct(PRODUCT_GID)?->title)->toBe('Short Sleeve T-shirt!!!!')
        ->and($this->bulkOperation->fresh()->status)->toBe(BulkOperationStatus::Completed)
        ->and(File::exists($job->tempFilePath))->toBeFalse();
})->with([
    'one batch' => 100,
    // 60 lines: the last batch is full, so the last line can't be skipped by an off-by-one
    'batches of 10' => 10,
    'batches of 7' => 7,
]);

it('saves each product after all of its children', function () {
    $childCounts = [];
    Event::listen(ProductSyncing::class, function (ProductSyncing $event) use (&$childCounts) {
        $childCounts[$event->element->shopifyGid] = ShopifyData::query()->where('parentId', $event->element->shopifyGid)->count();
    });

    dispatch_sync(jobFor(bulkDataFixture(), batchSize: 7));

    expect($childCounts)->toBe([PRODUCT_GID => 58]);
});

it('stores children in the order they appear in the file', function () {
    $images = array_map(fn ($i) => ['id' => "gid://shopify/MediaImage/$i", '__parentId' => 'gid://shopify/Product/1'], range(1, 5));
    $product = [...json_decode(file(bulkDataFixture())[0], true), 'id' => 'gid://shopify/Product/1'];
    $path = jsonlFile([$product, ...$images]);

    dispatch_sync(jobFor($path, batchSize: 2));

    expect(app(Api::class)->getShopifyDataByType('MediaImage', 'gid://shopify/Product/1')->pluck('id')->all())
        ->toBe(array_column($images, 'id'));
});

it('resumes from the stored position when batches stop early', function () {
    Queue::fake();
    $job = jobFor(bulkDataFixture(), batchSize: 10);
    // A zero timeout stops every batch after its first item, leaving the rest of its slice.
    $job->timeout = 0;

    $job->handle();
    $batches = 1;

    $next = Queue::pushedJobs()[ProcessBulkOperationData::class][0]['job'];
    expect($next->itemOffset)->toBe(1)
        ->and($next->dataFilePosition)->toBe(strrpos(rtrim(File::get($job->tempFilePath)), "\n") + 1);

    while ($next) {
        Queue::fake();
        $next->handle();
        $batches++;
        $next = Queue::pushedJobs()[ProcessBulkOperationData::class][0]['job'] ?? null;
    }

    expect($batches)->toBe(60)
        ->and(ShopifyData::query()->count())->toBe(60)
        ->and(syncedProduct(PRODUCT_GID))->not->toBeNull()
        ->and($this->bulkOperation->fresh()->status)->toBe(BulkOperationStatus::Completed);
});

// craftcms/shopify#230: products were saved before their metafields, so a URI format using them rendered empty.
it('renders a URI format that uses metafields', function () {
    app(Settings::class)->uriFormat = '{metafields.special_part|kebab}';

    dispatch_sync(jobFor(bulkDataFixture(), batchSize: 25));

    expect(syncedProduct(PRODUCT_GID)?->uri)->toBe('extra-button');
});

it('renders the URI of products whose children aren’t grouped with them', function () {
    app(Settings::class)->uriFormat = '{metafields.special_part|kebab}';
    $first = json_decode(file(bulkDataFixture())[0], true);
    $second = [...$first, 'id' => 'gid://shopify/Product/230', 'handle' => 'second', 'title' => 'Second'];

    dispatch_sync(jobFor(jsonlFile([
        $first,
        $second,
        ['id' => 'gid://shopify/Metafield/231', 'key' => 'special_part', 'value' => 'Second part', '__parentId' => $second['id']],
        ['id' => 'gid://shopify/Metafield/232', 'key' => 'special_part', 'value' => 'First part', '__parentId' => $first['id']],
    ]), batchSize: 1));

    expect(syncedProduct($first['id'])?->uri)->toBe('first-part')
        ->and(syncedProduct($second['id'])?->uri)->toBe('second-part');
});

it('clears only the data it was asked to clear', function (string $clearData, int $expectedOther) {
    ShopifyData::query()->create(['shopifyGid' => 'gid://shopify/Product/other', 'type' => 'Product', 'data' => ['id' => 'gid://shopify/Product/other']]);
    ShopifyData::query()->create(['shopifyGid' => 'gid://shopify/MediaImage/stale', 'type' => 'MediaImage', 'parentId' => PRODUCT_GID, 'data' => []]);

    dispatch_sync(jobFor(bulkDataFixture(), $clearData));

    expect(ShopifyData::query()->where('shopifyGid', 'gid://shopify/Product/other')->count())->toBe($expectedOther)
        ->and(ShopifyData::query()->where('shopifyGid', 'gid://shopify/MediaImage/stale')->exists())->toBe($clearData === BulkOperation::CLEAR_DATA_NONE);
})->with([
    'everything' => [BulkOperation::CLEAR_DATA_ALL, 0],
    'one product' => [PRODUCT_GID, 1],
    'nothing' => [BulkOperation::CLEAR_DATA_NONE, 1],
]);

it('downloads the data file before the first batch', function () {
    // The download goes through Laravel's HTTP client, not the faked GraphQL client.
    config()->set('craft.guzzle', []);
    Http::fake(['storage.example/*' => Http::response(File::get(bulkDataFixture()))]);
    $job = new ProcessBulkOperationData(BULK_OP_GID, 'https://storage.example/data.jsonl', 60);

    dispatch_sync($job);

    expect(ShopifyData::query()->count())->toBe(60);
    Http::assertSentCount(1);
});

it('leaves no file behind when the download fails', function () {
    config()->set('craft.guzzle', []);
    Http::fake(['storage.example/*' => Http::response('', 500)]);
    $job = new ProcessBulkOperationData(BULK_OP_GID, 'https://storage.example/data.jsonl', 60);

    expect(fn () => $job->handle())->toThrow(RequestException::class)
        ->and(File::exists($job->tempFilePath))->toBeFalse()
        ->and(File::exists($job->tempFilePath.'.download'))->toBeFalse();
});

it('fails its operation and starts the next one once it has run out of attempts', function () {
    $requests = fakeShopify(fn (string $query, ?array $variables) => isset($variables['query'])
        ? ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/next', 'status' => 'CREATED', 'type' => 'QUERY'], 'userErrors' => []]
        : ['edges' => []]);
    $this->bulkOperation->update(['status' => BulkOperationStatus::Processing]);
    $next = bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { next }']);

    (new ProcessBulkOperationData(BULK_OP_GID, 'https://storage.example/data.jsonl'))->failed(new RuntimeException);

    expect($this->bulkOperation->fresh()->status)->toBe(BulkOperationStatus::Failed)
        ->and($next->fresh()->status)->toBe(BulkOperationStatus::Created)
        ->and(array_column((array) $requests, 'variables'))->toContain(['query' => 'query { next }']);
});
