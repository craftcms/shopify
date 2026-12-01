<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Types\Generators;

use CraftCms\Cms\Gql\Contracts\GeneratorInterface;
use CraftCms\Cms\Gql\Contracts\SingleGeneratorInterface;
use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Gql\Types\Generators\Generator;
use CraftCms\Cms\Gql\Types\ObjectType;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Gql;
use CraftCms\Shopify\Gql\Interfaces\Elements\Product as ProductInterface;
use CraftCms\Shopify\Gql\Types\Elements\Product;
use CraftCms\Shopify\Product\Elements\Product as ProductElement;

/**
 * Generates the `ShopifyProduct` object type, with the custom fields from the product field layout.
 *
 * @since 9.0.0
 */
class ProductType extends Generator implements GeneratorInterface, SingleGeneratorInterface
{
    /**
     * @return array<string, ObjectType>
     */
    public static function generateTypes(mixed $context = null): array
    {
        $type = static::generateType($context);

        return [$type->name => $type];
    }

    public static function generateType(mixed $context): ObjectType
    {
        return GqlEntityRegistry::getOrCreate(ProductElement::GQL_TYPE_NAME, fn () => new Product([
            'name' => ProductElement::GQL_TYPE_NAME,
            'fields' => function () use ($context) {
                $context ??= Fields::getLayoutByType(ProductElement::class);
                $contentFieldGqlTypes = self::getContentFields($context);
                $productFields = array_merge(ProductInterface::getFieldDefinitions(), $contentFieldGqlTypes);

                return Gql::prepareFieldDefinitions($productFields, ProductElement::GQL_TYPE_NAME);
            },
        ]));
    }
}
