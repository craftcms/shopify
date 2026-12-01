<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\tests\unit\elements;

use Codeception\Test\Unit;
use Craft;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use craft\shopify\db\Table;
use craft\shopify\elements\conditions\products\ShopifyStatusConditionRule;
use craft\shopify\elements\Product;
use craft\shopify\Plugin;
use UnitTester;

/**
 * @group elements
 */
class ProductQueryTest extends Unit
{
    public UnitTester $tester;

    /**
     * Shopify status for each product created in _before(), keyed by GID.
     */
    private const PRODUCTS = [
        'gid://shopify/Product/1001' => 'ACTIVE',
        'gid://shopify/Product/1002' => 'DRAFT',
        'gid://shopify/Product/1003' => 'ARCHIVED',
    ];

    protected function _before(): void
    {
        parent::_before();

        foreach (self::PRODUCTS as $gid => $status) {
            // Product queries inner-join the `shopify_data` row, which holds the status as Shopify sends it.
            Craft::$app->getDb()->createCommand()->insert(Table::DATA, [
                'shopifyGid' => $gid,
                'type' => 'Product',
                'data' => ['id' => $gid, 'title' => $gid, 'status' => $status, 'tags' => [], 'options' => []],
                'dateCreated' => Db::prepareDateForDb('now'),
                'dateUpdated' => Db::prepareDateForDb('now'),
                'uid' => StringHelper::UUID(),
            ])->execute();

            Plugin::getInstance()->getProducts()->createOrUpdateProduct([
                'id' => $gid,
                'title' => $gid,
                'descriptionHtml' => null,
                'createdAt' => '2026-01-01T00:00:00Z',
                'handle' => null,
                'options' => [],
                'productType' => null,
                'publishedAt' => '2026-01-01T00:00:00Z',
                'status' => $status,
                'tags' => [],
                'templateSuffix' => null,
                'updatedAt' => '2026-01-01T00:00:00Z',
                'vendor' => null,
            ]);
        }
    }

    /**
     * @dataProvider shopifyStatusProvider
     */
    public function testShopifyStatusIgnoresCase(mixed $shopifyStatus, array $expected): void
    {
        $statuses = Product::find()
            ->shopifyGid(array_keys(self::PRODUCTS))
            ->shopifyStatus($shopifyStatus)
            ->status(null)
            ->collect()
            ->map(fn(Product $product) => self::PRODUCTS[$product->shopifyGid])
            ->sort()
            ->values()
            ->all();

        self::assertSame($expected, $statuses);
    }

    public static function shopifyStatusProvider(): array
    {
        return [
            'uppercase' => ['ARCHIVED', ['ARCHIVED']],
            'lowercase' => ['archived', ['ARCHIVED']],
            'mixed case' => ['Draft', ['DRAFT']],
            'list' => [['active', 'Archived'], ['ACTIVE', 'ARCHIVED']],
            'comma-separated list' => ['active, draft', ['ACTIVE', 'DRAFT']],
            'not' => ['not archived', ['ACTIVE', 'DRAFT']],
            'not list' => [['not', 'active', 'draft'], ['ARCHIVED']],
        ];
    }

    public function testGetStatusReflectsShopifyStatus(): void
    {
        self::assertSame([
            'ACTIVE' => Product::STATUS_LIVE,
            'DRAFT' => Product::STATUS_SHOPIFY_DRAFT,
            'ARCHIVED' => Product::STATUS_SHOPIFY_ARCHIVED,
        ], $this->_statusesByShopifyStatus());

        // Disabling a product overrides its Shopify status
        $draft = Product::find()->shopifyGid('gid://shopify/Product/1002')->status(null)->one();
        $draft->enabled = false;
        self::assertTrue(Craft::$app->getElements()->saveElement($draft));

        self::assertSame(Product::STATUS_DISABLED, $this->_statusesByShopifyStatus()['DRAFT']);
    }

    /**
     * @dataProvider shopifyStatusConditionRuleProvider
     */
    public function testShopifyStatusConditionRuleMatchesElementsLikeItsQuery(string $operator, string $value, array $expected): void
    {
        $rule = new ShopifyStatusConditionRule();
        $rule->operator = $operator;
        $rule->setValues([$value]);

        $query = Product::find()->shopifyGid(array_keys(self::PRODUCTS))->status(null);
        $matched = $query->collect()
            ->filter(fn(Product $product) => $rule->matchElement($product))
            ->map(fn(Product $product) => self::PRODUCTS[$product->shopifyGid])
            ->sort()
            ->values()
            ->all();

        $rule->modifyQuery($query);
        $queried = $query->collect()
            ->map(fn(Product $product) => self::PRODUCTS[$product->shopifyGid])
            ->sort()
            ->values()
            ->all();

        self::assertSame($expected, $matched, 'matchElement()');
        self::assertSame($expected, $queried, 'modifyQuery()');
    }

    public static function shopifyStatusConditionRuleProvider(): array
    {
        return [
            'is active' => ['in', Product::SHOPIFY_STATUS_ACTIVE, ['ACTIVE']],
            'is draft' => ['in', Product::SHOPIFY_STATUS_DRAFT, ['DRAFT']],
            'is archived' => ['in', Product::SHOPIFY_STATUS_ARCHIVED, ['ARCHIVED']],
            'is not active' => ['ni', Product::SHOPIFY_STATUS_ACTIVE, ['ARCHIVED', 'DRAFT']],
            'is not draft' => ['ni', Product::SHOPIFY_STATUS_DRAFT, ['ACTIVE', 'ARCHIVED']],
            'is not archived' => ['ni', Product::SHOPIFY_STATUS_ARCHIVED, ['ACTIVE', 'DRAFT']],
        ];
    }

    /**
     * @return array<string, string|null> Each product's element status, keyed by its Shopify status
     */
    private function _statusesByShopifyStatus(): array
    {
        $statuses = [];
        foreach (self::PRODUCTS as $gid => $shopifyStatus) {
            $statuses[$shopifyStatus] = Product::find()->shopifyGid($gid)->status(null)->one()?->getStatus();
        }
        return $statuses;
    }
}
