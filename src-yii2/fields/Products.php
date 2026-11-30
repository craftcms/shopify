<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\fields;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\Fields\Products} instead. */
class_alias(\CraftCms\Shopify\Product\Fields\Products::class, 'craft\shopify\fields\Products');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Products extends \CraftCms\Shopify\Product\Fields\Products
    {
    }
}
