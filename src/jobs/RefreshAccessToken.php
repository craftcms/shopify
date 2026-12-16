<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\jobs;

use Craft;
use craft\queue\BaseJob;
use craft\shopify\Plugin;

/**
 * Refreshes an expiring access token that hasn’t been refreshed for a while, so its refresh token doesn’t expire.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 8.5.0
 */
class RefreshAccessToken extends BaseJob
{
    /**
     * @inheritdoc
     */
    public function execute($queue): void
    {
        $api = Plugin::getInstance()->getApi();

        if ($api->isAccessTokenStale()) {
            $api->refreshAccessToken(force: true);
        }
    }

    /**
     * @inheritdoc
     */
    protected function defaultDescription(): ?string
    {
        return Craft::t('shopify', 'Refreshing the Shopify access token');
    }
}
