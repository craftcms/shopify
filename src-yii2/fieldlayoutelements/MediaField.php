<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\fieldlayoutelements;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\FieldLayoutElements\MediaField} instead. */
class_alias(\CraftCms\Shopify\Product\FieldLayoutElements\MediaField::class, 'craft\shopify\fieldlayoutelements\MediaField');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class MediaField extends \CraftCms\Shopify\Product\FieldLayoutElements\MediaField
    {
    }
}
