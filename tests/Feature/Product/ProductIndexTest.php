<?php

declare(strict_types=1);

use CraftCms\Cms\User\Elements\User;
use CraftCms\Shopify\Product\Elements\Product;

/*
 * The control panel sorts by a column's attribute name, such as `title`, and Craft matches it against each sort
 * option's `attribute`, falling back to its `orderBy`. The default order (newest first: Charlie, Alpha, Bravo)
 * differs from every expected order, so an ignored sort fails.
 */
it('sorts the product index by each Shopify column', function (string $attribute, string $direction, array $expected) {
    syncProduct(1, ['title' => 'Bravo', 'status' => 'DRAFT']);
    syncProduct(2, ['title' => 'Alpha', 'status' => 'ACTIVE']);
    syncProduct(3, ['title' => 'Charlie', 'status' => 'ARCHIVED']);
    $this->actingAs(User::find()->username('craftcms')->one());

    $response = $this->postJson('/admin/actions/element-indexes/get-elements', [
        'elementType' => Product::class,
        'source' => '*',
        'context' => 'index',
        'criteria' => ['status' => null],
        'viewState' => ['mode' => 'table', 'order' => $attribute, 'sort' => $direction],
    ])->assertOk();

    preg_match_all('/data-title="(Alpha|Bravo|Charlie)"/', (string) $response->json('html'), $titles);

    expect($titles[1])->toBe($expected);
})->with([
    'title, ascending' => ['title', 'asc', ['Alpha', 'Bravo', 'Charlie']],
    'title, descending' => ['title', 'desc', ['Charlie', 'Bravo', 'Alpha']],
    'Shopify status, ascending' => ['shopifyStatus', 'asc', ['Alpha', 'Charlie', 'Bravo']],
    'Shopify status, descending' => ['shopifyStatus', 'desc', ['Bravo', 'Charlie', 'Alpha']],
]);
