<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Api;

use CraftCms\Shopify\Api\Exceptions\ShopifyApiCommunicationException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;

/**
 * Shopify Admin GraphQL API client.
 *
 * @since 8.0.0
 */
class GraphqlClient
{
    public function __construct(
        private readonly string $shop,
        private readonly string $accessToken,
        private readonly string $apiVersion,
    ) {}

    /**
     * Executes a GraphQL query against the Shopify Admin API.
     *
     * Requests go through `Http::create()`, so the `craft.guzzle` config and the `httpProxy` setting apply.
     *
     * @param  array  $data  An array with at minimum a `query` key, optionally `variables`.
     * @return array The decoded response body.
     *
     * @throws ShopifyApiCommunicationException on HTTP or communication failure.
     */
    public function query(array $data, array $extraHeaders = []): array
    {
        try {
            $response = Http::create()
                ->baseUrl("https://{$this->shop}")
                ->withHeaders([
                    'X-Shopify-Access-Token' => $this->accessToken,
                    'X-Shopify-Api-Features' => 'include-presentment-prices',
                    ...$extraHeaders,
                ])
                ->asJson()
                ->post("admin/api/{$this->apiVersion}/graphql.json", $data);

            return $response->json() ?? [];
        } catch (HttpClientException $e) {
            throw new ShopifyApiCommunicationException($e->getMessage(), $e->getCode(), $e);
        }
    }
}
