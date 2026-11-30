<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\collections;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\Collections\VariantCollection} instead. */
class_alias(\CraftCms\Shopify\Product\Collections\VariantCollection::class, 'craft\shopify\collections\VariantCollection');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class VariantCollection extends \CraftCms\Shopify\Product\Collections\VariantCollection
    {
    }
}
