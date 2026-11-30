<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\Fields;

use CraftCms\Cms\Field\BaseRelationField;
use CraftCms\Cms\Gql\Gql as GqlService;
use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Shopify\Gql\Arguments\Elements\Product as ProductArguments;
use CraftCms\Shopify\Gql\Interfaces\Elements\Product as ProductInterface;
use CraftCms\Shopify\Gql\Resolvers\Elements\Product as ProductResolver;
use CraftCms\Shopify\Product\Elements\Product;
use GraphQL\Type\Definition\Type;
use Override;

use function CraftCms\Cms\t;

/**
 * A Shopify Products relation field.
 */
class Products extends BaseRelationField
{
    #[Override]
    public static function displayName(): string
    {
        return t('Shopify Products', category: 'shopify');
    }

    #[Override]
    public static function defaultSelectionLabel(): string
    {
        return t('Add a product', category: 'shopify');
    }

    public static function elementType(): string
    {
        return Product::class;
    }

    #[Override]
    public function getContentGqlType(): array
    {
        return [
            'name' => $this->handle,
            'type' => Type::listOf(ProductInterface::getType()),
            'args' => ProductArguments::getArguments(),
            'resolve' => ProductResolver::class . '::resolve',
            'complexity' => GqlHelper::relatedArgumentComplexity(GqlService::GRAPHQL_COMPLEXITY_EAGER_LOAD),
        ];
    }
}
