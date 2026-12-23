<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use craft\shopify\Plugin;
use craft\shopify\services\Api;
use yii\console\ExitCode;

/**
 * Manages the Shopify access token.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 8.5.0
 */
class TokenController extends Controller
{
    /**
     * Refreshes an expiring access token. Run it from cron on sites that rarely call the Shopify API, so the refresh
     * token doesn’t expire.
     */
    public function actionRefresh(): int
    {
        $api = Plugin::getInstance()->getApi();
        $record = $api->getAccessTokenRecord();

        if (!$record?->isExpiring()) {
            $this->stdout("The access token doesn’t expire, so there’s nothing to refresh.\n");
            return ExitCode::OK;
        }

        if ($problem = $api->getAccessTokenProblem($record)) {
            $this->stderr($problem . "\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $refreshToken = $record->refreshToken;
        $api->refreshAccessToken(force: true);

        // After a network error, the current token is still returned until it expires, so check that Shopify issued
        // a new one. Every refresh returns a new refresh token.
        if ($api->getAccessTokenRecord()?->refreshToken === $refreshToken) {
            $this->stderr(($api->getAccessTokenProblem() ?? 'Couldn’t refresh the access token. Check the logs for more information.') . \PHP_EOL, Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("Refreshed the access token.\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /**
     * Exchanges a non-expiring access token for an expiring one. Any other environment that uses the same token stops
     * working, so only run it in the environment that should keep the connection.
     */
    public function actionUpgrade(): int
    {
        $api = Plugin::getInstance()->getApi();

        if ($api->getAccessTokenRecord()?->isExpiring()) {
            $this->stdout("The access token already expires.\n");
            return ExitCode::OK;
        }

        // Deploy scripts run this in every environment, including ones that haven’t been authorized yet
        if (!$api->hasNonExpiringAccessToken()) {
            $this->stdout("There’s no access token to upgrade.\n");
            return ExitCode::OK;
        }

        try {
            $api->upgradeAccessToken();
        } catch (\Throwable $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("Upgraded the access token. It’s now stored in the database, so you can remove `" . Api::API_ACCESS_TOKEN_ENV_VAR . "` from your environment.\n", Console::FG_GREEN);
        return ExitCode::OK;
    }
}
