<?php

declare(strict_types=1);

namespace CraftCms\Shopify\BulkOperation\Enums;

use CraftCms\Cms\Cp\Html\StatusHtml;
use CraftCms\Cms\Shared\Enums\Color;

use function CraftCms\Cms\t;

/**
 * The status of a bulk operation, from being queued locally until its data has been processed.
 */
enum BulkOperationStatus: string
{
    case Queued = 'queued';
    case Created = 'created';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function statusAsLabel(): string
    {
        return match ($this) {
            self::Queued => t('Queued', category: 'shopify'),
            self::Created => t('Created', category: 'shopify'),
            self::Processing => t('Processing', category: 'shopify'),
            self::Completed => t('Completed', category: 'shopify'),
            self::Failed => t('Failed', category: 'shopify'),
        };
    }

    public function statusLabelHtml(): string
    {
        $color = match ($this) {
            self::Queued => Color::Gray,
            self::Created => Color::Blue,
            self::Processing => Color::Yellow,
            self::Completed => Color::Green,
            self::Failed => Color::Red,
        };

        return (string) app(StatusHtml::class)->statusLabelHtml([
            'color' => $color,
            'label' => $this->statusAsLabel(),
        ]);
    }
}
