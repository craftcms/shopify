<?php

declare(strict_types=1);

use CraftCms\Shopify\Api\Models\ShopifyData;
use CraftCms\Shopify\BulkOperation\BulkOperations;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;
use CraftCms\Shopify\BulkOperation\Jobs\ProcessBulkOperationData;
use CraftCms\Shopify\BulkOperation\Models\BulkOperation;
use CraftCms\Shopify\Product\Elements\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->service = app(BulkOperations::class);
});

/**
 * Answers the “anything running?” check with nothing running, and accepts every `bulkOperationRunQuery`.
 */
function acceptBulkOperations(): ArrayObject
{
    return fakeShopify(function (string $query, ?array $variables) {
        if (str_contains($query, 'bulkOperationRunQuery')) {
            return ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/'.crc32($variables['query']), 'status' => 'CREATED', 'type' => 'QUERY'], 'userErrors' => []];
        }

        return ['edges' => []];
    });
}

function sentQueries(ArrayObject $requests): array
{
    return array_values(array_filter(array_map(fn ($request) => $request['variables']['query'] ?? null, (array) $requests)));
}

describe('createBulkOperation()', function () {
    it('sends the operation to Shopify and stores its GID', function () {
        $requests = acceptBulkOperations();

        expect($this->service->createBulkOperation('query { a }'))->toBeTrue();

        $bulkOperation = BulkOperation::sole();
        expect(sentQueries($requests))->toBe(['query { a }'])
            ->and($bulkOperation->status)->toBe(BulkOperationStatus::Created)
            ->and($bulkOperation->shopifyStatus)->toBe('CREATED')
            ->and($bulkOperation->shopifyGid)->toBe('gid://shopify/BulkOperation/'.crc32('query { a }'));
    });

    it('skips an operation identical to one already queued', function () {
        bulkOperation(BulkOperationStatus::Processing);
        acceptBulkOperations();

        $this->service->createBulkOperation('query { a }', 'gid://shopify/Product/1');
        $this->service->createBulkOperation('query { a }', 'gid://shopify/Product/1');
        $this->service->createBulkOperation('query { a }', 'gid://shopify/Product/2');
        $this->service->createBulkOperation('query { b }', 'gid://shopify/Product/1');

        expect(BulkOperation::query()->where('status', BulkOperationStatus::Queued)->count())->toBe(3);
    });

    it('still saves the operation when the lock is busy', function () {
        bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { a }']);
        $lock = Cache::lock(BulkOperations::MUTEX_NAME, 300);
        $lock->get();

        try {
            expect($this->service->createBulkOperation('query { a }'))->toBeTrue();
        } finally {
            $lock->release();
        }

        // A duplicate is harmless; a dropped sync isn’t.
        expect(BulkOperation::query()->where('query', 'query { a }')->count())->toBe(2);
    });
});

describe('nextBulkOperation()', function () {
    it('sends the oldest queued operation first', function () {
        $requests = acceptBulkOperations();
        $older = bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { older }']);
        bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { newer }']);

        expect($this->service->nextBulkOperation())->toBeTrue()
            ->and(sentQueries($requests))->toBe(['query { older }'])
            ->and($older->fresh()->status)->toBe(BulkOperationStatus::Created);
    });

    it('does nothing while another process holds the lock', function () {
        $requests = acceptBulkOperations();
        $queued = bulkOperation(BulkOperationStatus::Queued);
        $lock = Cache::lock(BulkOperations::MUTEX_NAME, 300);
        $lock->get();

        try {
            expect($this->service->nextBulkOperation())->toBeFalse();
        } finally {
            $lock->release();
        }

        expect((array) $requests)->toBeEmpty()
            ->and($queued->fresh()->status)->toBe(BulkOperationStatus::Queued);
    });

    it('waits while an operation is created or processing locally', function (BulkOperationStatus $status) {
        $requests = acceptBulkOperations();
        bulkOperation($status, ['shopifyGid' => 'gid://shopify/BulkOperation/busy']);
        $queued = bulkOperation(BulkOperationStatus::Queued);

        expect($this->service->nextBulkOperation())->toBeFalse()
            ->and(sentQueries($requests))->toBeEmpty()
            ->and($queued->fresh()->status)->toBe(BulkOperationStatus::Queued);
    })->with([BulkOperationStatus::Created, BulkOperationStatus::Processing]);

    it('waits while Shopify reports an operation running', function () {
        $requests = fakeShopify(fn () => ['edges' => [['node' => ['id' => 'gid://shopify/BulkOperation/running', 'status' => 'RUNNING', 'type' => 'QUERY']]]]);
        $queued = bulkOperation(BulkOperationStatus::Queued);

        expect($this->service->nextBulkOperation())->toBeFalse()
            ->and(sentQueries($requests))->toBeEmpty()
            ->and($queued->fresh()->status)->toBe(BulkOperationStatus::Queued);
    });

    it('fails operations stuck for more than 24 hours, then sends the next one', function () {
        $requests = acceptBulkOperations();
        $stuck = bulkOperation(BulkOperationStatus::Processing, ['shopifyGid' => 'gid://shopify/BulkOperation/stuck'], now()->subHours(25));
        $recent = bulkOperation(BulkOperationStatus::Completed, ['shopifyGid' => 'gid://shopify/BulkOperation/recent'], now()->subHours(25));
        bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { next }']);

        $this->service->nextBulkOperation();

        expect($stuck->fresh()->status)->toBe(BulkOperationStatus::Failed)
            ->and($recent->fresh()->status)->toBe(BulkOperationStatus::Completed)
            ->and(sentQueries($requests))->toBe(['query { next }']);
    });

    it('sends a finished created operation for processing instead of starting another', function () {
        $requests = acceptBulkOperations();
        $finished = bulkOperation(BulkOperationStatus::Created, [
            'shopifyGid' => 'gid://shopify/BulkOperation/finished',
            'url' => 'https://storage.example/finished.jsonl',
            'objectCount' => 3,
        ]);
        bulkOperation(BulkOperationStatus::Queued);

        expect($this->service->nextBulkOperation())->toBeFalse()
            ->and($finished->fresh()->status)->toBe(BulkOperationStatus::Processing)
            ->and(sentQueries($requests))->toBeEmpty();

        Queue::assertPushed(ProcessBulkOperationData::class, fn (ProcessBulkOperationData $job) => $job->bulkOperationShopifyGid === 'gid://shopify/BulkOperation/finished'
            && $job->dataUrl === 'https://storage.example/finished.jsonl'
            && $job->objectCount === 3);
    });
});

describe('handleBulkOperationFinished()', function () {
    beforeEach(function () {
        $this->created = bulkOperation(BulkOperationStatus::Created, [
            'shopifyGid' => 'gid://shopify/BulkOperation/1',
            'clearData' => BulkOperation::CLEAR_DATA_ALL,
        ]);
    });

    it('stores the data URL and queues the processing job', function () {
        fakeShopify(fn () => ['status' => 'COMPLETED', 'url' => 'https://storage.example/1.jsonl', 'objectCount' => '60', 'errorCode' => null]);

        $this->service->handleBulkOperationFinished(['admin_graphql_api_id' => 'gid://shopify/BulkOperation/1']);

        $bulkOperation = $this->created->fresh();
        expect($bulkOperation->status)->toBe(BulkOperationStatus::Processing)
            ->and($bulkOperation->shopifyStatus)->toBe('COMPLETED')
            ->and($bulkOperation->url)->toBe('https://storage.example/1.jsonl')
            ->and($bulkOperation->objectCount)->toBe(60);

        Queue::assertPushed(ProcessBulkOperationData::class, fn (ProcessBulkOperationData $job) => $job->objectCount === 60
            && $job->clearData === BulkOperation::CLEAR_DATA_ALL);
    });

    it('stores the data URL but leaves the operation for the next sync while the lock is busy', function () {
        fakeShopify(fn () => ['status' => 'COMPLETED', 'url' => 'https://storage.example/1.jsonl', 'objectCount' => '60', 'errorCode' => null]);
        $lock = Cache::lock(BulkOperations::MUTEX_NAME, 300);
        $lock->get();

        try {
            $this->service->handleBulkOperationFinished(['admin_graphql_api_id' => 'gid://shopify/BulkOperation/1']);
        } finally {
            $lock->release();
        }

        expect($this->created->fresh())
            ->status->toBe(BulkOperationStatus::Created)
            ->url->toBe('https://storage.example/1.jsonl');
        Queue::assertNothingPushed();
    });

    it('completes an operation without a data file and starts the next one', function () {
        // The operation clears all data, so an empty result must not wipe the existing catalog.
        syncProduct(1);
        $requests = fakeShopify(function (string $query, ?array $variables) {
            return match (true) {
                str_contains($query, 'BulkOperation {') || str_contains($query, 'on BulkOperation') => ['status' => 'COMPLETED', 'url' => null, 'objectCount' => '0', 'errorCode' => null],
                str_contains($query, 'bulkOperationRunQuery') => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/2', 'status' => 'CREATED', 'type' => 'QUERY'], 'userErrors' => []],
                default => ['edges' => []],
            };
        });
        $next = bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { next }']);

        $this->service->handleBulkOperationFinished(['admin_graphql_api_id' => 'gid://shopify/BulkOperation/1']);

        expect($this->created->fresh()->status)->toBe(BulkOperationStatus::Completed)
            ->and($next->fresh()->status)->toBe(BulkOperationStatus::Created)
            ->and(sentQueries($requests))->toBe(['query { next }'])
            ->and(ShopifyData::query()->pluck('shopifyGid')->all())->toBe(['gid://shopify/Product/1'])
            ->and(Product::find()->shopifyId(1)->status(null)->exists())->toBeTrue();
        Queue::assertNothingPushed();
    });

    it('completes canceled, expired and failed operations without processing them', function (string $shopifyStatus) {
        fakeShopify(fn () => ['status' => $shopifyStatus, 'url' => null, 'objectCount' => '0', 'errorCode' => 'TIMEOUT']);

        $this->service->handleBulkOperationFinished(['admin_graphql_api_id' => 'gid://shopify/BulkOperation/1']);

        expect($this->created->fresh())
            ->status->toBe(BulkOperationStatus::Completed)
            ->shopifyStatus->toBe($shopifyStatus);
        Queue::assertNothingPushed();
    })->with(['CANCELED', 'EXPIRED', 'FAILED']);

    it('ignores operations it didn’t start', function (array $payload) {
        $requests = fakeShopify(fn () => throw new LogicException('Shopify should not be asked.'));

        $this->service->handleBulkOperationFinished($payload);

        expect((array) $requests)->toBeEmpty()
            ->and($this->created->fresh()->status)->toBe(BulkOperationStatus::Created);
    })->with([
        'no GID' => [[]],
        'unknown GID' => [['admin_graphql_api_id' => 'gid://shopify/BulkOperation/other-environment']],
    ]);
});

describe('deleting', function () {
    it('only deletes the queued operations for an object', function () {
        $gid = 'gid://shopify/Product/1';
        $queued = bulkOperation(BulkOperationStatus::Queued, ['clearData' => $gid]);
        $created = bulkOperation(BulkOperationStatus::Created, ['clearData' => $gid, 'shopifyGid' => 'gid://shopify/BulkOperation/c']);
        $other = bulkOperation(BulkOperationStatus::Queued, ['clearData' => 'gid://shopify/Product/2']);

        expect($this->service->deleteQueuedBulkOperationsByShopifyGid($gid))->toBeTrue()
            ->and($queued->fresh())->toBeNull()
            ->and($created->fresh())->not->toBeNull()
            ->and($other->fresh())->not->toBeNull();
    });

    it('leaves queued operations alone while the lock is busy', function () {
        $queued = bulkOperation(BulkOperationStatus::Queued, ['clearData' => 'gid://shopify/Product/1']);
        $lock = Cache::lock(BulkOperations::MUTEX_NAME, 300);
        $lock->get();

        try {
            expect($this->service->deleteQueuedBulkOperationsByShopifyGid('gid://shopify/Product/1'))->toBeFalse();
        } finally {
            $lock->release();
        }

        expect($queued->fresh())->not->toBeNull();
    });

    it('won’t delete a processing operation', function () {
        $processing = bulkOperation(BulkOperationStatus::Processing, ['shopifyGid' => 'gid://shopify/BulkOperation/p']);
        $failed = bulkOperation(BulkOperationStatus::Failed, ['shopifyGid' => 'gid://shopify/BulkOperation/f']);

        expect($this->service->deleteBulkOperationById($processing->id))->toBeFalse()
            ->and($this->service->deleteBulkOperationById($failed->id))->toBeTrue()
            ->and($processing->fresh())->not->toBeNull()
            ->and($failed->fresh())->toBeNull();
    });

    it('purges finished operations older than 7 days and fails stuck ones', function () {
        $oldCompleted = bulkOperation(BulkOperationStatus::Completed, ['shopifyGid' => 'gid://shopify/BulkOperation/1'], now()->subDays(8));
        $oldFailed = bulkOperation(BulkOperationStatus::Failed, ['shopifyGid' => 'gid://shopify/BulkOperation/2'], now()->subDays(8));
        $recent = bulkOperation(BulkOperationStatus::Completed, ['shopifyGid' => 'gid://shopify/BulkOperation/3'], now()->subDays(6));
        $stuck = bulkOperation(BulkOperationStatus::Created, ['shopifyGid' => 'gid://shopify/BulkOperation/4'], now()->subHours(25));

        $this->service->purgeBulkOperations();

        expect($oldCompleted->fresh())->toBeNull()
            ->and($oldFailed->fresh())->toBeNull()
            ->and($recent->fresh())->not->toBeNull()
            ->and($stuck->fresh()->status)->toBe(BulkOperationStatus::Failed);
    });
});

it('fails a processing operation and moves the queue on', function () {
    $requests = acceptBulkOperations();
    $processing = bulkOperation(BulkOperationStatus::Processing, ['shopifyGid' => 'gid://shopify/BulkOperation/p']);
    bulkOperation(BulkOperationStatus::Queued, ['query' => 'query { next }']);

    $this->service->failProcessingBulkOperation('gid://shopify/BulkOperation/p');

    expect($processing->fresh()->status)->toBe(BulkOperationStatus::Failed)
        ->and(sentQueries($requests))->toBe(['query { next }']);
});
