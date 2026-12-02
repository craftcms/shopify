<?php

declare(strict_types=1);

use CraftCms\Cms\FieldLayout\FieldLayoutElementContext;
use CraftCms\Cms\Search\Search;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiResolver;
use CraftCms\Shopify\Product\Elements\Product;
use CraftCms\Shopify\Product\FieldLayoutElements\OptionsField;
use Illuminate\Support\Facades\DB;

/*
 * A product's options are stored only in its `shopify_data` row and read back through the generated `options` column,
 * which is JSON text on MySQL and MariaDB, and extracted from `jsonb` on Postgres.
 */

const SHIRT_GID = 'gid://shopify/Product/6656149192755';

/**
 * The options as Shopify sent them in the fixture.
 */
function fixtureOptions(): array
{
    return json_decode(file(bulkDataFixture())[0], true)['options'];
}

/**
 * One option with one value no variant uses, as Shopify sends options that are kept after their variants are deleted.
 */
function mugOptions(): array
{
    return [[
        'id' => 'gid://shopify/ProductOption/2',
        'name' => 'Material',
        'position' => 1,
        'values' => ['Ceramic', 'Enamel'],
        'optionValues' => [
            ['id' => 'gid://shopify/ProductOptionValue/21', 'name' => 'Ceramic', 'hasVariants' => true],
            ['id' => 'gid://shopify/ProductOptionValue/22', 'name' => 'Enamel', 'hasVariants' => false],
        ],
    ]];
}

/**
 * Sorts every array's keys, so options can be compared strictly although Postgres and MySQL reorder JSON object keys.
 */
function sortedKeys(array $value): array
{
    if (! array_is_list($value)) {
        ksort($value);
    }

    return array_map(fn ($item) => is_array($item) ? sortedKeys($item) : $item, $value);
}

beforeEach(function () {
    storeShopifyData(bulkDataFixture());
    $this->shirt = syncProduct(6656149192755);
    $this->mug = syncProduct(2, ['options' => mugOptions()]);
    $this->giftCard = syncProduct(3, ['options' => []]);
});

it('reads the options from the data row, in Shopify’s order', function () {
    $products = Product::find()->orderBy('shopifyId')->all();

    expect(sortedKeys($products[0]->getOptions()))->toBe(sortedKeys(mugOptions()))
        ->and($products[1]->getOptions())->toBe([])
        ->and(sortedKeys($products[2]->getOptions()))->toBe(sortedKeys(fixtureOptions()))
        ->and(array_column($products[2]->getOptions(), 'name'))->toBe(['Size', 'Colour', 'Style']);
});

it('finds products by option value with search, as the README suggests', function (string $search, array $expected) {
    // MySQL's full-text index only sees committed rows, and each test runs in a transaction.
    if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
        app(Search::class)->useFullText = false;
    }

    foreach ([$this->shirt, $this->mug, $this->giftCard] as $product) {
        app(Search::class)->indexElementAttributes($product);
    }

    $ids = Product::find()->search($search)->orderBy('shopifyId')->pluck('shopifyId')->map(fn ($id) => (int) $id)->all();

    expect($ids)->toBe($expected);
})->with([
    'a value' => ['Enamel', [2]],
    'a partial value' => ['*Sleeve*', [6656149192755]],
    'a value on one product only' => ['Ceramic', [2]],
    'no match' => ['Cotton', []],
]);

it('exposes the options and each variant’s selected options in GraphQL', function () {
    $result = graphQL(<<<'GQL'
        {
          shopifyProducts(orderBy: "shopifyId") {
            shopifyId
            options { id name position values optionValues { id name hasVariants } }
            variants { selectedOptions { name value } }
          }
        }
        GQL);

    [$mug, $giftCard, $shirt] = $result['data']['shopifyProducts'];
    $firstVariant = collect(file(bulkDataFixture()))->map(fn ($line) => json_decode($line, true))
        ->first(fn ($item) => str_contains($item['id'], '/ProductVariant/'));

    expect($result)->not->toHaveKey('errors')
        ->and(sortedKeys($mug['options']))->toBe(sortedKeys(mugOptions()))
        ->and($giftCard['options'])->toBe([])
        ->and(sortedKeys($shirt['options']))->toBe(sortedKeys(fixtureOptions()))
        ->and($shirt['variants'][0]['selectedOptions'])->toBe($firstVariant['selectedOptions']);
});

it('lists each option value on the edit screen, and whether a variant uses it', function () {
    $rows = function (Product $product): array {
        $context = new UiContext;
        $node = new OptionsField(['uid' => 'options'])->uiNode(new FieldLayoutElementContext($product, $context));
        $payload = json_decode(json_encode(app(UiResolver::class)->resolve(Ui::make([$node]), $context)), true);

        // The table node's rows, wherever the resolver put them.
        $find = function (array $data) use (&$find): ?array {
            foreach ($data as $key => $value) {
                if ($key === 'rows' && is_array($value)) {
                    return $value;
                }
                if (is_array($value) && ($found = $find($value)) !== null) {
                    return $found;
                }
            }

            return null;
        };

        return array_map(
            fn (array $row) => [$row['option'], $row['value'], $row['hasVariants'] !== ''],
            $find($payload) ?? [],
        );
    };

    expect($rows(Product::find()->shopifyId(2)->one()))->toBe([
        ['Material', 'Ceramic', true],
        ['', 'Enamel', false],
    ])
        ->and($rows(Product::find()->shopifyId(3)->one()))->toBe([])
        ->and(array_column($rows(Product::find()->shopifyId(6656149192755)->one()), 0))
        ->toBe(['Size', '', '', '', '', '', '', 'Colour', '', '', '', 'Style', '']);
});

it('shows the option names in the index column, with their values on hover', function () {
    $html = (string) Product::find()->shopifyId(2)->one()->getAttributeHtml('options');

    expect($html)->toBe('<span title="Material option values: Ceramic, Enamel">Material</span>');
});
