<?php

declare(strict_types=1);

use CraftCms\Cms\View\TemplateManager;
use CraftCms\Shopify\Api\Api;
use Illuminate\Support\Collection;

/*
 * Runs against a real store, so they catch changes on Shopify's side that the faked responses can't. They only read
 * from the store, and are skipped without the SHOPIFY_LIVE_* credentials (see connectLiveShopify()).
 */

pest()->group('live');

beforeEach(function () {
    connectLiveShopify();
});

it('fetches the shop', function () {
    $shop = app(Api::class)->getShop(true);

    expect($shop)->toBeArray()
        ->and($shop['name'] ?? null)->not->toBeEmpty()
        ->and($shop['myshopifyDomain'] ?? null)->toBe(env('SHOPIFY_LIVE_HOST_NAME'));
});

/*
 * Only the subscriptions for this install's webhook URL come back, so an empty list is a valid answer; the test checks
 * the call succeeds and the shape of anything it returns.
 */
it('fetches the webhook subscriptions', function () {
    $webhooks = app(Api::class)->getWebhooks();

    expect($webhooks)->toBeInstanceOf(Collection::class);

    foreach ($webhooks as $webhook) {
        expect($webhook['id'])->toStartWith('gid://shopify/WebhookSubscription/')
            ->and($webhook)->toHaveKeys(['topic', 'uri']);
    }
});

it('runs the README API query example', function () {
    $output = app(TemplateManager::class)->renderTwigString(<<<'TWIG'
        {% set response = craft.shopify.api.query('{ collections(first: 10) { nodes { id title } } }') %}
        {{ response.nodes|column('id')|join(',') }}
        TWIG);

    $collections = app(Api::class)->query('{ collections(first: 10) { nodes { id title } } }')['nodes'];

    expect(trim($output))->toBe(implode(',', array_column($collections, 'id')));

    foreach ($collections as $collection) {
        expect($collection['id'])->toStartWith('gid://shopify/Collection/')
            ->and($collection)->toHaveKey('title');
    }
});
