<?php

declare(strict_types=1);

use CraftCms\Shopify\Api\Api;
use CraftCms\Shopify\Api\Exceptions\ShopifyApiCommunicationException;
use CraftCms\Shopify\Api\Exceptions\ShopifyApiException;
use CraftCms\Shopify\Api\GraphqlClient;
use CraftCms\Shopify\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const GRAPHQL_URL = 'https://test-store.myshopify.com/admin/api/2026-01/graphql.json';

beforeEach(function () {
    $settings = app(Settings::class);
    $settings->clientId = 'test-client-id';
    $settings->clientSecret = SHOPIFY_TEST_SECRET;
    $settings->hostName = 'test-store.myshopify.com';
    $settings->apiVersion = '2026-01';
    $settings->setAccessToken('test-access-token');
});

it('posts the query to the store’s Admin API with the access token', function () {
    config()->set('craft.guzzle', ['headers' => ['X-Site-Header' => 'from-config']]);
    Http::fake([GRAPHQL_URL => Http::response(['data' => ['shop' => ['name' => 'Test store']]])]);

    expect(app(Api::class)->query('query { shop { name } }', ['first' => 1]))->toBe(['name' => 'Test store']);

    Http::assertSent(fn (Request $request) => $request->url() === GRAPHQL_URL
        && $request->method() === 'POST'
        && $request->header('X-Shopify-Access-Token') === ['test-access-token']
        && $request->header('X-Shopify-Api-Features') === ['include-presentment-prices']
        && $request->header('X-Site-Header') === ['from-config']
        && $request->isJson()
        && $request->data() === ['query' => 'query { shop { name } }', 'variables' => ['first' => 1]]);
});

it('reports GraphQL errors from Shopify', function (array $body, string $message) {
    Http::fake([GRAPHQL_URL => Http::response($body)]);

    expect(fn () => app(Api::class)->query('query { shop { name } }'))->toThrow(ShopifyApiException::class, $message);
})->with([
    'error list' => [['errors' => [['message' => 'Field \'nope\' doesn\'t exist']]], 'Field \'nope\' doesn\'t exist'],
    'error string' => [['errors' => 'Unavailable Shop'], 'Unavailable Shop'],
    'no data' => [[], 'No data was returned from the GraphQL query.'],
    'user errors' => [['data' => ['webhookSubscriptionDelete' => ['userErrors' => [['message' => 'Not found']]]]], 'Not found'],
]);

it('wraps HTTP and connection failures', function (Closure $response) {
    Http::fake([GRAPHQL_URL => $response]);

    expect(fn () => new GraphqlClient('test-store.myshopify.com', 'token', '2026-01')->query(['query' => '{ shop { name } }']))
        ->toThrow(ShopifyApiCommunicationException::class);

    try {
        app(Api::class)->query('query { shop { name } }');
        $this->fail('No exception was thrown.');
    } catch (ShopifyApiException $e) {
        expect($e)->not->toBeInstanceOf(ShopifyApiCommunicationException::class)
            ->and($e->getMessage())->toBe('An issue occurred while communicating with the Shopify API. Check the logs for more information.')
            ->and($e->getPrevious())->toBeInstanceOf(ShopifyApiCommunicationException::class);
    }
})->with([
    'server error' => [fn () => Http::response('Internal error', 500)],
    'unauthorized' => [fn () => Http::response(['errors' => '[API] Invalid API key or access token'], 401)],
    'connection failure' => [fn () => Http::failedConnection()],
]);
