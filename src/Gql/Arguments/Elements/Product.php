<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Gql\Arguments\Elements;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Enums\ElementCapability;
use CraftCms\Cms\Element\Queries\Attributes\ElementQueryParam;
use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Gql\Arguments\ElementArguments;
use CraftCms\Cms\Gql\Attributes\Gql as GqlAttribute;
use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Gql\Types\QueryArgument;
use CraftCms\Cms\Support\Facades\Gql;
use CraftCms\Shopify\Product\Elements\Product as ProductElement;
use GraphQL\Type\Definition\Type;
use Override;

/**
 * Arguments for the product queries and the Products field.
 *
 * @since 9.0.0
 */
class Product extends ElementArguments
{
    #[Override]
    public static function getArguments(): array
    {
        return array_merge(parent::getArguments(), self::getContentArguments(), [
            'shopifyId' => [
                'name' => 'shopifyId',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the Shopify ID on the product.',
            ],
            'shopifyGid' => [
                'name' => 'shopifyGid',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the Shopify GID on the product.',
            ],
            'shopifyStatus' => [
                'name' => 'shopifyStatus',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the Shopify status of the product.',
            ],
            'handle' => [
                'name' => 'handle',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the handle on the product.',
            ],
            'productType' => [
                'name' => 'productType',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the product type on the product.',
            ],
            'tags' => [
                'name' => 'tags',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the tags on the product.',
            ],
            'vendor' => [
                'name' => 'vendor',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the vendor on the product.',
            ],
            'templateSuffix' => [
                'name' => 'templateSuffix',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the “template suffix” selected in Shopify.',
            ],
            'totalInventory' => [
                'name' => 'totalInventory',
                'type' => Type::listOf(QueryArgument::getType()),
                'description' => 'Narrows the query results based on the total inventory on the product.',
            ],
        ]);
    }

    #[Override]
    protected static function elementType(): string
    {
        return ProductElement::class;
    }

    /**
     * Adds the draft arguments for schemas that can query drafts.
     *
     * Products have no drafts, so core leaves these out and they never match anything. Shopify 8 had them, so queries
     * that pass them keep working.
     */
    #[Override]
    protected static function gqlQueryParamArguments(string $elementType): array
    {
        $arguments = parent::gqlQueryParamArguments($elementType);

        if (! GqlHelper::canQueryDrafts()) {
            return $arguments;
        }

        $draftParams = array_filter(
            ElementQueryParam::all(ElementQuery::class),
            fn (ElementQueryParam $param): bool => $param->requires === ElementCapability::Drafts && GqlAttribute::of($param) !== null,
        );

        return array_merge($arguments, static::queryParamArguments(Element::class, array_keys($draftParams)));
    }

    #[Override]
    public static function getContentArguments(): array
    {
        $productFieldArguments = Gql::getContentArguments(
            contexts: [new ProductElement],
            elementType: ProductElement::class,
        );

        return array_merge(parent::getContentArguments(), $productFieldArguments);
    }
}
