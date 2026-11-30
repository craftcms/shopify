<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\fieldlayoutelements;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\FieldLayoutElements\MetafieldsField} instead. */
class_alias(\CraftCms\Shopify\Product\FieldLayoutElements\MetafieldsField::class, 'craft\shopify\fieldlayoutelements\MetafieldsField');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class MetafieldsField extends \CraftCms\Shopify\Product\FieldLayoutElements\MetafieldsField
    {
    }
}
