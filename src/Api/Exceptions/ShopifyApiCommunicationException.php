<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Api\Exceptions;

/**
 * Exception thrown when a Shopify API request fails due to a transport-level (communication) failure,
 * as opposed to a GraphQL-level error or mutation `userErrors`.
 *
 * @since 8.0.0
 */
class ShopifyApiCommunicationException extends ShopifyApiException {}
