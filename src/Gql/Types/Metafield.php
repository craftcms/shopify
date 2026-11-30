<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Types;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Gql\Types\ObjectType;
use CraftCms\Cms\Support\Facades\Gql;
use GraphQL\Type\Definition\Type;

/**
 * A metafield, as a key and a JSON-encoded value.
 *
 * @since 9.0.0
 */
class Metafield extends ObjectType
{
    public static function getName(): string
    {
        return 'ShopifyMetafield';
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
            'key' => [
                'name' => 'key',
                'type' => Type::string(),
                'description' => 'The key of the metafield.',
            ],
            'value' => [
                'name' => 'value',
                'type' => Type::string(),
                'description' => 'The value of the metafield.',
            ],
        ], self::getName());
    }
}
