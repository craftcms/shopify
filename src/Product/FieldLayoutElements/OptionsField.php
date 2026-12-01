<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\FieldLayoutElements;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Shopify\Product\Elements\Product;
use Override;

use function CraftCms\Cms\t;

/**
 * Shows a product’s options and their values on its edit screen, and whether any variant uses each value.
 */
class OptionsField extends BaseTableField
{
    #[Override]
    public string $attribute = 'options';

    #[Override]
    protected function defaultLabel(?ElementInterface $element = null, bool $static = false): ?string
    {
        return t('Options', category: 'shopify');
    }

    #[Override]
    protected function columns(): array
    {
        return [
            ['key' => 'option', 'label' => t('Option', category: 'shopify')],
            ['key' => 'value', 'label' => t('Values', category: 'shopify')],
            ['key' => 'hasVariants', 'label' => t('Has variants', category: 'shopify'), 'thin' => true],
        ];
    }

    #[Override]
    protected function rows(Product $product): array
    {
        $rows = [];

        foreach ($product->getOptions() as $option) {
            foreach ($option['optionValues'] ?? [] as $i => $value) {
                $rows[] = [
                    // The option name is only shown next to its first value.
                    'option' => $i === 0 ? (string) $option['name'] : '',
                    'value' => (string) $value['name'],
                    'hasVariants' => ($value['hasVariants'] ?? false) ? ['icon' => 'check', 'label' => t('Yes')] : '',
                ];
            }
        }

        return $rows;
    }

    #[Override]
    protected function emptyMessage(): string
    {
        return t('This product has no options.', category: 'shopify');
    }
}
