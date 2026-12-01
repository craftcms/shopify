<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\FieldLayoutElements;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Html;
use CraftCms\Shopify\Product\Elements\Product;
use Override;

use function CraftCms\Cms\t;

/**
 * Shows a product’s images on its edit screen.
 */
class MediaField extends BaseTableField
{
    #[Override]
    public string $attribute = 'images';

    #[Override]
    protected function defaultLabel(?ElementInterface $element = null, bool $static = false): ?string
    {
        return t('Media', category: 'shopify');
    }

    #[Override]
    protected function columns(): array
    {
        return [
            ['key' => 'image', 'label' => t('Image', category: 'shopify'), 'thin' => true],
            ['key' => 'alt', 'label' => t('Alt text', category: 'shopify'), 'wrap' => true],
        ];
    }

    #[Override]
    protected function rows(Product $product): array
    {
        $rows = [];

        foreach ($product->getImages() as $media) {
            $image = $media['image'] ?? null;

            if (empty($image['url'])) {
                continue;
            }

            $alt = (string) ($image['altText'] ?? $media['alt'] ?? '');
            $rows[] = [
                'image' => ['html' => Html::tag('img', '', ['src' => $image['url'], 'alt' => $alt, 'width' => 80, 'loading' => 'lazy'])],
                'alt' => $alt,
            ];
        }

        return $rows;
    }

    #[Override]
    protected function emptyMessage(): string
    {
        return t('This product has no media.', category: 'shopify');
    }
}
