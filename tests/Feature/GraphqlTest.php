<?php

declare(strict_types=1);

use CraftCms\Shopify\Product\Elements\Product;

beforeEach(function () {
    storeShopifyData(bulkDataFixture());
    syncProduct(6656149192755);
    syncProduct(2, ['vendor' => 'Jansport', 'totalInventory' => 0, 'templateSuffix' => null]);
    syncProduct(3, ['status' => 'DRAFT']);
});

it('queries products with their Shopify data, variants, images and metafields', function () {
    $result = graphQL(<<<'GQL'
        {
          shopifyProducts(vendor: "CRCOMMERCE123", orderBy: "shopifyId") {
            shopifyId shopifyGid handle vendor totalInventory templateSuffix tags
            options { name }
            variants { shopifyGid sku price }
            images { image { url } }
            metafields { key value }
          }
          shopifyProductCount
          shopifyProduct(shopifyId: "2") { vendor totalInventory templateSuffix }
        }
        GQL);

    $fixture = collect(file(bulkDataFixture()))->map(fn ($line) => json_decode($line, true));
    $product = $result['data']['shopifyProducts'][0] ?? null;

    expect($result)->not->toHaveKey('errors')
        ->and($result['data']['shopifyProducts'])->toHaveCount(1)
        ->and($product['shopifyGid'])->toBe('gid://shopify/Product/6656149192755')
        ->and($product['handle'])->toBe('product-6656149192755')
        ->and($product['totalInventory'])->toBe(26)
        ->and(array_column($product['options'], 'name'))->toBe(['Size', 'Colour', 'Style'])
        ->and($product['variants'])->toHaveCount($fixture->filter(fn ($item) => str_contains($item['id'], '/ProductVariant/'))->count())
        ->and($product['variants'][0]['shopifyGid'])->toStartWith('gid://shopify/ProductVariant/')
        ->and($product['images'])->toHaveCount($fixture->filter(fn ($item) => str_contains($item['id'], '/MediaImage/'))->count())
        ->and($product['metafields'])->not->toBeEmpty()
        // The draft product isn't live.
        ->and($result['data']['shopifyProductCount'])->toBe(2)
        ->and($result['data']['shopifyProduct'])->toBe(['vendor' => 'Jansport', 'totalInventory' => 0, 'templateSuffix' => null]);
});

it('only exposes products to schemas that can view them', function (array $scope, bool $visible) {
    $result = graphQL('{ shopifyProductCount }', $scope);

    if ($visible) {
        expect($result['data']['shopifyProductCount'])->toBe(2);
    } else {
        expect($result['errors'][0]['message'] ?? null)->toContain('shopifyProductCount');
    }
})->with([
    'with the scope' => [[Product::GQL_TYPE_NAME.':read'], true],
    'without it' => [[], false],
]);
