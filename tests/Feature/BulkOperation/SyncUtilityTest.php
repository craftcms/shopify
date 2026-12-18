<?php

declare(strict_types=1);

use CraftCms\Cms\User\Elements\User;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;

beforeEach(function () {
    $this->actingAs(User::find()->username('craftcms')->one());
});

/**
 * Returns the utility page's UI nodes, keyed by UID.
 */
function syncUtilityNodes($test): array
{
    $ui = $test->get('/admin/utilities/shopify-sync', ['X-Inertia' => 'true'])
        ->assertOk()
        ->json('props.ui');

    expect($ui)->toBeArray();

    $nodes = [];
    $walk = function (array $list) use (&$walk, &$nodes) {
        foreach ($list as $node) {
            $nodes[$node['uid']] = $node;
            $walk($node['children'] ?? []);
        }
    };
    $walk($ui['nodes']);

    return $nodes;
}

it('offers a full sync and lists past syncs', function () {
    bulkOperation(BulkOperationStatus::Completed, ['objectCount' => 1234]);
    bulkOperation(BulkOperationStatus::Failed);

    $nodes = syncUtilityNodes($this);

    expect($nodes['sync-all']['props']['action'])->toEndWith('/actions/shopify/products/sync')
        ->and($nodes)->toHaveKey('sync-all-submit')
        ->and($nodes['bulk-operations']['props']['rows'])->toHaveCount(2);
});

it('hides the full sync while a sync is running', function (BulkOperationStatus $status) {
    bulkOperation($status);

    expect(syncUtilityNodes($this))->not->toHaveKey('sync-all')
        ->toHaveKey('bulk-operations');
})->with([BulkOperationStatus::Created, BulkOperationStatus::Processing]);

it('shows no table before the first sync', function () {
    expect(syncUtilityNodes($this))->toHaveKey('sync-all')
        ->not->toHaveKey('bulk-operations');
});
