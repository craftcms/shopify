<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Database\Table as CraftTable;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Shopify\Product\Fields\Products;
use Illuminate\Support\Facades\DB;

/**
 * Renames the stored Shopify Products field type to its Craft 6 class name.
 *
 * Based on core’s `migrate_field_types` migration.
 */
return new class() extends Migration {
    private const string OLD_TYPE = 'craft\shopify\fields\Products';

    public function up(): void
    {
        DB::table(CraftTable::FIELDS)
            ->where('type', self::OLD_TYPE)
            ->update(['type' => Products::class]);

        $projectConfig = app(ProjectConfig::class);
        $muteEvents = $projectConfig->muteEvents;
        $projectConfig->muteEvents = true;

        try {
            $fieldConfigs = $projectConfig->find(fn(array $item) => ($item['type'] ?? null) === self::OLD_TYPE);

            foreach (array_keys($fieldConfigs) as $path) {
                $projectConfig->set("$path.type", Products::class);
            }

            $projectConfig->saveModifiedConfigData();
        } finally {
            $projectConfig->muteEvents = $muteEvents;
        }
    }

    public function down(): void
    {
        DB::table(CraftTable::FIELDS)
            ->where('type', Products::class)
            ->update(['type' => self::OLD_TYPE]);
    }
};
