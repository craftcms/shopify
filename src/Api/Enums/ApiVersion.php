<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Api\Enums;

/**
 * Shopify Admin API version enum.
 *
 * @since 8.0.0
 */
enum ApiVersion: string
{
    case January2026 = '2026-01';
    case April2026 = '2026-04';
    case July2026 = '2026-07';
}
