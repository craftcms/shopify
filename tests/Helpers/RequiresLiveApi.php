<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\tests\Helpers;

use Craft;
use craft\helpers\App;
use craft\shopify\auth\OAuthFlow;
use craft\shopify\Plugin;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Shared setup for tests that exercise the real Shopify API rather than fixtures.
 *
 * Tests using this trait are skipped unless `SHOPIFY_LIVE_HOST_NAME`, `SHOPIFY_LIVE_CLIENT_ID`, and
 * `SHOPIFY_LIVE_CLIENT_SECRET` are all present (e.g. via `tests/_craft/.env`, which is gitignored). This is what
 * makes them skip automatically in CI, which has no access to real credentials.
 *
 * `SHOPIFY_LIVE_ACCESS_TOKEN` is optional. Without it, the tests get a 24-hour token through Shopify’s
 * [client credentials grant](https://shopify.dev/docs/apps/build/authentication-authorization/client-credentials-grant),
 * which only works when the app and the dev store belong to the same Shopify organization in the Dev Dashboard.
 * For a store outside your organization, set it to a token from an app that has completed the plugin’s OAuth
 * flow (see the README’s “Connect to Shopify” section). Tokens from apps created on or after December 1, 2026
 * expire after an hour, so you’ll need a fresh one for each session.
 *
 * `SHOPIFY_LIVE_API_VERSION` is optional; if unset, the plugin's default API version is used. Set it
 * to pin live tests to a specific version — e.g. to check the plugin against a version Shopify has
 * announced but that isn't the default yet, or one that's approaching sunset.
 *
 * Point these credentials at a Shopify Partner development store, not a production one.
 *
 * Tests using this trait should be read-only. Avoid anything that mutates real store state
 * (registering/deleting webhooks, running bulk operations, etc.) — there's no teardown here to
 * revert changes made through Shopify's API itself (only the local test DB transaction rolls
 * back), so a mutating test would leave residue in the store or need its own cleanup logic.
 */
trait RequiresLiveApi
{
    /**
     * @var string|null A client credentials token, shared by every live test in the run
     */
    private static ?string $_liveAccessToken = null;

    /**
     * Configures the plugin with live credentials, or skips the current test if they aren't present.
     */
    protected function requireLiveApi(): void
    {
        $hostName = App::env('SHOPIFY_LIVE_HOST_NAME');
        $clientId = App::env('SHOPIFY_LIVE_CLIENT_ID');
        $clientSecret = App::env('SHOPIFY_LIVE_CLIENT_SECRET');
        $accessToken = App::env('SHOPIFY_LIVE_ACCESS_TOKEN');
        $apiVersion = App::env('SHOPIFY_LIVE_API_VERSION');

        if (!$hostName || !$clientId || !$clientSecret) {
            self::markTestSkipped('Set SHOPIFY_LIVE_HOST_NAME, SHOPIFY_LIVE_CLIENT_ID, and SHOPIFY_LIVE_CLIENT_SECRET in tests/_craft/.env to run live Shopify API tests.');
        }

        $accessToken = $accessToken ?: $this->_clientCredentialsToken($hostName, $clientId, $clientSecret);

        $settings = Plugin::getInstance()->getSettings();
        $settings->setHostName($hostName);
        $settings->setClientId($clientId);
        $settings->setClientSecret($clientSecret);
        $settings->setAccessToken($accessToken);

        if ($apiVersion) {
            $supportedVersions = Plugin::getInstance()->getApi()->getSupportedApiVersions();
            if (!in_array($apiVersion, $supportedVersions, true)) {
                self::fail(sprintf(
                    'SHOPIFY_LIVE_API_VERSION "%s" is not one of the versions this plugin supports (%s).',
                    $apiVersion,
                    implode(', ', $supportedVersions),
                ));
            }

            $settings->setApiVersion($apiVersion);
        }
    }

    /**
     * Requests a token through the client credentials grant, or skips the test if Shopify refuses.
     */
    private function _clientCredentialsToken(string $hostName, string $clientId, string $clientSecret): string
    {
        if (self::$_liveAccessToken !== null) {
            return self::$_liveAccessToken;
        }

        try {
            $response = Craft::createGuzzleClient()->post('https://' . $hostName . OAuthFlow::ACCESS_TOKEN_POST_PATH, [
                'form_params' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ],
            ]);
            $token = json_decode((string)$response->getBody(), true)['access_token'] ?? null;
        } catch (GuzzleException $e) {
            $token = null;
            $error = $e->getMessage();
        }

        if (!$token) {
            self::markTestSkipped(sprintf(
                'Shopify didn’t issue a client credentials token (%s). The app and store must belong to the same Shopify organization; otherwise, set SHOPIFY_LIVE_ACCESS_TOKEN in tests/_craft/.env.',
                $error ?? 'no access token in the response',
            ));
        }

        return self::$_liveAccessToken = $token;
    }
}
