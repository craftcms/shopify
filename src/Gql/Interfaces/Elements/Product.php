<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Interfaces\Elements;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Gql\Interfaces\Element;
use CraftCms\Cms\Gql\Types\DateTime;
use CraftCms\Cms\Support\Facades\Gql;
use CraftCms\Cms\Support\Json;
use CraftCms\Shopify\Gql\Types\Generators\ProductType;
use CraftCms\Shopify\Gql\Types\Image;
use CraftCms\Shopify\Gql\Types\Metafield;
use CraftCms\Shopify\Gql\Types\Option;
use CraftCms\Shopify\Gql\Types\Variant;
use CraftCms\Shopify\Product\Elements\Product as ProductElement;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\Type;
use Override;

/**
 * The interface implemented by all products.
 *
 * @since 9.0.0
 */
class Product extends Element
{
    #[Override]
    public static function getTypeGenerator(): string
    {
        return ProductType::class;
    }

    #[Override]
    public static function getType(): Type
    {
        if ($type = GqlEntityRegistry::getEntity(self::getName())) {
            return $type;
        }

        $type = GqlEntityRegistry::createEntity(self::getName(), new InterfaceType([
            'name' => static::getName(),
            'fields' => self::class . '::getFieldDefinitions',
            'description' => 'This is the interface implemented by all products.',
            'resolveType' => self::class . '::resolveElementTypeName',
        ]));

        ProductType::generateTypes();

        return $type;
    }

    #[Override]
    public static function getName(): string
    {
        return 'ShopifyProductInterface';
    }

    #[Override]
    public static function getFieldDefinitions(): array
    {
        return Gql::prepareFieldDefinitions(array_merge(parent::getFieldDefinitions(), [
            'createdAt' => [
                'name' => 'createdAt',
                'type' => DateTime::getType(),
                'description' => 'The date the product was created in Shopify.',
            ],
            'publishedAt' => [
                'name' => 'publishedAt',
                'type' => DateTime::getType(),
                'description' => 'The date the product was published in Shopify.',
            ],
            'updatedAt' => [
                'name' => 'updatedAt',
                'type' => DateTime::getType(),
                'description' => 'The date the product was updated in Shopify.',
            ],
            'handle' => [
                'name' => 'handle',
                'type' => Type::string(),
                'description' => 'The product’s handle.',
            ],
            'descriptionHtml' => [
                'name' => 'descriptionHtml',
                'type' => Type::string(),
                'description' => 'The product’s description HTML in Shopify.',
            ],
            'productType' => [
                'name' => 'productType',
                'type' => Type::string(),
                'description' => 'The product’s type in Shopify.',
            ],
            'shopifyId' => [
                'name' => 'shopifyId',
                'type' => Type::string(),
                'description' => 'The product’s Shopify ID.',
            ],
            'shopifyGid' => [
                'name' => 'shopifyGid',
                'type' => Type::string(),
                'description' => 'The product’s Shopify GID.',
            ],
            'shopifyStatus' => [
                'name' => 'shopifyStatus',
                'type' => Type::string(),
                'description' => 'The product’s status in Shopify.',
            ],
            'vendor' => [
                'name' => 'vendor',
                'type' => Type::string(),
                'description' => 'The product’s vendor in Shopify.',
            ],
            'templateSuffix' => [
                'name' => 'templateSuffix',
                'type' => Type::string(),
                'description' => '',
            ],
            'totalInventory' => [
                'name' => 'totalInventory',
                'type' => Type::int(),
                'description' => 'The total inventory in Shopify.',
            ],
            'images' => [
                'name' => 'images',
                'type' => Type::listOf(Image::getType()),
                'description' => 'The product’s images in Shopify.',
            ],
            'tags' => [
                'name' => 'tags',
                'type' => Type::listOf(Type::string()),
                'description' => 'The product’s tags in Shopify.',
            ],
            'metafields' => [
                'name' => 'metafields',
                'type' => Type::listOf(Metafield::getType()),
                'description' => 'The product’s metafields in Shopify.',
                'resolve' => function(ProductElement $source) {
                    // Remap metafields to be an array of key/value pairs instead of an associative array
                    return collect($source->getMetafields())
                        // Ensure value is encoded as we aren't sure of its type
                        ->map(fn($value, $key) => ['key' => $key, 'value' => !is_string($value) ? Json::encode($value) : $value])
                        ->all();
                },
            ],
            'variants' => [
                'name' => 'variants',
                'type' => Type::listOf(Variant::getType()),
                'description' => 'The product’s variants in Shopify.',
            ],
            'options' => [
                'name' => 'options',
                'type' => Type::listOf(Option::getType()),
            ],
        ]), self::getName());
    }
}
