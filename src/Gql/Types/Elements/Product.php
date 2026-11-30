<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Types\Elements;

use CraftCms\Cms\Gql\Types\Elements\Element;
use CraftCms\Shopify\Gql\Interfaces\Elements\Product as ProductInterface;
use CraftCms\Shopify\Product\Elements\Product as ProductElement;
use GraphQL\Type\Definition\ResolveInfo;
use Override;

/**
 * The `ShopifyProduct` object type.
 *
 * @since 9.0.0
 */
class Product extends Element
{
    public function __construct(array $config)
    {
        $config['interfaces'] = [
            ProductInterface::getType(),
        ];

        parent::__construct($config);
    }

    #[Override]
    protected function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $resolveInfo): mixed
    {
        /** @var ProductElement $source */
        return match ($resolveInfo->fieldName) {
            // Core's condition builder treats `variants` as an eager-loading key, so read them from the product.
            'variants' => $source->getVariants(),
            default => parent::resolve($source, $arguments, $context, $resolveInfo),
        };
    }
}
