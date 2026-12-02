<?php

declare(strict_types=1);

use CraftCms\Cms\Support\Str;
use CraftCms\Cms\User\Elements\User;
use CraftCms\Shopify\Api\Models\AccessToken;
use CraftCms\Shopify\Api\OAuthFlow;
use CraftCms\Shopify\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

const OAUTH_SHOP = 'test-store.myshopify.com';

beforeEach(function () {
    $settings = app(Settings::class);
    $settings->clientId = 'test-client-id';
    $settings->clientSecret = SHOPIFY_TEST_SECRET;
    $settings->hostName = OAUTH_SHOP;

    $this->actingAs(User::find()->username('craftcms')->one());
});

/**
 * Returns the auth URL with the query string Shopify sends, signed as Shopify signs it.
 */
function oauthUrl(array $params): string
{
    $params = ['shop' => OAUTH_SHOP, 'timestamp' => '1700000000', ...$params];
    ksort($params);
    $params['hmac'] = hash_hmac('sha256', http_build_query($params), SHOPIFY_TEST_SECRET);

    return '/admin/shopify/auth?'.http_build_query($params);
}

it('sets signed state cookies and links to Shopify’s authorize screen', function () {
    Http::fake();

    $response = $this->get(oauthUrl([]))->assertOk();

    $state = $response->getCookie(OAuthFlow::STATE_COOKIE_NAME, decrypt: true)?->getValue();
    $signature = $response->getCookie(OAuthFlow::STATE_SIG_COOKIE_NAME, decrypt: true)?->getValue();

    expect($state)->toBeString()->not->toBeEmpty()
        ->and($signature)->toBe(hash_hmac('sha256', $state, SHOPIFY_TEST_SECRET));

    // The screen's HTML is JSON-encoded in the Inertia page data.
    $content = html_entity_decode(str_replace('\\/', '/', $response->getContent()));
    preg_match('#https://'.preg_quote(OAUTH_SHOP).'/admin/oauth/authorize\?[^"\\\\]+#', $content, $match);
    parse_str(parse_url($match[0] ?? '', PHP_URL_QUERY) ?? '', $query);

    expect($query)->toMatchArray([
        'client_id' => 'test-client-id',
        'scope' => app(Settings::class)->getScopes(),
        'redirect_uri' => app(Settings::class)->getAuthUrl(),
        'state' => $state,
    ]);
    Http::assertNothingSent();
});

it('exchanges the code for an access token and stores it', function (bool $hasDotEnv) {
    Http::fake(['https://'.OAUTH_SHOP.'/admin/oauth/access_token' => Http::response(['access_token' => 'shpat_new', 'scope' => 'read_products'])]);
    $state = 'state-123';

    // The plugin saves the token to `.env` when the file exists, and encrypts it into the database otherwise.
    $envPath = sys_get_temp_dir().'/shopify-oauth-test-'.getmypid();
    File::ensureDirectoryExists($envPath);
    File::delete("$envPath/.env");
    if ($hasDotEnv) {
        File::put("$envPath/.env", "APP_NAME=Test\n");
    }
    app()->useEnvironmentPath($envPath);

    try {
        $this->withCookies([
            OAuthFlow::STATE_COOKIE_NAME => $state,
            OAuthFlow::STATE_SIG_COOKIE_NAME => hash_hmac('sha256', $state, SHOPIFY_TEST_SECRET),
        ])->get(oauthUrl(['code' => 'the-code', 'state' => $state]))
            ->assertOk()
            ->assertSee('successfully authorized');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://'.OAUTH_SHOP.'/admin/oauth/access_token'
            && $request['client_id'] === 'test-client-id'
            && $request['client_secret'] === SHOPIFY_TEST_SECRET
            && $request['code'] === 'the-code');

        $stored = AccessToken::query()->sole()->accessToken;

        if ($hasDotEnv) {
            expect($stored)->toBe('$SHOPIFY_API_ACCESS_TOKEN')
                ->and(File::get("$envPath/.env"))->toContain('SHOPIFY_API_ACCESS_TOKEN="shpat_new"');
        } else {
            expect(Str::decdec($stored))->toBe('shpat_new');
        }

        expect(app(Settings::class)->getAccessToken())->toBe('shpat_new');
    } finally {
        unset($_SERVER['SHOPIFY_API_ACCESS_TOKEN']);
        File::deleteDirectory($envPath);
    }
})->with([
    'with a .env file' => true,
    'without a .env file' => false,
]);

it('rejects a callback without a valid state', function (array $cookies) {
    Http::fake();

    $this->withCookies($cookies)
        ->get(oauthUrl(['code' => 'the-code', 'state' => 'state-123']))
        ->assertOk()
        ->assertSee('Invalid OAuth callback.');

    Http::assertNothingSent();
    expect(AccessToken::query()->exists())->toBeFalse();
})->with([
    'no cookies' => [[]],
    'another state' => [[
        OAuthFlow::STATE_COOKIE_NAME => 'state-456',
        OAuthFlow::STATE_SIG_COOKIE_NAME => hash_hmac('sha256', 'state-456', SHOPIFY_TEST_SECRET),
    ]],
    'forged signature' => [[
        OAuthFlow::STATE_COOKIE_NAME => 'state-123',
        OAuthFlow::STATE_SIG_COOKIE_NAME => hash_hmac('sha256', 'state-123', 'another-secret'),
    ]],
]);

it('rejects a request Shopify didn’t sign', function () {
    Http::fake();

    $this->get(str_replace('timestamp=1700000000', 'timestamp=1700000001', oauthUrl(['code' => 'the-code'])))
        ->assertOk()
        ->assertSee('Invalid or missing HMAC');

    Http::assertNothingSent();
});
