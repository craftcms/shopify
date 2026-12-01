<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Resolvers\Elements;

use BadMethodCallException;
use CraftCms\Cms\Element\ElementCollection;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Gql\Resolvers\ElementResolver;
use CraftCms\Shopify\Product\Elements\Product as ProductElement;
use CraftCms\Shopify\Product\Queries\ProductQuery;
use Override;

/**
 * Resolves the product queries and the Products field.
 *
 * @since 9.0.0
 */
class Product extends ElementResolver
{
    #[Override]
    public static function prepareQuery(mixed $source, array $arguments, ?string $fieldName = null): mixed
    {
        // If this is the beginning of a resolver chain, start fresh
        if ($source === null) {
            $query = ProductElement::find();
            // If not, get the prepared element query
        } else {
            $query = $source->$fieldName;
        }

        // If it's preloaded, it's preloaded.
        if (! $query instanceof ElementQueryInterface) {
            return $query;
        }

        foreach ($arguments as $key => $value) {
            try {
                $query->$key($value);
            } catch (BadMethodCallException $e) {
                if ($value !== null) {
                    throw $e;
                }
            }
        }

        if (! isset(GqlHelper::extractAllowedEntitiesFromSchema()[ProductElement::GQL_TYPE_NAME])) {
            return ElementCollection::empty();
        }

        /** @var ProductQuery $query */
        $query->withAll();

        return $query;
    }
}
