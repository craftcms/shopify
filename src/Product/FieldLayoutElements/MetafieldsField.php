<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\FieldLayoutElements;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Json;
use CraftCms\Shopify\Product\Elements\Product;
use Override;

use function CraftCms\Cms\t;

/**
 * Shows a product’s metafields on its edit screen.
 */
class MetafieldsField extends BaseTableField
{
    #[Override]
    public string $attribute = 'metafields';

    #[Override]
    protected function defaultLabel(?ElementInterface $element = null, bool $static = false): ?string
    {
        return t('Meta fields', category: 'shopify');
    }

    #[Override]
    protected function columns(): array
    {
        return [
            ['key' => 'key', 'label' => t('Key', category: 'shopify')],
            ['key' => 'value', 'label' => t('Value', category: 'shopify'), 'wrap' => true],
        ];
    }

    #[Override]
    protected function rows(Product $product): array
    {
        $rows = [];

        foreach ($product->getMetafields() as $key => $value) {
            $rows[] = [
                'key' => ['html' => Html::tag('code', Html::encode((string) $key))],
                'value' => ['html' => Html::tag('code', Html::encode(Json::encode($value)))],
            ];
        }

        return $rows;
    }

    #[Override]
    protected function emptyMessage(): string
    {
        return t('This product has no meta fields.', category: 'shopify');
    }
}
