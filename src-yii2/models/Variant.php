<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\models;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\Data\Variant} instead. */
class_alias(\CraftCms\Shopify\Product\Data\Variant::class, 'craft\shopify\models\Variant');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Variant extends \CraftCms\Shopify\Product\Data\Variant
    {
    }
}
