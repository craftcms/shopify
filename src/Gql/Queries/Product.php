<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Queries;

use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Gql\Queries\Query;
use CraftCms\Shopify\Gql\Arguments\Elements\Product as ProductArguments;
use CraftCms\Shopify\Gql\Interfaces\Elements\Product as ProductInterface;
use CraftCms\Shopify\Gql\Resolvers\Elements\Product as ProductResolver;
use CraftCms\Shopify\Product\Elements\Product as ProductElement;
use GraphQL\Type\Definition\Type;
use Override;

/**
 * The `shopifyProducts`, `shopifyProductCount` and `shopifyProduct` queries.
 *
 * @since 9.0.0
 */
class Product extends Query
{
    #[Override]
    public static function getQueries(bool $checkToken = true): array
    {
        if ($checkToken && !isset(GqlHelper::extractAllowedEntitiesFromSchema()[ProductElement::GQL_TYPE_NAME])) {
            return [];
        }

        return [
            'shopifyProducts' => [
                'type' => Type::listOf(ProductInterface::getType()),
                'args' => ProductArguments::getArguments(),
                'resolve' => ProductResolver::class . '::resolve',
                'description' => 'This query is used to query for products.',
            ],
            'shopifyProductCount' => [
                'type' => Type::nonNull(Type::int()),
                'args' => ProductArguments::getArguments(),
                'resolve' => ProductResolver::class . '::resolveCount',
                'description' => 'This query is used to return the number of products.',
            ],
            'shopifyProduct' => [
                'type' => ProductInterface::getType(),
                'args' => ProductArguments::getArguments(),
                'resolve' => ProductResolver::class . '::resolveOne',
                'description' => 'This query is used to query for a product.',
            ],
        ];
    }
}
