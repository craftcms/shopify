<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\FieldLayoutElements;

use CraftCms\Cms\Cp\Enums\TableAppearance;
use CraftCms\Cms\FieldLayout\FieldLayoutElementContext;
use CraftCms\Cms\FieldLayout\LayoutElements\BaseNativeField;
use CraftCms\Cms\Ui\Contracts\Node;
use CraftCms\Cms\Ui\Enums\FieldWidth;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Shopify\Product\Elements\Product;
use InvalidArgumentException;
use Override;

/**
 * Base class for the product field layout elements that show Shopify data as a read-only table.
 *
 * @internal
 */
abstract class BaseTableField extends BaseNativeField
{
    /**
     * Returns the table’s columns, in the format {@see Table::columns()} takes.
     *
     * @return list<array{key: string, label: string, thin?: bool, wrap?: bool}>
     */
    abstract protected function columns(): array;

    /**
     * Returns the table’s rows for a product, in the format {@see Table::rows()} takes.
     *
     * @return list<array<string, mixed>>
     */
    abstract protected function rows(Product $product): array;

    /**
     * Returns the message shown when the product has no rows.
     */
    abstract protected function emptyMessage(): string;

    #[Override]
    public function hasCustomWidth(): bool
    {
        return false;
    }

    #[Override]
    public function uiNode(FieldLayoutElementContext $context): ?Node
    {
        $product = $context->element;

        if (! $product instanceof Product) {
            throw new InvalidArgumentException(sprintf('%s can only be used in product field layouts.', static::class));
        }

        $uid = $this->uid ?? $this->attribute();

        // The table is always read-only.
        return Group::make($uid, [
            // A field group sizes its children to their content, so the table gets a full-width group of its own.
            Group::make("$uid:table-group", [
                Table::make("$uid:table")
                    ->columns($this->columns())
                    ->rows($this->rows($product))
                    ->emptyMessage($this->emptyMessage())
                    ->appearance(TableAppearance::Raised),
            ])->width(FieldWidth::Full),
        ])
            ->asField()
            ->label($this->showLabel() ? $this->label() : null)
            ->instructions($this->instructionsText($product, true))
            ->instructionsPosition($this->instructionsPosition)
            ->tip($this->tipText($product, true))
            ->warning($this->warningText($product, true))
            ->layoutUid($this->uid);
    }
}
