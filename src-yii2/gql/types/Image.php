<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\gql\types;

/** @deprecated in 9.0.0. Use {@see \CraftCms\Shopify\Gql\Types\Image} instead. */
class_alias(\CraftCms\Shopify\Gql\Types\Image::class, 'craft\shopify\gql\types\Image');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Image extends \CraftCms\Shopify\Gql\Types\Image
    {
    }
}
