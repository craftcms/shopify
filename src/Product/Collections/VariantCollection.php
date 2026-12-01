<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\Collections;

use CraftCms\Shopify\Api\Models\ShopifyData;
use CraftCms\Shopify\Product\Data\Variant;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Override;

/**
 * A collection of a product’s variants.
 *
 * @template TKey of array-key
 * @template TValue of Variant
 *
 * @extends Collection<TKey,TValue>
 */
class VariantCollection extends Collection
{
    /**
     * Creates a collection from variants, `ShopifyData` models or arrays of variant properties.
     *
     * @param  iterable<array-key, mixed>|null  $items  Variants, `ShopifyData` models, or arrays of variant properties
     * @param  mixed  ...$args
     * @return static
     */
    #[Override]
    public static function make($items = [], ...$args)
    {
        $variants = [];

        foreach ($items ?? [] as $key => $item) {
            $variants[$key] = match (true) {
                $item instanceof Variant => $item,
                $item instanceof ShopifyData => new Variant([
                    'id' => $item->id,
                    'shopifyGid' => $item->shopifyGid,
                    'shopifyId' => $item->shopifyId !== null ? (string) $item->shopifyId : null,
                    'type' => $item->type,
                    'parentId' => $item->parentId,
                    'dateCreated' => $item->dateCreated,
                    'dateUpdated' => $item->dateUpdated,
                    'uid' => $item->uid,
                    'data' => $item->data,
                ]),
                is_array($item) => new Variant($item),
                default => throw new InvalidArgumentException('Items must be arrays, ShopifyData instances, or Variant instances.'),
            };
        }

        /** @var static $collection */
        $collection = parent::make($variants, ...$args);

        return $collection;
    }

    /**
     * Returns the cheapest variant in the collection.
     */
    public function cheapest(): ?Variant
    {
        $variant = $this->sortBy('price')->first();

        return $variant instanceof Variant ? $variant : null;
    }
}
