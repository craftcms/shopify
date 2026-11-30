<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\gql\types\generators;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Gql\Types\Generators\ProductType} instead. */
class_alias(\CraftCms\Shopify\Gql\Types\Generators\ProductType::class, 'craft\shopify\gql\types\generators\ProductType');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class ProductType extends \CraftCms\Shopify\Gql\Types\Generators\ProductType
    {
    }
}
