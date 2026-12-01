<?php

/**
 * @link https://craftcms.com/
 *
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\linktypes;

use CraftCms\Shopify\Product\LinkTypes\ProductLinkType;

/** @deprecated in 9.0.0. Use {@see ProductLinkType} instead. */
class_alias(ProductLinkType::class, 'craft\shopify\linktypes\Product');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    class Product extends ProductLinkType {}
}
