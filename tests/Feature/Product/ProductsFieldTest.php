<?php

declare(strict_types=1);

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Entry\Models\Entry as EntryModel;
use CraftCms\Cms\Entry\Models\EntryType as EntryTypeModel;
use CraftCms\Cms\Field\Link;
use CraftCms\Cms\FieldLayout\Models\FieldLayout;
use CraftCms\Cms\Section\Models\Section as SectionModel;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Shopify\Product\Elements\Product;
use CraftCms\Shopify\Product\Fields\Products;
use CraftCms\Shopify\Product\LinkTypes\ProductLinkType;

/**
 * An entry with a Products field, related to the given products.
 */
function entryRelatedTo(Product ...$products): Entry
{
    $field = Fields::createField(['type' => Products::class, 'name' => 'Related products', 'handle' => 'relatedProducts']);
    expect(Fields::saveField($field))->toBeTrue();

    $entryType = EntryTypeModel::factory()->withFieldLayout(FieldLayout::factory()->forField($field))->create();
    $section = SectionModel::factory()->withEntryTypes($entryType)->create();
    EntryTypes::refreshEntryTypes();
    Fields::refreshFields();

    $entry = EntryModel::factory()->forSection($section)->forEntryType($entryType)->createElement();
    $entry->setFieldValue('relatedProducts', array_map(fn (Product $product) => $product->id, $products));
    expect(Elements::saveElement($entry))->toBeTrue();

    return $entry;
}

it('relates products to other elements, in the selected order', function () {
    $first = syncProduct(1);
    $second = syncProduct(2);
    syncProduct(3);

    $entry = entryRelatedTo($second, $first);
    $entry = Entry::find()->id($entry->id)->one();

    expect($entry->relatedProducts->pluck('id')->all())->toBe([$second->id, $first->id])
        ->and($entry->relatedProducts->first())->toBeInstanceOf(Product::class)
        ->and(Product::find()->relatedTo($entry)->orderBy('shopifyId')->pluck('id')->all())->toBe([$first->id, $second->id]);
});

it('registers the field type and the link type', function () {
    expect(Fields::getAllFieldTypes()->all())->toContain(Products::class)
        ->and(Link::types())->toContain(ProductLinkType::class);
});

it('links to a product and resolves the link back to it', function () {
    $product = syncProduct(1);
    $linkType = new ProductLinkType;

    $value = $linkType->normalizeValue($product);

    expect($value)->toBe(sprintf('{%s:%s@%s:url}', Product::refHandle(), $product->id, $product->siteId))
        ->and($linkType->supports($value))->toBeTrue()
        ->and($linkType->element($value)?->id)->toBe($product->id);
});
