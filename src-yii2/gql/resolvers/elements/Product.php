<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\gql\resolvers\elements;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Gql\Resolvers\Elements\Product} instead. */
class_alias(\CraftCms\Shopify\Gql\Resolvers\Elements\Product::class, 'craft\shopify\gql\resolvers\elements\Product');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Product extends \CraftCms\Shopify\Gql\Resolvers\Elements\Product
    {
    }
}
