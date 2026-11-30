<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\gql\interfaces\elements;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Gql\Interfaces\Elements\Product} instead. */
class_alias(\CraftCms\Shopify\Gql\Interfaces\Elements\Product::class, 'craft\shopify\gql\interfaces\elements\Product');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Product extends \CraftCms\Shopify\Gql\Interfaces\Elements\Product
    {
    }
}
