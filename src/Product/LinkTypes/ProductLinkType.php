<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\LinkTypes;

use CraftCms\Cms\Field\LinkTypes\BaseElementLinkType;
use CraftCms\Shopify\Product\Elements\Product;
use Override;

/**
 * The Shopify product link type for Link fields.
 */
class ProductLinkType extends BaseElementLinkType
{
    #[Override]
    protected static function elementType(): string
    {
        return Product::class;
    }

    #[Override]
    public static function displayName(): string
    {
        return Product::lowerDisplayName();
    }
}
