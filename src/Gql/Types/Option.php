<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Types;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Gql\Types\ObjectType;
use CraftCms\Cms\Support\Facades\Gql;
use GraphQL\Type\Definition\Type;

/**
 * A product option.
 *
 * @since 9.0.0
 */
class Option extends ObjectType
{
    public static function getName(): string
    {
        return 'ShopifyOption';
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
            ],
            'name' => [
                'name' => 'name',
                'type' => Type::string(),
            ],
            'position' => [
                'name' => 'position',
                'type' => Type::int(),
            ],
            'values' => [
                'name' => 'values',
                'type' => Type::listOf(Type::string()),
            ],
            'optionValues' => [
                'name' => 'optionValues',
                'type' => Type::listOf(GqlEntityRegistry::getOrCreate('ShopifyOptionOptionValue', fn() => new \GraphQL\Type\Definition\ObjectType([
                    'name' => 'ShopifyOptionOptionValue',
                    'fields' => [
                        'id' => [
                            'name' => 'id',
                            'type' => Type::string(),
                        ],
                        'name' => [
                            'name' => 'name',
                            'type' => Type::string(),
                        ],
                        'hasVariants' => [
                            'name' => 'hasVariants',
                            'type' => Type::boolean(),
                        ],
                    ],
                ]))),
            ],
        ], self::getName());
    }
}
