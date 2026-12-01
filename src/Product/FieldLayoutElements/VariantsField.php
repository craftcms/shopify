<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\FieldLayoutElements;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Shopify\Product\Data\Variant;
use CraftCms\Shopify\Product\Elements\Product;
use Override;

use function CraftCms\Cms\t;

/**
 * Shows a product’s variants on its edit screen, with links to edit them in Shopify.
 */
class VariantsField extends BaseTableField
{
    #[Override]
    public string $attribute = 'variants';

    #[Override]
    protected function defaultLabel(?ElementInterface $element = null, bool $static = false): ?string
    {
        return t('Variants', category: 'shopify');
    }

    #[Override]
    protected function columns(): array
    {
        return [
            ['key' => 'title', 'label' => t('Variant', category: 'shopify')],
            ['key' => 'sku', 'label' => t('SKU', category: 'shopify')],
            ['key' => 'price', 'label' => t('Price', category: 'shopify')],
        ];
    }

    #[Override]
    protected function rows(Product $product): array
    {
        $editUrl = $product->getShopifyEditUrl();

        return $product->getVariants()
            ->map(fn (Variant $variant) => [
                'title' => ['label' => (string) $variant->title, 'url' => "$editUrl/variants/$variant->shopifyId"],
                'sku' => (string) $variant->sku,
                'price' => (string) $variant->price,
            ])
            ->values()
            ->all();
    }

    #[Override]
    protected function emptyMessage(): string
    {
        return t('This product has no variants.', category: 'shopify');
    }
}
