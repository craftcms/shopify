<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Database\Table as CraftTable;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Shopify\Product\FieldLayoutElements;
use Illuminate\Support\Facades\DB;

/**
 * Renames the stored Shopify product field layout elements to their Craft 6 class names.
 *
 * Based on core’s `migrate_entry_types` migration and #258’s `migrate_product_element_types`.
 */
return new class() extends Migration {
    private const array TYPES = [
        'craft\shopify\fieldlayoutelements\VariantsField' => FieldLayoutElements\VariantsField::class,
        'craft\shopify\fieldlayoutelements\OptionsField' => FieldLayoutElements\OptionsField::class,
        'craft\shopify\fieldlayoutelements\MediaField' => FieldLayoutElements\MediaField::class,
        'craft\shopify\fieldlayoutelements\MetafieldsField' => FieldLayoutElements\MetafieldsField::class,
    ];

    public function up(): void
    {
        foreach (DB::table(CraftTable::FIELDLAYOUTS)->whereNotNull('config')->lazyById() as $row) {
            $config = json_decode($row->config, flags: JSON_THROW_ON_ERROR);
            $updated = $this->updateConfig($config);

            if ($updated !== $config) {
                DB::table(CraftTable::FIELDLAYOUTS)->where('id', $row->id)->update([
                    'config' => json_encode($updated, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                ]);
            }
        }

        $projectConfig = app(ProjectConfig::class);
        $muteEvents = $projectConfig->muteEvents;
        $projectConfig->muteEvents = true;

        try {
            foreach ($projectConfig->get() ?? [] as $key => $config) {
                $updated = $this->updateConfig($config);

                if ($updated !== $config) {
                    $projectConfig->set($key, $updated);
                }
            }

            $projectConfig->saveModifiedConfigData();
        } finally {
            $projectConfig->muteEvents = $muteEvents;
        }
    }

    /**
     * Replaces old class names wherever they’re a value, keeping JSON objects as objects.
     */
    private function updateConfig(mixed $config): mixed
    {
        if (is_string($config)) {
            return self::TYPES[$config] ?? $config;
        }

        if (!is_array($config) && !$config instanceof stdClass) {
            return $config;
        }

        $values = array_map($this->updateConfig(...), (array)$config);

        if ($config instanceof stdClass) {
            return $values === (array)$config ? $config : (object)$values;
        }

        return $values;
    }

    /** Layouts saved since the upgrade can’t be told apart from migrated ones. */
    public function down(): void
    {
    }
};
