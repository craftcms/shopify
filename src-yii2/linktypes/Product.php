<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\linktypes;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Product\LinkTypes\ProductLinkType} instead. */
class_alias(\CraftCms\Shopify\Product\LinkTypes\ProductLinkType::class, 'craft\shopify\linktypes\Product');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Product extends \CraftCms\Shopify\Product\LinkTypes\ProductLinkType
    {
    }
}
