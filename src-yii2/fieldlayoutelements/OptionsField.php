<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\fieldlayoutelements;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\FieldLayoutElements\OptionsField} instead. */
class_alias(\CraftCms\Shopify\Product\FieldLayoutElements\OptionsField::class, 'craft\shopify\fieldlayoutelements\OptionsField');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class OptionsField extends \CraftCms\Shopify\Product\FieldLayoutElements\OptionsField
    {
    }
}
