<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Types;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Gql\Types\ObjectType;
use CraftCms\Cms\Support\Facades\Gql;
use GraphQL\Type\Definition\Type;

/**
 * A product image (Shopify `MediaImage`).
 *
 * @since 9.0.0
 */
class Image extends ObjectType
{
    public static function getName(): string
    {
        return 'ShopifyImage';
    }

    public static function getType(): Type
    {
        if ($type = GqlEntityRegistry::getEntity(self::getName())) {
            return $type;
        }

        return GqlEntityRegistry::createEntity(self::getName(), new self([
            'name' => static::getName(),
            'fields' => self::class . '::getFieldDefinitions',
            'description' => '',
        ]));
    }

    public static function getFieldDefinitions(): array
    {
        return Gql::prepareFieldDefinitions([
            'id' => [
                'name' => 'id',
                'type' => Type::string(),
                'description' => 'Shopify GID of the image.',
            ],
            'alt' => [
                'name' => 'alt',
                'type' => Type::string(),
                'description' => 'Alt text of the image.',
            ],
            'mediaContentType' => [
                'name' => 'mediaContentType',
                'type' => Type::string(),
                'description' => 'Media content type of the image.',
            ],
            'createdAt' => [
                'name' => 'createdAt',
                'type' => Type::string(),
                'description' => 'Created date of the image.',
            ],
            'updatedAt' => [
                'name' => 'updatedAt',
                'type' => Type::string(),
                'description' => 'Updated date of the image.',
            ],
            'image' => [
                'name' => 'image',
                'type' => GqlEntityRegistry::getOrCreate('ShopifyImage::image', fn() => new \GraphQL\Type\Definition\ObjectType([
                    'name' => 'ShopifyImageImage',
                    'fields' => [
                        'url' => [
                            'name' => 'url',
                            'type' => Type::string(),
                            'description' => 'URL of the image.',
                        ],
                        'altText' => [
                            'name' => 'altText',
                            'type' => Type::string(),
                            'description' => 'Alt text of the image.',
                        ],
                        'height' => [
                            'name' => 'height',
                            'type' => Type::int(),
                            'description' => 'Height of the image.',
                        ],
                        'width' => [
                            'name' => 'width',
                            'type' => Type::int(),
                            'description' => 'Width of the image.',
                        ],
                    ],
                ])),
            ],
        ], self::getName());
    }
}
