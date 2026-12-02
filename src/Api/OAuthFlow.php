<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Api;

use CraftCms\Shopify\Settings;
use Illuminate\Support\Str;

/**
 * Handles the Shopify OAuth authorization flow.
 *
 * @since 8.0.0
 */
class OAuthFlow
{
    public const string STATE_COOKIE_NAME = 'shopify_app_state';

    public const string STATE_SIG_COOKIE_NAME = 'shopify_app_state_sig';

    public const string ACCESS_TOKEN_POST_PATH = '/admin/oauth/access_token';

    /**
     * Begins the OAuth authorization flow.
     *
     * Sets two signed state cookies (via $setCookieFunction) and returns the Shopify authorization URL.
     *
     * @param  callable  $setCookieFunction  fn(string $name, string $value, int $expire): bool
     */
    public static function begin(
        string $hostName,
        bool $isOnline,
        string $clientId,
        string $scopes,
        string $clientSecret,
        callable $setCookieFunction,
    ): string {
        $state = Str::uuid()->toString();
        $sig = hash_hmac('sha256', $state, $clientSecret);
        $expire = time() + 60;

        $setCookieFunction(self::STATE_COOKIE_NAME, $state, $expire);
        $setCookieFunction(self::STATE_SIG_COOKIE_NAME, $sig, $expire);

        $query = http_build_query([
            'client_id' => $clientId,
            'scope' => $scopes,
            'redirect_uri' => app(Settings::class)->getAuthUrl(),
            'state' => $state,
            'grant_options' => $isOnline ? ['per-user'] : [],
        ]);

        return "https://{$hostName}/admin/oauth/authorize?{$query}";
    }
}
