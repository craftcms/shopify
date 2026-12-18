<?php

declare(strict_types=1);

namespace CraftCms\Shopify\BulkOperation\Utilities;

use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Str;
use CraftCms\Cms\Ui\Enums\Direction;
use CraftCms\Cms\Ui\Enums\Spacing;
use CraftCms\Cms\Ui\Nodes\Button;
use CraftCms\Cms\Ui\Nodes\Form;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Utility\Utility;
use CraftCms\Shopify\BulkOperation\BulkOperations;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;
use CraftCms\Shopify\BulkOperation\Models\BulkOperation;
use Override;

use function CraftCms\Cms\action_url;
use function CraftCms\Cms\t;

/**
 * Lists the plugin’s bulk operations, and starts a sync of all products.
 */
class Sync extends Utility
{
    #[Override]
    public static function displayName(): string
    {
        return t('Shopify Sync', category: 'shopify');
    }

    #[Override]
    public static function id(): string
    {
        return 'shopify-sync';
    }

    #[Override]
    public static function icon(): string
    {
        return dirname(__DIR__, 3).'/resources/icon-mask.svg';
    }

    #[Override]
    public static function ui(): Ui
    {
        $formatter = I18N::getFormatter();
        $bulkOperations = app(BulkOperations::class)->getAllBulkOperations();

        $canCreateSync = $bulkOperations->doesntContain(fn (BulkOperation $bulkOperation) => in_array(
            $bulkOperation->status,
            [BulkOperationStatus::Created, BulkOperationStatus::Processing],
            true,
        ));

        return Ui::make([
            ...($canCreateSync ? [
                Form::make('sync-all', [
                    Group::make('sync-all-buttons', [
                        Button::make('sync-all-submit', t('Sync all', category: 'shopify'))
                            ->icon('arrows-rotate')
                            ->variant('accent')
                            ->submit(),
                    ])->direction(Direction::Horizontal),
                ])
                    ->action(action_url('shopify/products/sync'))
                    ->confirm(t('Are you sure you want to run a complete sync of all products?', category: 'shopify')),
            ] : []),
            ...($bulkOperations->isNotEmpty() ? [
                Table::make('bulk-operations')
                    ->columns([
                        ['key' => 'objects', 'label' => t('Objects', category: 'shopify')],
                        ['key' => 'status', 'label' => t('Status', category: 'shopify')],
                        ['key' => 'shopifyStatus', 'label' => t('Shopify Status', category: 'shopify')],
                        ['key' => 'dateCreated', 'label' => t('Date Created')],
                        ['key' => 'dateUpdated', 'label' => t('Date Updated')],
                    ])
                    ->rows($bulkOperations->map(function (BulkOperation $bulkOperation) use ($formatter) {
                        $status = $bulkOperation->status;

                        return [
                            'id' => $bulkOperation->id,
                            'objects' => $bulkOperation->objectCount !== null ? $formatter->asInteger($bulkOperation->objectCount) : '',
                            'status' => ['html' => $status->statusLabelHtml()],
                            'shopifyStatus' => $bulkOperation->shopifyStatus ? Str::title(strtolower($bulkOperation->shopifyStatus)) : '',
                            'dateCreated' => $formatter->asDateTime($bulkOperation->dateCreated, 'medium'),
                            'dateUpdated' => $formatter->asDateTime($bulkOperation->dateUpdated, 'medium'),
                            '_deletable' => $status !== BulkOperationStatus::Processing,
                            '_deleteLabel' => t('Delete'),
                        ];
                    })->all())
                    ->deletable(action_url('shopify/sync/delete'), t('Are you sure you want to delete this sync?', category: 'shopify')),
            ] : []),
        ])->gap(Spacing::Large);
    }
}
