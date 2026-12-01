<?php

declare(strict_types=1);

use CraftCms\Shopify\Product\Elements\Product;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    syncProduct(1, ['status' => 'ACTIVE', 'vendor' => 'Jansport', 'productType' => 'bags', 'tags' => ['Clogs', 'winter'], 'templateSuffix' => null, 'totalInventory' => 5]);
    syncProduct(2, ['status' => 'DRAFT', 'vendor' => 'Louis Vuitton', 'productType' => 'apparel', 'tags' => [], 'templateSuffix' => 'wide', 'totalInventory' => 26]);
    syncProduct(3, ['status' => 'ARCHIVED', 'vendor' => 'Timberland', 'productType' => '', 'tags' => ['boots'], 'templateSuffix' => '', 'totalInventory' => null]);
    syncProduct(4, ['status' => 'ACTIVE', 'vendor' => 'Timberland', 'productType' => 'boots', 'tags' => ['mens-clog'], 'templateSuffix' => 'wide', 'totalInventory' => 0], enabled: false);
});

/**
 * The Shopify IDs a query finds, in ID order.
 */
function shopifyIds($query): array
{
    return $query->status(null)->orderBy('shopifyId')->pluck('shopifyId')->map(fn ($id) => (int) $id)->all();
}

it('only finds live products by default', function () {
    expect(Product::find()->pluck('shopifyId')->map(fn ($id) => (int) $id)->all())->toBe([1]);
});

it('maps each status to the Shopify status and the Craft enabled state', function (string|array $status, array $expected) {
    $ids = Product::find()->status($status)->orderBy('shopifyId')->pluck('shopifyId')->map(fn ($id) => (int) $id)->all();

    expect($ids)->toBe($expected);
})->with([
    'live' => [Product::STATUS_LIVE, [1]],
    'shopifyDraft' => [Product::STATUS_SHOPIFY_DRAFT, [2]],
    'shopifyArchived' => [Product::STATUS_SHOPIFY_ARCHIVED, [3]],
    'disabled' => [Product::STATUS_DISABLED, [4]],
    'live or draft' => [[Product::STATUS_LIVE, Product::STATUS_SHOPIFY_DRAFT], [1, 2]],
]);

it('filters by Shopify ID and GID', function () {
    expect(shopifyIds(Product::find()->shopifyId(2)))->toBe([2])
        ->and(shopifyIds(Product::find()->shopifyId('2')))->toBe([2])
        ->and(shopifyIds(Product::find()->shopifyId([1, 3])))->toBe([1, 3])
        ->and(shopifyIds(Product::find()->shopifyGid('gid://shopify/Product/3')))->toBe([3])
        ->and(Product::find()->shopifyId([])->status(null)->all())->toBeEmpty();
});

it('filters by the Shopify product columns', function (callable $param, array $expected) {
    expect(shopifyIds($param(Product::find())))->toBe($expected);
})->with([
    'shopifyStatus' => [fn ($q) => $q->shopifyStatus('ARCHIVED'), [3]],
    'handle' => [fn ($q) => $q->handle('product-2'), [2]],
    'productType list' => [fn ($q) => $q->productType(['apparel', 'bags']), [1, 2]],
    'productType :empty:' => [fn ($q) => $q->productType(':empty:'), [3]],
    'vendor list' => [fn ($q) => $q->vendor(['Louis Vuitton', 'Jansport']), [1, 2]],
    'vendor negated' => [fn ($q) => $q->vendor('not Timberland'), [1, 2]],
    'tags wildcard' => [fn ($q) => $q->tags(['*clog*', '*Clog*']), [1, 4]],
    'templateSuffix' => [fn ($q) => $q->templateSuffix('wide'), [2, 4]],
    // Shopify sends JSON null for a product without a template suffix, which must not be stored as the string `null`.
    'templateSuffix :empty:' => [fn ($q) => $q->templateSuffix(':empty:'), [1, 3]],
    'templateSuffix :notempty:' => [fn ($q) => $q->templateSuffix(':notempty:'), [2, 4]],
    'totalInventory comparison' => [fn ($q) => $q->totalInventory('>= 5'), [1, 2]],
    'totalInventory zero' => [fn ($q) => $q->totalInventory(0), [4]],
    'totalInventory :empty:' => [fn ($q) => $q->totalInventory(':empty:'), [3]],
]);

it('sorts by the generated columns', function () {
    // Descending, so the result differs from the default Shopify ID order.
    expect(Product::find()->status(null)->orderBy('vendor', 'desc')->orderBy('shopifyId')->pluck('shopifyId')->map(fn ($id) => (int) $id)->all())
        ->toBe([3, 4, 2, 1]);
});

it('reads the product attributes from the data row', function () {
    $product = Product::find()->shopifyId(1)->one();

    expect($product->vendor)->toBe('Jansport')
        ->and($product->tags)->toBe(['Clogs', 'winter'])
        ->and($product->templateSuffix)->toBeNull()
        ->and((int) $product->totalInventory)->toBe(5)
        ->and(array_column($product->options, 'name'))->toBe(['Size', 'Colour', 'Style']);
});

it('eager loads the variants, images and metafields', function () {
    storeShopifyData(bulkDataFixture());
    syncProduct(6656149192755);

    $product = Product::find()->shopifyId(6656149192755)->withAll()->one();
    $data = collect(file(bulkDataFixture()))->map(fn ($line) => json_decode($line, true))
        ->where('__parentId', 'gid://shopify/Product/6656149192755');

    // The getters lazy-load on their own, so check they don't need to.
    DB::enableQueryLog();
    $product->getVariants();
    $product->getImages();
    $product->getMetafields();
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    expect($product->getVariants())->toHaveCount($data->filter(fn ($item) => str_contains($item['id'], '/ProductVariant/'))->count())
        ->and($product->getImages())->toHaveCount($data->filter(fn ($item) => str_contains($item['id'], '/MediaImage/'))->count())
        ->and($product->getMetafields())->toHaveCount($data->filter(fn ($item) => str_contains($item['id'], '/Metafield/'))->count());
});
