<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\fieldlayoutelements;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\FieldLayoutElements\VariantsField} instead. */
class_alias(\CraftCms\Shopify\Product\FieldLayoutElements\VariantsField::class, 'craft\shopify\fieldlayoutelements\VariantsField');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class VariantsField extends \CraftCms\Shopify\Product\FieldLayoutElements\VariantsField
    {
    }
}
