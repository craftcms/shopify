<?php

declare(strict_types=1);

use CraftCms\Cms\View\TemplateManager;

/**
 * Renders a site template, as the README examples run.
 */
function renderTwig(string $template, array $variables = []): string
{
    return trim(app(TemplateManager::class)->renderTwigString($template, $variables));
}

beforeEach(function () {
    syncProduct(1, ['vendor' => 'Jansport', 'tags' => ['Clogs']]);
    syncProduct(2, ['vendor' => 'Louis Vuitton', 'tags' => ['mens-clog'], 'status' => 'DRAFT']);
    syncProduct(3, ['vendor' => 'Timberland', 'tags' => ['boots']]);
    syncProduct(4, ['vendor' => 'Timberland', 'tags' => [], 'status' => 'ARCHIVED']);
});

it('runs the README product query examples', function (string $template, string $expected) {
    expect(renderTwig($template))->toBe($expected);
})->with([
    'shopifyGid' => ["{{ craft.shopifyProducts.shopifyGid('gid://shopify/Product/3').one().vendor }}", 'Timberland'],
    'shopifyId' => ['{{ craft.shopifyProducts.shopifyId(1).one().vendor }}', 'Jansport'],
    'tags' => ["{{ craft.shopifyProducts.tags(['*clog*', '*Clog*']).status(null).orderBy('shopifyId').all()|column('shopifyId')|join(',') }}", '1,2'],
    'vendor' => ["{{ craft.shopifyProducts.vendor(['Louis Vuitton', 'Jansport']).all()|column('shopifyId')|join(',') }}", '1'],
    'shopifyStatus' => ["{{ craft.shopifyProducts.shopifyStatus('archived').status(null).all()|column('shopifyId')|join(',') }}", '4'],
    'status' => ["{{ craft.shopifyProducts.status('shopifyDraft').all()|column('shopifyId')|join(',') }}", '2'],
    'criteria argument' => ["{{ craft.shopifyProducts({vendor: 'Timberland'}).one().shopifyId }}", '3'],
]);

it('runs the README API query example against the connected store', function () {
    $requests = fakeShopify(fn () => ['nodes' => [['id' => 'gid://shopify/Collection/1', 'title' => 'Boots']]]);

    $output = renderTwig(<<<'TWIG'
        {% set response = craft.shopify.api.query('{ collections(first: 10) { nodes { id title } } }') %}
        {{ response.nodes|column('title')|join(',') }}
        TWIG);

    expect($output)->toBe('Boots')
        ->and($requests[0]['query'])->toContain('collections(first: 10)');
});
