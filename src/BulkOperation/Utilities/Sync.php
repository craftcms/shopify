<?php

declare(strict_types=1);

namespace CraftCms\Shopify\BulkOperation\Utilities;

use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Str;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiResolver;
use CraftCms\Cms\Utility\Utility;
use CraftCms\Shopify\BulkOperation\Enums\BulkOperationStatus;
use CraftCms\Shopify\BulkOperation\Models\BulkOperation;
use Illuminate\Support\Facades\Crypt;
use Override;

use function CraftCms\Cms\action_url;
use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\t;

/**
 * Lists the plugin’s bulk operations, and starts a sync of all products.
 *
 * Utilities only have `contentHtml()`, which the control panel compiles as a Vue template, so the table is a
 * core Table node rendered by the control panel’s `craft:ui` component. Sync all is a `<craft-button>` with an
 * `http` action, as there is no button node.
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
        return dirname(__DIR__, 3) . '/resources/icon-mask.svg';
    }

    #[Override]
    public static function contentHtml(): string
    {
        $formatter = I18N::getFormatter();
        $bulkOperations = BulkOperation::all()->sortByDesc('id')->values();

        $canCreateSync = $bulkOperations->doesntContain(fn(BulkOperation $bulkOperation) => in_array(
            BulkOperationStatus::tryFrom($bulkOperation->status),
            [BulkOperationStatus::Created, BulkOperationStatus::Processing],
            true,
        ));

        $table = Table::make('bulk-operations')
            ->columns([
                ['key' => 'objects', 'label' => t('Objects', category: 'shopify')],
                ['key' => 'status', 'label' => t('Status', category: 'shopify')],
                ['key' => 'shopifyStatus', 'label' => t('Shopify Status', category: 'shopify')],
                ['key' => 'dateCreated', 'label' => t('Date Created')],
                ['key' => 'dateUpdated', 'label' => t('Date Updated')],
            ])
            ->rows($bulkOperations->map(function(BulkOperation $bulkOperation) use ($formatter) {
                $status = BulkOperationStatus::tryFrom($bulkOperation->status);

                return [
                    'id' => $bulkOperation->id,
                    'objects' => $bulkOperation->objectCount !== null ? $formatter->asInteger($bulkOperation->objectCount) : '',
                    'status' => ['html' => $status?->statusLabelHtml() ?? ''],
                    'shopifyStatus' => $bulkOperation->shopifyStatus ? Str::title(strtolower($bulkOperation->shopifyStatus)) : '',
                    'dateCreated' => $formatter->asDateTime($bulkOperation->dateCreated, 'medium'),
                    'dateUpdated' => $formatter->asDateTime($bulkOperation->dateUpdated, 'medium'),
                    '_deletable' => $status !== BulkOperationStatus::Processing,
                    '_deleteLabel' => t('Delete'),
                ];
            }))
            ->deletable(action_url('shopify/sync/delete'), t('Are you sure you want to delete this sync?', category: 'shopify'))
            ->emptyMessage('');

        $payload = app(UiResolver::class)->resolve(Ui::make([$table]), new UiContext());

        $html = '';

        if ($canCreateSync) {
            $html .= Html::tag('div', Html::tag('craft-button', Html::tag('craft-icon', '', ['slot' => 'prefix', 'name' => 'arrows-rotate']) . Html::encode(t('Sync all', category: 'shopify')), [
                'variant' => 'accent',
                'action' => Json::encode([
                    'type' => 'http',
                    'method' => 'POST',
                    'url' => action_url('shopify/products/sync'),
                    'confirm' => t('Are you sure you want to run a complete sync of all products?', category: 'shopify'),
                    // Back to the utility, so it shows the new sync.
                    'body' => ['redirect' => Crypt::encrypt(cp_url('utilities/shopify-sync'))],
                ]),
            ]));
        }

        if ($bulkOperations->isNotEmpty()) {
            // JSON is a valid expression, so the payload can be bound as one.
            $html .= Html::tag('component', '', [
                'is' => 'craft:ui',
                ':payload' => Json::encode($payload),
            ]);
        }

        return Html::tag('div', $html, ['class' => ['flex', 'flex-col', 'gap-lg']]);
    }
}
