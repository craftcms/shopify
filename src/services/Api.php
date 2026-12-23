<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\services;

use Craft;
use craft\base\Component;
use craft\helpers\App;
use craft\helpers\ArrayHelper;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use craft\shopify\auth\OAuthFlow;
use craft\shopify\clients\GraphqlClient;
use craft\shopify\db\Table;
use craft\shopify\enums\ApiVersion;
use craft\shopify\enums\WebhookTopics;
use craft\shopify\events\DefineGqlFieldsEvent;
use craft\shopify\events\DefineGqlQueryArgumentsEvent;
use craft\shopify\exceptions\ShopifyApiCommunicationException;
use craft\shopify\exceptions\ShopifyApiException;
use craft\shopify\jobs\RefreshAccessToken;
use craft\shopify\Plugin;
use craft\shopify\records\AccessToken;
use craft\shopify\records\ShopifyData;
use GraphQL\Mutation;
use GraphQL\Query;
use GraphQL\QueryBuilder\QueryBuilder;
use GraphQL\Variable;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Collection;
use yii\base\InvalidConfigException;

/**
 * Shopify API service.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 3.0
 *
 * @property-read void $products
 */
class Api extends Component
{
    /**
     * @since 7.0.0
     */
    public const API_ACCESS_TOKEN_ENV_VAR = 'SHOPIFY_API_ACCESS_TOKEN';

    /**
     * @event DefineGqlFieldsEvent Triggered while building a GraphQL query for retrieving Product resources from Shopify.
     * @since 7.0.0
     */
    public const EVENT_DEFINE_PRODUCT_GQL_FIELDS = 'defineProductGqlFields';

    /**
     * @event DefineGqlQueryArgumentsEvent Triggered while building a GraphQL query's arguments for resources from Shopify.
     * @since 7.0.0
     */
    public const EVENT_DEFINE_GQL_QUERY_ARGUMENTS = 'defineGqlQueryArguments';

    /**
     * @var int An expiring access token is refreshed when it has fewer than this many seconds left.
     * @since 8.5.0
     */
    public const TOKEN_REFRESH_LEEWAY = 300;

    /**
     * @var int An expiring access token is refreshed in the background when it hasn’t been refreshed for this many
     * seconds, so the refresh token doesn’t expire on a site that rarely calls the API.
     * @since 8.5.0
     */
    public const TOKEN_KEEPALIVE_INTERVAL = 604800;

    private const TOKEN_LOCK_NAME = 'shopify:access-token';

    /**
     * @var string|null
     */
    private ?string $_accessToken = null;

    /**
     * @var int|null When the current access token expires, or null if it doesn’t
     */
    private ?int $_accessTokenExpiresAt = null;

    /**
     * @var GraphqlClient|null
     */
    private ?GraphqlClient $_gqlClient = null;

    /**
     * @var string|null The access token the GraphQL client was built with
     */
    private ?string $_gqlClientToken = null;

    /**
     * @return string[]
     * @since 5.3.0
     */
    public function getSupportedApiVersions(): array
    {
        return array_column(ApiVersion::cases(), 'value');
    }

    /**
     * @return WebhookTopics[]
     * @since 8.0.0
     */
    public function getWebhookTopics(): array
    {
        return WebhookTopics::cases();
    }

    /**
     * @return Query
     * @since 6.0.0
     */
    public function getShopGql(): Query
    {
        $fields = [
            'id',
            'billingAddress' => [
                'address1',
                'address2',
                'city',
                'company',
                'country',
                'countryCodeV2',
                'formatted',
                'formattedArea',
                'id',
                'latitude',
                'longitude',
                'phone',
                'province',
                'provinceCode',
                'zip',
            ],
            'contactEmail',
            'createdAt',
            'currencyCode',
            'description',
            'email',
            'ianaTimezone',
            'marketingSmsConsentEnabledAtCheckout',
            'myshopifyDomain',
            'name',
            'orderNumberFormatPrefix',
            'orderNumberFormatSuffix',
            'taxesIncluded',
            'taxShipping',
            'timezoneAbbreviation',
            'updatedAt',
            'url',
            'weightUnit',
        ];

        return $this->createQuery('shop', $fields);
    }

    /**
     * @return Query
     * @since 7.2.0
     */
    public function getShopLocalesGql(): Query
    {
        return $this->createQuery('shopLocales', [
            'locale',
            'primary',
        ], function(QueryBuilder $builder) {
            $builder->setArgument('published', true);
        });
    }

    /**
     * @param bool $update
     * @return array|null
     * @since 6.0.0
     */
    public function getShop(bool $update = false): ?array
    {
        $shop = null;

        // Check if the data is synced into the DB
        $shopRecord = ShopifyData::findOne(['type' => 'Shop']);
        if ($shopRecord && !$update) {
            return Json::decodeIfJson($shopRecord->data);
        }

        // Sync the data from the API
        try {
            $response = $this->query($this->getShopGql());

            if (empty($response)) {
                throw new \Exception('Shop data not found in the response.');
            }

            if (!$shopRecord) {
                $shopRecord = new ShopifyData();
            }

            $shopRecord->shopifyGid = $response['id'];
            $shopRecord->type = 'Shop';
            $shopRecord->data = $response;

            if (!$shopRecord->save()) {
                // Get the first error message from the record, if available:
                $errors = $shopRecord->getErrors();
                $firstError = array_shift($errors)[0] ?? ['Unknown error'];

                throw new \Exception('Failed to save shop data: ' . implode(', ', $firstError));
            }

            $shop = $shopRecord->data;
        } catch (\Exception $e) {
            Craft::error('Failed to sync Shopify shop data: ' . $e->getMessage(), __METHOD__);
        }

        return $shop;
    }

    /**
     * @param string|null $id
     * @return Query
     * @since 6.0.0
     */
    public function getProductGql(?string $id = null): Query
    {
        // Create contextual pricing fields (if required)
        $contextualPricingCountries = Plugin::getInstance()->getSettings()->getContextualPricingCountries();
        $contextualPricing = [];

        if ($contextualPricingCountries) {
            $contextualPricingCountries = explode(',', $contextualPricingCountries);
            foreach ($contextualPricingCountries as $country) {
                // Keys cannot contain whitespace:
                $key = trim($country);

                // Empty key, or not the right length?
                if (!$key || strlen($key) !== 2) {
                    continue;
                }

                // We request prices using the proper nested GQL params, but alias it to a key like `ukContextualPricing`:
                $contextualPricing[strtolower($key) . 'ContextualPricing:contextualPricing(context:{country:' . $key . '})'] = [
                    'price' => [
                        'amount',
                        'currencyCode',
                    ],
                    'compareAtPrice' => [
                        'amount',
                        'currencyCode',
                    ],
                ];
            }
        }

        // Create translations fields (if required)
        $translations = [];
        if (in_array('productTranslations', Plugin::getInstance()->getSettings()->getAdditionalFeatures())) {
            try {
                $cacheKey = 'shopify:shopLocales:' . Plugin::getInstance()->getSettings()->getHostName();
                $locales = Craft::$app->getCache()->getOrSet($cacheKey, function() {
                    return $this->query($this->getShopLocalesGql());
                }, 86400);

                if (empty($locales)) {
                    throw new \Exception('Shop locales data not found in the response.');
                }

                foreach ($locales as $locale) {
                    if ($locale['primary']) {
                        continue;
                    }

                    $localeKey = sprintf('translations_%1$s: translations(locale:"%1$s")', $locale['locale']);
                    $translations[$localeKey] = ['key', 'value'];
                }
            } catch (\Exception $e) {
                Craft::error($e->getMessage(), __METHOD__);
            }
        }

        $fields = [
            'edges' => [
                'node' => [
                    'descriptionHtml',
                    'createdAt',
                    'handle',
                    'id',
                    'media' => [
                        'edges' => [
                            'node' => [
                                'mediaContentType',
                                'alt',
                                'id',
                                '... on MediaImage' => [
                                    'createdAt',
                                    'updatedAt',
                                    'image' => [
                                        'altText',
                                        'height',
                                        'width',
                                        'url',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'metafields' => [
                        'edges' => [
                            'node' => [
                                'id',
                                'key',
                                'value',
                            ],
                        ],
                    ],
                    'options' => [
                        'id',
                        'name',
                        'position',
                        'values',
                        'optionValues' => [
                            'id',
                            'name',
                            'hasVariants',
                        ],
                    ],
                    'productType',
                    'publishedAt',
                    'status',
                    'tags',
                    'templateSuffix',
                    'title',
                    'totalInventory',
                    'updatedAt',
                    'variants' => [
                        'edges' => [
                            'node' => array_merge(
                                $contextualPricing,
                                [
                                'id',
                                'barcode',
                                'compareAtPrice',
                                'createdAt',
                                'displayName',
                                'price',
                                'sku',
                                'taxable',
                                'title',
                                'updatedAt',
                                'position',
                                'image' => [
                                    'altText',
                                    'height',
                                    'id',
                                    'url',
                                    'width',
                                    'originalSrc',
                                    'src',
                                    'transformedSrc',
                                ],
                                'inventoryItem' => [
                                    'id',
                                    'countryCodeOfOrigin',
                                    'createdAt',
                                    'updatedAt',
                                    'sku',
                                    'tracked',
                                    'unitCost' => [
                                        'amount',
                                        'currencyCode',
                                    ],
                                ],
                                'inventoryPolicy',
                                'inventoryQuantity',
                                'metafields' => [
                                    'edges' => [
                                        'node' => [
                                            'id',
                                            'key',
                                            'value',
                                        ],
                                    ],
                                ],
                                'product' => [
                                    'id',
                                ],
                                'selectedOptions' => [
                                    'name',
                                    'value',
                                ],
                            ]),
                        ],
                    ],
                    'vendor',
                    // Add translations to the products query
                    ...$translations,
                ],
            ],
        ];

        if ($this->hasEventHandlers(self::EVENT_DEFINE_PRODUCT_GQL_FIELDS)) {
            $event = new DefineGqlFieldsEvent([
                'fields' => $fields,
            ]);
            $this->trigger(self::EVENT_DEFINE_PRODUCT_GQL_FIELDS, $event);
            $fields = $event->fields;
        }

        return $this->createQuery('products', $fields, function(QueryBuilder $builder) use ($id) {
            if ($id) {
                // Extract the numeric ID from a full GID or pass through a bare numeric ID
                $id = StringHelper::afterLast($id, '/') ?: $id;

                $builder->setArgument('query', sprintf('id:%s', $id));
            }
        });
    }

    /**
     * @param $key
     * @param $value
     * @param QueryBuilder $builderQuery
     * @return void
     */
    private function _prepQueryBuilder($key, $value, QueryBuilder $builderQuery): void
    {
        if (is_array($value)) {
            $subQueryBuilder = (new QueryBuilder($key));
            foreach ($value as $k => $v) {
                $this->_prepQueryBuilder($k, $v, $subQueryBuilder);
            }

            $value = $subQueryBuilder->getQuery();
        }

        $builderQuery->selectField($value);
    }

    /**
     * @param string $name
     * @param array $fields
     * @param callable|null $beforeFields
     * @return Query
     * @since 6.0.0
     */
    public function createQuery(string $name, array $fields, callable $beforeFields = null): Query
    {
        $builder = new QueryBuilder($name);

        if ($beforeFields !== null) {
            $beforeFields($builder);
        }

        foreach ($fields as $key => $value) {
            $this->_prepQueryBuilder($key, $value, $builder);
        }

        $query = $builder->getQuery();

        if ($this->hasEventHandlers(self::EVENT_DEFINE_GQL_QUERY_ARGUMENTS)) {
            $event = new DefineGqlQueryArgumentsEvent([
                'fieldName' => $query->getFieldName(),
                'arguments' => $query->getArguments(),
            ]);
            $this->trigger(self::EVENT_DEFINE_GQL_QUERY_ARGUMENTS, $event);
            $query->setArguments($event->arguments);
        }

        return $query;
    }

    /**
     * Run a GraphQL query against the Shopify API.
     *
     * If you need to control how a response is unpacked, use {@see getGqlClient()} directly.
     *
     * Under normal circumstances, the selected fields (including `userErrors`, when requested) are returned as an array.
     *
     * @param Query|string $query
     * @param array|null $variables
     * @return mixed Typically an array with the same structure as the selection, or `null` for nonexistent nodes.
     * @throws ShopifyApiException when the response looks unusual (i.e. an `errors` key is present, a `data` key was not returned, or `userErrors` was populated), or on a low-level communication failure
     * @throws \RuntimeException if a session can't be established
     * @since 6.0.0
     */
    public function query(Query|string $query, ?array $variables = null): mixed
    {
        // An invalid session will cause everything to fail:
        if (!$this->connect()) {
            throw new \RuntimeException($this->getAccessTokenProblem() ?? Craft::t('shopify', 'No Shopify session available. Please check your credentials and re-authorize the application, if necessary.'));
        }

        $payload = ['query' => (string)$query];

        if ($variables) {
            $payload['variables'] = $variables;
        }

        try {
            try {
                $body = $this->getGqlClient()->query($payload);
            } catch (ShopifyApiCommunicationException $e) {
                // Shopify can retire an expiring token before it expires, so get a new one and try once more
                if ($e->getCode() !== 401) {
                    throw $e;
                }

                $accessToken = $this->refreshAccessToken($this->_accessToken);

                if (!$accessToken) {
                    // Stop sending the rejected token, and say why the app must be authorized again, if we know
                    $this->_accessToken = null;
                    $this->_accessTokenExpiresAt = null;

                    if ($problem = $this->getAccessTokenProblem()) {
                        throw new \RuntimeException($problem, 0, $e);
                    }

                    throw $e;
                }

                $this->_accessToken = $accessToken;
                $body = $this->getGqlClient()->query($payload);
            }

            if (array_key_exists('errors', $body)) {
                $message = $body['errors'];

                // https://shopify.dev/docs/api/admin-graphql/2025-10#status-and-error-codes
                // Some low-level errors (like an unavailable shop) are reported as a single string.
                // Others need to be unpacked from an array:
                if (is_array($message)) {
                    $message = $message[0]['message'];
                    // (Shopify also suggests that 400 errors may have a key like `query`, but we haven't observed this!)
                }

                throw new ShopifyApiException($message);
            }

            // GraphQL responses are always nested inside a `data` key:
            if (!isset($body['data'])) {
                throw new ShopifyApiException('No data was returned from the GraphQL query.');
            }

            $data = $body['data'];

            // Queries and mutations have implicit "names" based on the procedure, which is where our data will be in the response.
            // The name itself doesn't matter (we are only sending one query or mutation at a time), so we can just unwrap the "first" item:
            $data = ArrayHelper::firstValue($data);

            // The query may have selected `userErrors`, so we should check and throw:
            if (!empty($data['userErrors'])) {
                Craft::error('A GraphQL response included `userErrors`: ' . join(', ', array_column($data['userErrors'], 'message')), __METHOD__);
                throw new ShopifyApiException($data['userErrors'][0]['message']);
            }

            return $data;
        } catch (ShopifyApiCommunicationException $e) {
            // We only intercept communication-related exceptions, here.
            // Everything else (like a query or mutation issue) is allowed to bubble out so it can be reported to the user.
            Craft::error('Could not run GraphQL query: ' . $e->getMessage(), __METHOD__);

            // Re-throw as a generic API error:
            throw new ShopifyApiException('An issue occurred while communicating with the Shopify API. Check the logs for more information.', 0, $e);
        }
    }

    /**
     * Queries the data table for records of the specified type, optionally owned by one or more "parent" objects.
     *
     * @param string $type
     * @param string|false|null $parentId
     * @param bool $returnRecords
     * @return Collection
     * @since 6.0.0
     */
    public function getShopifyDataByType(string $type, array|string|null|false $parentId = null, bool $returnRecords = false): Collection
    {
        $criteria = ['type' => $type];
        if ($parentId !== null) {
            $criteria['parentId'] = $parentId ?: null;
        }

        $data = ShopifyData::find()
            ->where($criteria)
            ->orderBy(['position' => SORT_ASC, 'id' => SORT_ASC])
            ->collect();

        // The caller can request the raw database rows, instead of just the `data` JSON column:
        if ($returnRecords) {
            return $data;
        }

        return $data->map(fn($record) => $record->data);
    }

    /**
     * Returns or sets up a GraphQL API client.
     *
     * @see query()
     * @return GraphqlClient
     * @since 6.0.0
     */
    public function getGqlClient(): GraphqlClient
    {
        // Only reconnect once the token has expired. query() has just connected, and a refresh that failed there
        // left a token that’s due for a refresh but still works, so trying again here would only repeat the failure.
        if ($this->_accessTokenExpiresAt !== null && $this->_accessTokenExpiresAt <= time()) {
            $this->connect();
        }

        if (!$this->_accessToken) {
            throw new InvalidConfigException('Unable to initialize API session. Check that your API credentials are correct and that you have authorized the app.');
        }

        // Expiring tokens change every hour, so the client is rebuilt whenever the token does
        if ($this->_gqlClient === null || $this->_gqlClientToken !== $this->_accessToken) {
            $pluginSettings = Plugin::getInstance()->getSettings();

            $this->_gqlClient = new GraphqlClient(
                $pluginSettings->getHostName(true),
                $this->_accessToken,
                $pluginSettings->getApiVersion(),
            );
            $this->_gqlClientToken = $this->_accessToken;
        }

        return $this->_gqlClient;
    }

    /**
     * Ensures the service is initialized with a shop hostname and a valid access token.
     *
     * Returns true if the plugin is authorized and ready to make API calls, false otherwise.
     *
     * @return bool
     * @since 8.0
     */
    public function connect(): bool
    {
        if ($this->_accessToken !== null && ($this->_accessTokenExpiresAt === null || !$this->_expiresSoon($this->_accessTokenExpiresAt))) {
            return true;
        }

        $this->_accessToken = null;
        $this->_accessTokenExpiresAt = null;

        $pluginSettings = Plugin::getInstance()->getSettings();

        if (!$pluginSettings->getClientId(true) || !$pluginSettings->getClientSecret(true)) {
            return false;
        }

        $this->_accessToken = $this->getAccessToken();

        return $this->_accessToken !== null;
    }

    /**
     * Returns a valid access token, refreshing an expiring token when it’s about to expire.
     *
     * When an authorization code and shop are passed, the code is exchanged for a new expiring token instead.
     *
     * @param string|null $code An authorization code from the OAuth callback
     * @param string|null $shop The shop hostname the code was issued for
     * @param bool $forceRefresh Deprecated in 8.5.0 and ignored. Use {@see refreshAccessToken()} to force a refresh.
     * @return string|null
     * @since 7.0.0
     */
    public function getAccessToken(?string $code = null, ?string $shop = null, bool $forceRefresh = false): ?string
    {
        if ($code && $shop) {
            try {
                // Authorizing and refreshing at the same time leaves one of the two tokens already retired
                return $this->_withTokenLock(fn() => $this->_requestToken($shop, [
                    'code' => $code,
                    'expiring' => 1,
                ], true, 10));
            } catch (\Exception $e) {
                Craft::error('Could not get access token from Shopify: ' . $e->getMessage(), __METHOD__);
                throw $e;
            }
        }

        $record = $this->getAccessTokenRecord();

        // Non-expiring tokens are read the way they always were
        if (!$record?->isExpiring()) {
            $this->_accessTokenExpiresAt = null;
            return Plugin::getInstance()->getSettings()->getAccessToken() ?: null;
        }

        if ($this->getAccessTokenProblem($record) !== null) {
            return null;
        }

        $expiresAt = $this->_timestamp($record->expiresAt);

        if (!$this->_expiresSoon($expiresAt)) {
            $this->_accessTokenExpiresAt = $expiresAt;
            return $this->_decrypt($record->accessToken);
        }

        // Web requests, like webhooks that Shopify gives five seconds, keep using a token that still works and leave
        // the refresh to the queue
        if ($expiresAt > time() && $this->_isWebRequest()) {
            // The token still works, so failing to queue its refresh mustn’t stop this request
            try {
                if (Craft::$app->getCache()->add('shopify:token-refresh-queued', true, self::TOKEN_REFRESH_LEEWAY)) {
                    Craft::$app->getQueue()->push(new RefreshAccessToken());
                }
            } catch (\Throwable $e) {
                Craft::warning('Couldn’t queue a refresh of the Shopify access token: ' . $e->getMessage(), __METHOD__);
            }

            $this->_accessTokenExpiresAt = $expiresAt;
            return $this->_decrypt($record->accessToken);
        }

        return $this->refreshAccessToken();
    }

    /**
     * Refreshes an expiring access token and returns the current one.
     *
     * Only one process refreshes at a time. A process that waited for another one uses the token it saved, unless
     * that token is about to expire too, or it’s the one Shopify just rejected.
     *
     * @param string|null $rejectedToken A token Shopify just rejected, which is replaced even if it hasn’t expired
     * @param bool $force Whether to refresh a token that’s still valid, which keeps the refresh token from expiring
     * @return string|null The access token, or null if there’s no valid token
     * @since 8.5.0
     */
    public function refreshAccessToken(?string $rejectedToken = null, bool $force = false): ?string
    {
        // While the current token still works, don’t wait for another process that’s refreshing it, so requests
        // like webhooks (which Shopify gives five seconds) aren’t held up. Only wait when there’s no usable token.
        if ($this->_usableAccessToken($rejectedToken) !== null && !$force) {
            $timeout = 0;
        } else {
            $timeout = Craft::$app->getRequest()->getIsConsoleRequest() ? 15 : 3;
        }

        // Web requests share one budget between waiting for the lock and refreshing, so a webhook still has time to
        // run after a refresh
        $deadline = $this->_isWebRequest() ? microtime(true) + 3 : null;

        return $this->_withTokenLock(function() use ($rejectedToken, $force, $deadline): ?string {
            $record = $this->getAccessTokenRecord();

            if (!$record?->isExpiring() || $this->getAccessTokenProblem($record) !== null) {
                return null;
            }

            $accessToken = $this->_decrypt($record->accessToken);
            $expiresAt = $this->_timestamp($record->expiresAt);

            if (!$force && $accessToken !== $rejectedToken && !$this->_expiresSoon($expiresAt)) {
                $this->_accessTokenExpiresAt = $expiresAt;
                return $accessToken;
            }

            $requestTimeout = $deadline !== null ? $deadline - microtime(true) : null;

            if ($requestTimeout !== null && $requestTimeout < 0.5) {
                Craft::warning('Not enough time left in this request to refresh the Shopify access token.', __METHOD__);
                return $this->_usableAccessToken($rejectedToken);
            }

            try {
                return $this->_requestToken(Plugin::getInstance()->getSettings()->getHostName(true), [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $this->_decrypt($record->refreshToken),
                ], timeout: $requestTimeout);
            } catch (ClientException $e) {
                // Shopify answers 401 with `invalid_grant` or `invalid_request` for a refresh token it won’t accept
                // again: expired, already replaced, or revoked. Other errors, such as the 400 for a client secret
                // that was just rotated, may go away, so they don’t stop further refreshes.
                if ($e->getResponse()->getStatusCode() === 401 && in_array($this->_errorCode($e), ['invalid_grant', 'invalid_request'], true)) {
                    $record->lastError = $this->_errorDescription($e);
                    $record->save(false);
                    Craft::error('Shopify rejected the refresh token, so the app must be authorized again: ' . $record->lastError, __METHOD__);
                    return null;
                }

                Craft::error('Couldn’t refresh the Shopify access token: ' . $this->_errorDescription($e), __METHOD__);
            } catch (GuzzleException|\RuntimeException $e) {
                // Shopify keeps the refresh token valid after a lost response, or one we couldn’t save, so the next
                // attempt can use it again
                Craft::warning('Couldn’t refresh the Shopify access token. It will be retried on the next request: ' . $e->getMessage(), __METHOD__);
            }

            // The current token still works until it expires
            return $this->_usableAccessToken($rejectedToken);
        }, fn() => $this->_usableAccessToken($rejectedToken), $timeout);
    }

    /**
     * Returns the stored expiring access token if it can still be used, even though it may be due for a refresh.
     */
    private function _usableAccessToken(?string $rejectedToken): ?string
    {
        $record = $this->getAccessTokenRecord();

        if (!$record?->isExpiring() || $this->getAccessTokenProblem($record) !== null) {
            return null;
        }

        $accessToken = $this->_decrypt($record->accessToken);
        $expiresAt = $this->_timestamp($record->expiresAt);

        if ($accessToken === $rejectedToken || $expiresAt === null || $expiresAt <= time()) {
            return null;
        }

        $this->_accessTokenExpiresAt = $expiresAt;
        return $accessToken;
    }

    /**
     * Exchanges the stored non-expiring access token for an expiring one.
     *
     * Shopify permanently invalidates the old token, so any other environment that uses it stops working. Repeating
     * the exchange within seven days returns the same token pair, so it’s safe to retry if saving it failed.
     *
     * @throws \Exception if there’s no non-expiring token to upgrade, or Shopify rejects the exchange
     * @since 8.5.0
     */
    public function upgradeAccessToken(): void
    {
        if (!Craft::$app->getDb()->columnExists(Table::ACCESS_TOKENS, 'refreshToken')) {
            throw new \Exception(Craft::t('shopify', 'Run `craft up` to finish updating the Shopify plugin before upgrading the access token.'));
        }

        $this->_withTokenLock(function() {
            if ($this->getAccessTokenRecord()?->isExpiring()) {
                throw new \Exception(Craft::t('shopify', 'The access token already expires.'));
            }

            $settings = Plugin::getInstance()->getSettings();
            $accessToken = $settings->getAccessToken();

            if (!$accessToken) {
                throw new \Exception(Craft::t('shopify', 'There’s no access token to upgrade. Authorize the app instead.'));
            }

            try {
                $this->_requestToken($settings->getHostName(true), [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
                    'subject_token' => $accessToken,
                    'subject_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token',
                    'requested_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token',
                    'expiring' => 1,
                ], true, 10);
            } catch (ClientException $e) {
                throw new \Exception(Craft::t('shopify', 'Shopify rejected the upgrade, so the app must be authorized again. ({error})', ['error' => $this->_errorDescription($e)]), 0, $e);
            }
        });
    }

    /**
     * Records this environment as the owner of the access token, after the primary site’s URL changed.
     *
     * @throws \RuntimeException if the token record couldn’t be saved
     * @since 8.5.0
     */
    public function claimAccessToken(): void
    {
        $this->_withTokenLock(function() {
            $record = $this->getAccessTokenRecord();

            if ($record) {
                $record->siteUrl = $this->getEnvironmentSiteUrl();

                if (!$record->save(false)) {
                    throw new \RuntimeException(Craft::t('shopify', 'Couldn’t save the Shopify access token in the database.'));
                }
            }
        });
    }

    /**
     * Returns whether the plugin uses a non-expiring access token, which can be upgraded with {@see upgradeAccessToken()}.
     *
     * @since 8.5.0
     */
    public function hasNonExpiringAccessToken(): bool
    {
        return !$this->getAccessTokenRecord()?->isExpiring() && Plugin::getInstance()->getSettings()->getAccessToken() !== '';
    }

    /**
     * Returns whether the stored token expires and hasn’t been refreshed within {@see TOKEN_KEEPALIVE_INTERVAL}.
     *
     * @since 8.5.0
     */
    public function isAccessTokenStale(): bool
    {
        $record = $this->getAccessTokenRecord();

        if (!$record?->isExpiring() || $this->getAccessTokenProblem($record) !== null) {
            return false;
        }

        $lastRefreshedAt = $this->_timestamp($record->lastRefreshedAt);

        return $lastRefreshedAt === null || $lastRefreshedAt + self::TOKEN_KEEPALIVE_INTERVAL <= time();
    }

    /**
     * Returns the stored access token record, if there is one.
     *
     * @since 8.5.0
     */
    public function getAccessTokenRecord(): ?AccessToken
    {
        /** @var AccessToken|null */
        return AccessToken::find()->one();
    }

    /**
     * Returns why the stored expiring access token can’t be used in this environment, or null if it can.
     *
     * @since 8.5.0
     */
    public function getAccessTokenProblem(?AccessToken $record = null): ?string
    {
        $record ??= $this->getAccessTokenRecord();

        if (!$record?->isExpiring()) {
            return null;
        }

        if ($record->lastError) {
            return Craft::t('shopify', 'Shopify rejected the access token, so the app must be authorized again. ({error})', ['error' => $record->lastError]);
        }

        if ($record->clientId && $record->clientId !== Plugin::getInstance()->getSettings()->getClientId(true)) {
            return Craft::t('shopify', 'The access token belongs to a different Shopify app. Authorize this environment with its own Shopify app.');
        }

        if ($this->isAccessTokenFromAnotherSite($record)) {
            return Craft::t('shopify', 'The access token belongs to {url}. Authorize this environment with its own Shopify app.', ['url' => $record->siteUrl]);
        }

        if (!$this->_canDecrypt($record)) {
            return Craft::t('shopify', 'The access token can’t be decrypted with this environment’s security key. Authorize this environment with its own Shopify app, or use the security key of the environment that authorized it.');
        }

        return null;
    }

    /**
     * Returns whether the stored access token’s only problem is that it was authorized under a different primary site
     * URL, so this environment can claim it with {@see claimAccessToken()}.
     *
     * @since 8.5.0
     */
    public function canClaimAccessToken(): bool
    {
        $record = $this->getAccessTokenRecord();

        return $record?->isExpiring()
            && !$record->lastError
            && (!$record->clientId || $record->clientId === Plugin::getInstance()->getSettings()->getClientId(true))
            && $this->_canDecrypt($record)
            && $this->isAccessTokenFromAnotherSite($record);
    }

    /**
     * Returns whether the stored access token was authorized by an environment with a different primary site URL,
     * such as when a database is copied from production.
     *
     * @since 8.5.0
     */
    public function isAccessTokenFromAnotherSite(?AccessToken $record = null): bool
    {
        $record ??= $this->getAccessTokenRecord();
        $siteUrl = $this->getEnvironmentSiteUrl();

        return $record?->siteUrl && $siteUrl && $record->siteUrl !== $siteUrl;
    }

    /**
     * Returns the primary site’s base URL, which tells this environment apart from others that share its database.
     *
     * Returns null when the URL comes from the `@web` alias that Craft sets from the request, because console requests
     * (like the queue) can’t resolve it the same way.
     *
     * @since 8.5.0
     */
    public function getEnvironmentSiteUrl(): ?string
    {
        $site = Craft::$app->getSites()->getPrimarySite();
        $baseUrl = (string)$site->getBaseUrl(false);

        // Resolve a leading environment variable to see whether its value relies on `@web`
        if (preg_match('/^\$(\w+)/', $baseUrl, $match)) {
            $baseUrl = App::env($match[1]) . substr($baseUrl, strlen($match[0]));
        }

        if (str_contains($baseUrl, '@web') && Craft::$app->getRequest()->isWebAliasSetDynamically) {
            return null;
        }

        $url = $site->getBaseUrl();

        if (!$url || !preg_match('/^https?:\/\//i', $url)) {
            return null;
        }

        return rtrim($url, '/');
    }

    /**
     * Sends a request to Shopify’s token endpoint and saves the token it returns.
     *
     * @param bool $setOwner Whether to record this environment and app as the token’s owner
     * @param float|null $timeout How many seconds the request may take, if not the default for this kind of request
     * @throws GuzzleException
     */
    private function _requestToken(string $shop, array $params, bool $setOwner = false, ?float $timeout = null): string
    {
        $settings = Plugin::getInstance()->getSettings();
        $timeout ??= $this->_isWebRequest() ? 3 : 10;

        $response = Craft::createGuzzleClient()->post('https://' . $shop . OAuthFlow::ACCESS_TOKEN_POST_PATH, [
            // Other processes wait on the token lock while this runs, so don’t let a slow response hold it. Web
            // requests, like webhooks, only refresh when the token has expired, and must answer quickly.
            'connect_timeout' => min($timeout, $this->_isWebRequest() ? 2 : 5),
            'timeout' => $timeout,
            'form_params' => [
                'client_id' => $settings->getClientId(true),
                'client_secret' => $settings->getClientSecret(true),
            ] + $params,
        ]);

        $body = json_decode((string)$response->getBody(), true);

        if (!isset($body['access_token'])) {
            throw new \RuntimeException('No access token returned from Shopify.');
        }

        $now = time();
        $record = $this->getAccessTokenRecord() ?? new AccessToken();
        $record->accessToken = StringHelper::encenc($body['access_token']);
        $record->refreshToken = isset($body['refresh_token']) ? StringHelper::encenc($body['refresh_token']) : null;
        $record->expiresAt = isset($body['expires_in']) ? $this->_dbDate($now + (int)$body['expires_in']) : null;
        $record->refreshTokenExpiresAt = isset($body['refresh_token_expires_in']) ? $this->_dbDate($now + (int)$body['refresh_token_expires_in']) : null;
        $record->lastRefreshedAt = $this->_dbDate($now);
        $record->lastError = null;

        if ($setOwner) {
            $record->clientId = $settings->getClientId(true);
            $record->siteUrl = $this->getEnvironmentSiteUrl();
        }

        if (!$record->save()) {
            // Don’t report success with a token the next request can’t find. Shopify returns the same token pair
            // when the request is repeated, so the caller can retry.
            $errors = $record->getFirstErrors();
            throw new \RuntimeException('Couldn’t save the Shopify access token in the database. ' . (reset($errors) ?: 'Unknown error'));
        }

        $settings->setAccessToken($body['access_token']);
        $this->_accessToken = $body['access_token'];
        $this->_accessTokenExpiresAt = isset($body['expires_in']) ? $now + (int)$body['expires_in'] : null;

        return $body['access_token'];
    }

    /**
     * Runs the callback while holding the lock that serializes token requests across processes.
     *
     * @param callable|null $onTimeout Called instead when the lock isn’t free in time. Without it, an exception is thrown.
     * @param int $timeout How many seconds to wait for the lock
     */
    private function _withTokenLock(callable $callback, ?callable $onTimeout = null, int $timeout = 15): mixed
    {
        $mutex = Craft::$app->getMutex();

        if (!$mutex->acquire(self::TOKEN_LOCK_NAME, $timeout)) {
            Craft::warning('Timed out waiting for another process to update the Shopify access token.', __METHOD__);

            if ($onTimeout) {
                return $onTimeout();
            }

            throw new \Exception(Craft::t('shopify', 'Another process is updating the Shopify access token. Try again in a moment.'));
        }

        try {
            return $callback();
        } finally {
            $mutex->release(self::TOKEN_LOCK_NAME);
        }
    }

    private function _isWebRequest(): bool
    {
        return !Craft::$app->getRequest()->getIsConsoleRequest();
    }

    private function _expiresSoon(?int $timestamp): bool
    {
        return $timestamp === null || $timestamp - self::TOKEN_REFRESH_LEEWAY <= time();
    }

    private function _timestamp(?string $date): ?int
    {
        return $date ? DateTimeHelper::toDateTime($date)->getTimestamp() : null;
    }

    private function _dbDate(int $timestamp): string
    {
        return Db::prepareDateForDb(new \DateTime('@' . $timestamp));
    }

    /**
     * Decrypts a stored token. Returns null when it was encrypted with another security key, rather than the empty
     * string that would otherwise be sent to Shopify.
     */
    private function _decrypt(?string $value): ?string
    {
        return $value ? (StringHelper::decdec($value) ?: null) : null;
    }

    private function _canDecrypt(AccessToken $record): bool
    {
        return $this->_decrypt($record->accessToken) !== null && $this->_decrypt($record->refreshToken) !== null;
    }

    /**
     * Returns the OAuth error code from a token endpoint error, such as `invalid_grant`.
     */
    private function _errorCode(ClientException $e): ?string
    {
        $body = (string)$e->getResponse()->getBody();
        $json = json_decode($body, true);

        if (is_array($json) && is_string($json['error'] ?? null)) {
            return $json['error'];
        }

        // Shopify usually answers with an HTML page titled like “unauthorized - Oauth error invalid_grant”
        if (preg_match('/<title>[^<]*Oauth error (\w+)/i', $body, $match)) {
            return $match[1];
        }

        return null;
    }

    private function _errorDescription(ClientException $e): string
    {
        $response = $e->getResponse();
        $body = (string)$response->getBody();
        $json = json_decode($body, true);

        if (is_array($json) && (isset($json['error_description']) || isset($json['error']))) {
            return $json['error_description'] ?? $json['error'];
        }

        // Shopify sometimes answers with an HTML error page, such as “unauthorized - Oauth error invalid_grant”
        if (preg_match('/<title>(.*?)<\/title>/is', $body, $match)) {
            return trim(html_entity_decode(strip_tags($match[1])));
        }

        return sprintf('HTTP %s %s', $response->getStatusCode(), $response->getReasonPhrase());
    }

    /**
     * @return Collection
     * @throws \Exception
     * @since 6.0.0
     */
    public function getWebhooks(): Collection
    {
        $query = $this->createQuery('webhookSubscriptions', [
            'nodes' => [
                'id',
                'topic',
                'uri',
            ],
        ], function(QueryBuilder $builder) {
            $builder->setArgument('first', 100);
            $builder->setArgument('uri', Plugin::getInstance()->getSettings()->getWebhookUrl());
        });

        $response = $this->query($query);

        if (empty($response) || !isset($response['nodes'])) {
            return collect();
        }

        return collect($response['nodes']);
    }

    /**
     * @param string $id Shopify webhook subscription GID
     * @return bool
     * @throws ShopifyApiException
     * @since 6.0.0
     */
    public function deleteWebhookById(string $id): bool
    {
        $mutation = (new Mutation('webhookSubscriptionDelete'))
            ->setOperationName('webhookSubscriptionDelete')
            ->setVariables([
                new Variable('id', 'ID!'),
            ])
            ->setArguments([
                'id' => '$id',
            ])
            ->setSelectionSet([
                (new Query('userErrors'))
                    ->setSelectionSet([
                        'field',
                        'message',
                    ]),
                'deletedWebhookSubscriptionId',
            ]);

        $variables = [
            'id' => $id,
        ];

        if (!$this->query($mutation, $variables)) {
            Craft::error(sprintf('No data was returned while deleting webhook %s', $id), __METHOD__);
            throw new ShopifyApiException('The webhook may not have been deleted.');
        }

        return true;
    }
}
