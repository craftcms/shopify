<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Table as CraftTable;
use CraftCms\Cms\FieldLayout\LayoutElements\Heading;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Str;
use CraftCms\Shopify\Api\Models\ShopifyData;
use CraftCms\Shopify\Database\Table;
use CraftCms\Shopify\Plugin;
use CraftCms\Shopify\Product\Conditions\ProductCondition;
use CraftCms\Shopify\Product\Conditions\VendorConditionRule;
use CraftCms\Shopify\Product\Elements\Product;
use CraftCms\Shopify\Product\FieldLayoutElements\MetafieldsField;
use CraftCms\Shopify\Product\FieldLayoutElements\VariantsField;
use CraftCms\Shopify\Product\Fields\Products;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function runMigration(string $name): void
{
    (require dirname(__DIR__, 2)."/database/migrations/$name.php")->up();
}

/**
 * A field layout and a Products field as Shopify 8 saved them, in the database and the project config.
 */
function seedShopify8Config(): array
{
    $condition = [
        'class' => 'craft\shopify\elements\conditions\products\ProductCondition',
        'conditionRules' => [
            ['class' => 'craft\shopify\elements\conditions\products\VendorConditionRule', 'operator' => 'in', 'values' => ['Jansport']],
        ],
    ];
    $layout = [
        'tabs' => [[
            'name' => 'Shopify',
            'elements' => [
                ['type' => 'craft\shopify\fieldlayoutelements\VariantsField', 'uid' => Str::uuid()->toString()],
                ['type' => 'craft\shopify\fieldlayoutelements\MetafieldsField', 'uid' => Str::uuid()->toString()],
                ['type' => 'craft\fieldlayoutelements\Heading', 'heading' => 'Details', 'uid' => Str::uuid()->toString()],
            ],
        ]],
    ];
    $now = now()->format('Y-m-d H:i:s');

    $layoutId = DB::table(CraftTable::FIELDLAYOUTS)->insertGetId([
        'type' => 'craft\shopify\elements\Product',
        'config' => json_encode($layout),
        'dateCreated' => $now,
        'dateUpdated' => $now,
        'uid' => Str::uuid()->toString(),
    ]);

    $fieldUid = Str::uuid()->toString();
    // Shopify 8 stored the selection condition JSON-encoded inside the settings.
    $settings = ['selectionCondition' => json_encode($condition), 'maxRelations' => 1];
    $fieldId = DB::table(CraftTable::FIELDS)->insertGetId([
        'name' => 'Related products',
        'handle' => 'relatedProducts',
        'type' => 'craft\shopify\fields\Products',
        'settings' => json_encode($settings),
        'dateCreated' => $now,
        'dateUpdated' => $now,
        'uid' => $fieldUid,
    ]);

    $projectConfig = app(ProjectConfig::class);
    $projectConfig->muteEvents = true;
    $projectConfig->set("fields.$fieldUid", ['name' => 'Related products', 'handle' => 'relatedProducts', 'type' => 'craft\shopify\fields\Products', 'settings' => $settings]);
    $projectConfig->set(Plugin::PC_PATH_PRODUCT_FIELD_LAYOUTS, ['layout-uid' => $layout]);
    $projectConfig->set('elementSources.craft\shopify\elements\Product', [['type' => 'native', 'key' => '*']]);
    $projectConfig->saveModifiedConfigData();
    $projectConfig->muteEvents = false;

    return [$layoutId, $fieldId, $fieldUid];
}

it('renames the Shopify 8 class names everywhere Craft stores them', function () {
    $product = syncProduct(1);
    DB::table(CraftTable::ELEMENTS)->where('id', $product->id)->update(['type' => 'craft\shopify\elements\Product']);
    [$layoutId, $fieldId, $fieldUid] = seedShopify8Config();

    runMigration('2026_11_25_000001_migrate_product_element_types');
    runMigration('2026_11_30_000000_migrate_products_field_type');
    runMigration('2026_11_30_000001_migrate_field_layout_element_types');
    runMigration('2026_12_02_000000_migrate_core_layout_elements_in_product_field_layout');

    $layout = DB::table(CraftTable::FIELDLAYOUTS)->find($layoutId);
    $field = DB::table(CraftTable::FIELDS)->find($fieldId);
    $condition = json_decode(json_decode($field->settings, true)['selectionCondition'], true);
    $projectConfig = app(ProjectConfig::class);

    expect(DB::table(CraftTable::ELEMENTS)->where('id', $product->id)->value('type'))->toBe(Product::class)
        ->and($layout->type)->toBe(Product::class)
        // Core's own migration renames core elements in the fieldlayouts table.
        ->and(array_column(json_decode($layout->config, true)['tabs'][0]['elements'], 'type'))->toBe([VariantsField::class, MetafieldsField::class, 'craft\fieldlayoutelements\Heading'])
        ->and($field->type)->toBe(Products::class)
        ->and($condition['class'])->toBe(ProductCondition::class)
        ->and($condition['conditionRules'][0]['class'])->toBe(VendorConditionRule::class)
        ->and($projectConfig->get("fields.$fieldUid.type"))->toBe(Products::class)
        ->and(json_decode($projectConfig->get("fields.$fieldUid.settings.selectionCondition"), true)['class'])->toBe(ProductCondition::class)
        ->and(array_column($projectConfig->get(Plugin::PC_PATH_PRODUCT_FIELD_LAYOUTS.'.layout-uid.tabs.0.elements'), 'type'))->toBe([VariantsField::class, MetafieldsField::class, Heading::class])
        ->and($projectConfig->get(Plugin::PC_PATH_PRODUCT_FIELD_LAYOUTS.'.layout-uid.tabs.0.elements.2.heading'))->toBe('Details')
        ->and($projectConfig->get('elementSources'))->toHaveKey(Product::class)
        ->and($projectConfig->get('elementSources'))->not->toHaveKey('craft\shopify\elements\Product')
        // The migrated product loads as a Craft 6 element.
        ->and(Product::find()->id($product->id)->one()?->shopifyGid)->toBe('gid://shopify/Product/1');
});

it('keeps index sources already saved under the new class name', function () {
    $projectConfig = app(ProjectConfig::class);
    $projectConfig->muteEvents = true;
    $projectConfig->set('elementSources', [
        'craft\shopify\elements\Product' => [['type' => 'native', 'key' => 'old']],
        Product::class => [['type' => 'native', 'key' => 'new']],
    ]);
    $projectConfig->saveModifiedConfigData();
    $projectConfig->muteEvents = false;

    runMigration('2026_11_25_000001_migrate_product_element_types');

    expect($projectConfig->get('elementSources.'.Product::class.'.0.key'))->toBe('new')
        ->and($projectConfig->get('elementSources'))->toHaveKey('craft\shopify\elements\Product');
});

/*
 * Before 9.0.0.5, MySQL and MariaDB stored JSON null as the string `null` in the generated columns, and a product
 * whose `totalInventory` was null failed to save. SQLite and Postgres were never affected, so the migration does
 * nothing there and this only runs on MySQL and MariaDB. The ALTERs commit the test's transaction, so it cleans up
 * after itself.
 */
describe('the 9.0.0.5 generated column migration', function () {
    beforeEach(function () {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Only MySQL and MariaDB stored JSON null as `null`.');
        }

        // Recreate the columns as 9.0.0 to 9.0.0.4 installed them.
        $changes = [];
        foreach (['templateSuffix' => 'varchar(255)', 'totalInventory' => 'int'] as $column => $type) {
            $value = "JSON_UNQUOTE(JSON_EXTRACT(`data`, '$.\"$column\"'))";
            $value = $column === 'totalInventory' ? "CAST($value AS SIGNED)" : $value;
            $changes[] = "MODIFY COLUMN `$column` $type GENERATED ALWAYS AS ($value) STORED";
        }
        DB::statement('ALTER TABLE '.DB::getQueryGrammar()->wrapTable(Table::DATA).' '.implode(', ', $changes));
    });

    afterEach(function () {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            ShopifyData::query()->where('shopifyGid', 'like', 'gid://shopify/Product/9005%')->delete();
            runMigration('2026_12_01_000000_store_json_null_as_null_in_data_columns');
        }
    });

    it('stores JSON null as NULL, so products without a template suffix or inventory save', function () {
        $store = fn (int $id) => ShopifyData::query()->create([
            'shopifyGid' => "gid://shopify/Product/$id",
            'type' => 'Product',
            'data' => ['id' => "gid://shopify/Product/$id", 'templateSuffix' => null, 'totalInventory' => null],
        ]);

        // A product synced before the upgrade, with its template suffix stored as the string `null`.
        $existingData = ['id' => 'gid://shopify/Product/90050', 'templateSuffix' => null, 'totalInventory' => 5, 'vendor' => 'Jansport'];
        ShopifyData::query()->create(['shopifyGid' => 'gid://shopify/Product/90050', 'type' => 'Product', 'data' => $existingData]);
        $existing = fn () => DB::table(Table::DATA)->where('shopifyGid', 'gid://shopify/Product/90050')->first();

        expect($existing()->templateSuffix)->toBe('null')
            ->and(fn () => $store(90051))->toThrow(QueryException::class);

        runMigration('2026_12_01_000000_store_json_null_as_null_in_data_columns');
        $store(90052);

        $columns = collect(Schema::getColumns(Table::DATA))->keyBy('name');
        $row = DB::table(Table::DATA)->where('shopifyGid', 'gid://shopify/Product/90052')->first();

        expect($existing())
            ->templateSuffix->toBeNull()
            ->totalInventory->toBe(5)
            ->vendor->toBe('Jansport')
            ->and(json_decode($existing()->data, true))->toEqualCanonicalizing($existingData)
            ->and($row->templateSuffix)->toBeNull()
            ->and($row->totalInventory)->toBeNull()
            ->and(strtolower($columns['templateSuffix']['generation']['expression']))->toContain('json_type')
            ->and(strtolower($columns['totalInventory']['generation']['expression']))->toContain('json_type')
            // The columns keep their types.
            ->and($columns['totalInventory']['type_name'])->toBe('int');
    });
});
