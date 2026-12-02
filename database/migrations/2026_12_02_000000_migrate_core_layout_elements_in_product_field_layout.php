<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\FieldLayout\LayoutElements;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Shopify\Plugin;

/**
 * Renames Craft 5’s layout element classes, such as custom fields and headings, in the product field layout’s
 * project config.
 *
 * Core’s `migrate_field_layout_element_types` migration renames them in the `fieldlayouts` table, and in project
 * config only under `fieldLayout` and `fieldLayouts` keys, so it skips `shopify.productFieldLayout`. Without the
 * Yii 2 adapter, Craft 6 can’t load the old classes, so applying that project config dropped the elements from the
 * layout. The map is core’s, plus `Template`, which core leaves out.
 */
return new class extends Migration
{
    private const array TYPES = [
        'craft\fieldlayoutelements\CustomField' => LayoutElements\CustomField::class,
        'craft\fieldlayoutelements\Heading' => LayoutElements\Heading::class,
        'craft\fieldlayoutelements\HorizontalRule' => LayoutElements\HorizontalRule::class,
        'craft\fieldlayoutelements\LineBreak' => LayoutElements\LineBreak::class,
        'craft\fieldlayoutelements\Markdown' => LayoutElements\Markdown::class,
        'craft\fieldlayoutelements\Template' => LayoutElements\Template::class,
        'craft\fieldlayoutelements\TextareaField' => LayoutElements\TextareaField::class,
        'craft\fieldlayoutelements\TextField' => LayoutElements\TextField::class,
        'craft\fieldlayoutelements\Tip' => LayoutElements\Tip::class,
        'craft\fieldlayoutelements\TitleField' => LayoutElements\TitleField::class,
    ];

    public function up(): void
    {
        $projectConfig = app(ProjectConfig::class);
        $layouts = $projectConfig->get(Plugin::PC_PATH_PRODUCT_FIELD_LAYOUTS) ?? [];
        $updated = $layouts;

        foreach ($updated as $layoutUid => $layout) {
            foreach ($layout['tabs'] ?? [] as $tabKey => $tab) {
                foreach ($tab['elements'] ?? [] as $elementKey => $element) {
                    if (isset($element['type'], self::TYPES[$element['type']])) {
                        $updated[$layoutUid]['tabs'][$tabKey]['elements'][$elementKey]['type'] = self::TYPES[$element['type']];
                    }
                }
            }
        }

        if ($updated === $layouts) {
            return;
        }

        $muteEvents = $projectConfig->muteEvents;
        $projectConfig->muteEvents = true;

        try {
            $projectConfig->set(Plugin::PC_PATH_PRODUCT_FIELD_LAYOUTS, $updated);
            $projectConfig->saveModifiedConfigData();
        } finally {
            $projectConfig->muteEvents = $muteEvents;
        }
    }

    /** Layouts saved since the upgrade can’t be told apart from migrated ones. */
    public function down(): void {}
};
