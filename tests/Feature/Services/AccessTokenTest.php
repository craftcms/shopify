<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\tests\Feature\Services;

use Craft;
use craft\db\ActiveRecord;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use craft\shopify\Plugin;
use craft\shopify\records\AccessToken;
use craft\shopify\services\Api;
use craft\shopify\tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use yii\base\Event;
use yii\base\ModelEvent;

/**
 * Covers getting, refreshing, and upgrading Shopify access tokens against mocked Shopify responses.
 */
class AccessTokenTest extends TestCase
{
    private const SITE_URL = 'https://this.example.com';

    /**
     * @var array<int, array{request: RequestInterface}>
     */
    private array $_requests = [];

    private ?string $_originalBaseUrl = null;

    private string $_originalSecurityKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Tokens are encrypted with the security key, which the test environment doesn’t set
        $generalConfig = Craft::$app->getConfig()->getGeneral();
        $this->_originalSecurityKey = $generalConfig->securityKey;
        $generalConfig->securityKey = 'access-token-test-key';

        $settings = Plugin::getInstance()->getSettings();
        $settings->setClientId('client-a');
        $settings->setClientSecret('secret-a');
        $settings->setHostName('shop.myshopify.com');
        $settings->setApiVersion('2026-01');
        $settings->setAccessToken('');

        $site = Craft::$app->getSites()->getPrimarySite();
        $this->_originalBaseUrl = $site->getBaseUrl(false);
        $site->setBaseUrl(self::SITE_URL);

        AccessToken::deleteAll();
        Plugin::getInstance()->set('api', Api::class);
    }

    protected function tearDown(): void
    {
        Craft::$container->clear(Client::class);
        Craft::$app->getConfig()->getGeneral()->securityKey = $this->_originalSecurityKey;
        Craft::$app->getSites()->getPrimarySite()->setBaseUrl($this->_originalBaseUrl);
        Plugin::getInstance()->getSettings()->setAccessToken('');
        Plugin::getInstance()->set('api', Api::class);

        parent::tearDown();
    }

    public function testAuthorizationRequestsAnExpiringTokenAndStoresItsOwner(): void
    {
        $this->_mockResponses([$this->_tokenResponse('access-1', 'refresh-1')]);

        $token = $this->_api()->getAccessToken('auth-code', 'shop.myshopify.com', true);

        self::assertSame('access-1', $token);
        $params = $this->_requestParams(0);
        self::assertSame('1', $params['expiring']);
        self::assertSame('auth-code', $params['code']);

        $record = $this->_api()->getAccessTokenRecord();
        self::assertSame('refresh-1', StringHelper::decdec($record->refreshToken));
        self::assertSame('client-a', $record->clientId);
        self::assertSame(self::SITE_URL, $record->siteUrl);
        self::assertNotNull($record->expiresAt);
    }

    public function testValidTokenIsUsedWithoutRefreshing(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 3000);
        $this->_mockResponses([]);

        self::assertSame('access-1', $this->_api()->getAccessToken());
        self::assertCount(0, $this->_requests);
    }

    public function testTokenAboutToExpireIsRefreshedAndTheNewRefreshTokenIsUsedNextTime(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([
            $this->_tokenResponse('access-2', 'refresh-2', expiresIn: 60),
            $this->_tokenResponse('access-3', 'refresh-3'),
        ]);

        self::assertSame('access-2', $this->_api()->getAccessToken());
        self::assertSame('refresh_token', $this->_requestParams(0)['grant_type']);
        self::assertSame('refresh-1', $this->_requestParams(0)['refresh_token']);

        // access-2 also expires within the leeway, so the next call refreshes with the token Shopify just issued
        self::assertSame('access-3', $this->_api()->getAccessToken());
        self::assertSame('refresh-2', $this->_requestParams(1)['refresh_token']);
    }

    public function testRejectedRefreshTokenStopsFurtherAttempts(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([
            new Response(401, [], '{"error":"invalid_request","error_description":"This request requires an active refresh_token"}'),
        ]);

        self::assertNull($this->_api()->getAccessToken());
        self::assertStringContainsString('active refresh_token', $this->_api()->getAccessTokenRecord()->lastError);
        self::assertNotNull($this->_api()->getAccessTokenProblem());

        // No second request: the mock queue is empty, so another call would throw
        self::assertNull($this->_api()->getAccessToken());
        self::assertCount(1, $this->_requests);
    }

    public function testRejectedRefreshTokenWithAnHtmlResponseStoresAReadableReason(): void
    {
        // What Shopify actually returns for a refresh token it doesn't recognize
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([
            new Response(401, ['Content-Type' => 'text/html'], '<!DOCTYPE html><html><head><title>unauthorized - Oauth error invalid_grant</title></head><body><p>Something went wrong.</p></body></html>'),
        ]);

        self::assertNull($this->_api()->getAccessToken());
        self::assertSame('unauthorized - Oauth error invalid_grant', $this->_api()->getAccessTokenRecord()->lastError);
    }

    public function testRefreshErrorWithoutAnOauthErrorCodeKeepsTheToken(): void
    {
        // A 401 that doesn't say the refresh token is invalid, such as one from a proxy, may go away
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([
            new Response(401, ['Content-Type' => 'text/html'], '<!DOCTYPE html><html><head><title>401 Unauthorized</title></head><body></body></html>'),
            $this->_tokenResponse('access-2', 'refresh-2'),
        ]);

        self::assertSame('access-1', $this->_api()->getAccessToken());
        self::assertNull($this->_api()->getAccessTokenRecord()->lastError);
        self::assertNull($this->_api()->getAccessTokenProblem());

        // The next attempt still refreshes
        Plugin::getInstance()->set('api', Api::class);
        self::assertSame('access-2', $this->_api()->getAccessToken());
    }

    public function testTokenEncryptedWithAnotherSecurityKeyIsNeitherUsedNorRefreshed(): void
    {
        // Due for a refresh, which would otherwise send Shopify an empty refresh token and record it as rejected
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        Craft::$app->getConfig()->getGeneral()->securityKey = 'another-environments-key';
        $this->_mockResponses([]);

        self::assertNull($this->_api()->getAccessToken());
        self::assertStringContainsString('security key', $this->_api()->getAccessTokenProblem());
        self::assertNull($this->_api()->getAccessTokenRecord()->lastError);
        self::assertCount(0, $this->_requests);
    }

    public function testServerErrorDuringRefreshKeepsUsingTheUnexpiredToken(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([new Response(503)]);

        self::assertSame('access-1', $this->_api()->getAccessToken());
        self::assertNull($this->_api()->getAccessTokenRecord()->lastError);
    }

    public function testTokenFromAnotherSiteIsNeitherUsedNorRefreshed(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60, siteUrl: 'https://production.example.com');
        $this->_mockResponses([]);

        self::assertNull($this->_api()->getAccessToken());
        self::assertTrue($this->_api()->canClaimAccessToken());
        self::assertStringContainsString('https://production.example.com', $this->_api()->getAccessTokenProblem());
        self::assertCount(0, $this->_requests);
    }

    public function testTokenFromAnotherAppCantBeClaimedEvenWhenItsUrlDiffers(): void
    {
        // A production database copied into an environment with its own app and URL
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 3000, siteUrl: 'https://production.example.com', clientId: 'client-b');
        $this->_mockResponses([]);

        self::assertNull($this->_api()->getAccessToken());
        self::assertTrue($this->_api()->isAccessTokenFromAnotherSite());
        self::assertFalse($this->_api()->canClaimAccessToken());
    }

    public function testQueryReportsWhyWhenTheRefreshAfterA401IsRejected(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 3000);
        $this->_mockResponses([
            new Response(401, [], '{"errors":"[API] Invalid API key or access token"}'),
            new Response(401, [], '{"error":"invalid_request","error_description":"This request requires an active refresh_token"}'),
        ]);

        try {
            $this->_api()->query('{ shop { name } }');
            self::fail('The query should have thrown.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('active refresh_token', $e->getMessage());
        }

        // The rejected token isn't sent again: the mock queue is empty, so another request would fail differently
        try {
            $this->_api()->query('{ shop { name } }');
            self::fail('The query should have thrown.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('active refresh_token', $e->getMessage());
        }

        self::assertCount(2, $this->_requests);
    }

    public function testQueryRefreshesARejectedTokenAndRetriesOnce(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 3000);
        $this->_mockResponses([
            new Response(401, [], '{"errors":"[API] Invalid API key or access token"}'),
            $this->_tokenResponse('access-2', 'refresh-2'),
            new Response(200, [], '{"data":{"shop":{"name":"Test shop"}}}'),
        ]);

        $data = $this->_api()->query('{ shop { name } }');

        self::assertSame(['name' => 'Test shop'], $data);
        self::assertSame('access-1', $this->_requests[0]['request']->getHeaderLine('X-Shopify-Access-Token'));
        self::assertSame('access-2', $this->_requests[2]['request']->getHeaderLine('X-Shopify-Access-Token'));
    }

    public function testQueryDoesntRepeatAFailedRefreshBeforeSendingTheQuery(): void
    {
        // Due for a refresh but still valid, so the query goes ahead with it after the refresh fails
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([
            new Response(503),
            new Response(200, [], '{"data":{"shop":{"name":"Test shop"}}}'),
        ]);

        self::assertSame(['name' => 'Test shop'], $this->_api()->query('{ shop { name } }'));
        self::assertCount(2, $this->_requests);
        self::assertSame('access-1', $this->_requests[1]['request']->getHeaderLine('X-Shopify-Access-Token'));
    }

    public function testUpgradeExchangesTheNonExpiringToken(): void
    {
        $record = new AccessToken();
        $record->accessToken = StringHelper::encenc('shpat_old');
        $record->save();
        $this->_mockResponses([$this->_tokenResponse('access-1', 'refresh-1')]);

        self::assertTrue($this->_api()->hasNonExpiringAccessToken());

        $this->_api()->upgradeAccessToken();

        $params = $this->_requestParams(0);
        self::assertSame('urn:ietf:params:oauth:grant-type:token-exchange', $params['grant_type']);
        self::assertSame('shpat_old', $params['subject_token']);
        self::assertSame('1', $params['expiring']);
        self::assertFalse($this->_api()->hasNonExpiringAccessToken());
        self::assertSame('access-1', $this->_api()->getAccessToken());
    }

    public function testUpgradeThatCantBeSavedReportsAFailure(): void
    {
        $record = new AccessToken();
        $record->accessToken = StringHelper::encenc('shpat_old');
        $record->save();
        $this->_mockResponses([$this->_tokenResponse('access-1', 'refresh-1')]);

        $handler = fn(ModelEvent $event) => $event->isValid = false;
        Event::on(AccessToken::class, ActiveRecord::EVENT_BEFORE_UPDATE, $handler);

        try {
            $this->_api()->upgradeAccessToken();
            self::fail('The upgrade should have thrown.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Couldn’t save', $e->getMessage());
        } finally {
            Event::off(AccessToken::class, ActiveRecord::EVENT_BEFORE_UPDATE, $handler);
        }

        self::assertTrue($this->_api()->hasNonExpiringAccessToken());
    }

    public function testTokenDueForRefreshIsUsedWithoutWaitingWhileAnotherProcessRefreshes(): void
    {
        // Within the refresh leeway, but still valid for another minute
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 60);
        $this->_mockResponses([]);

        $mutex = Craft::$app->getMutex();
        self::assertTrue($mutex->acquire('shopify:access-token'));

        try {
            self::assertSame('access-1', $this->_api()->getAccessToken());
        } finally {
            $mutex->release('shopify:access-token');
        }

        self::assertCount(0, $this->_requests);
    }

    public function testKeepaliveOnlyAppliesToExpiringTokensThatHaventBeenRefreshedRecently(): void
    {
        $this->_saveToken('access-1', 'refresh-1', expiresIn: 3000);
        self::assertFalse($this->_api()->isAccessTokenStale());

        $record = $this->_api()->getAccessTokenRecord();
        $record->lastRefreshedAt = Db::prepareDateForDb(new \DateTime('-8 days'));
        $record->save(false);
        self::assertTrue($this->_api()->isAccessTokenStale());
    }

    private function _api(): Api
    {
        return Plugin::getInstance()->getApi();
    }

    private function _saveToken(string $accessToken, string $refreshToken, int $expiresIn, string $siteUrl = self::SITE_URL, string $clientId = 'client-a'): void
    {
        $record = new AccessToken();
        $record->accessToken = StringHelper::encenc($accessToken);
        $record->refreshToken = StringHelper::encenc($refreshToken);
        $record->expiresAt = Db::prepareDateForDb(new \DateTime('@' . (time() + $expiresIn)));
        $record->lastRefreshedAt = Db::prepareDateForDb(new \DateTime());
        $record->clientId = $clientId;
        $record->siteUrl = $siteUrl;
        $record->save(false);
    }

    private function _tokenResponse(string $accessToken, string $refreshToken, int $expiresIn = 3600): Response
    {
        return new Response(200, [], json_encode([
            'access_token' => $accessToken,
            'scope' => 'read_products',
            'expires_in' => $expiresIn,
            'refresh_token' => $refreshToken,
            'refresh_token_expires_in' => 7776000,
        ]));
    }

    /**
     * @param Response[] $responses
     */
    private function _mockResponses(array $responses): void
    {
        $this->_requests = [];
        $handler = HandlerStack::create(new MockHandler($responses));
        $handler->push(Middleware::history($this->_requests));

        Craft::$container->set(Client::class, function($container, array $params) use ($handler): Client {
            return new Client(['handler' => $handler] + ($params[0] ?? []));
        });
    }

    private function _requestParams(int $index): array
    {
        parse_str((string)$this->_requests[$index]['request']->getBody(), $params);
        return $params;
    }
}
