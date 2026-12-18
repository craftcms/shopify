<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\jobs;

use craft\i18n\Translation;
use craft\queue\BaseJob;
use craft\shopify\Plugin;

/**
 * Refreshes an expiring access token that’s about to expire, which web requests leave to the queue, or that
 * hasn’t been refreshed for a while, so its refresh token doesn’t expire.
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

        // Without `force`, the token is only refreshed when it’s about to expire
        $api->refreshAccessToken(force: $api->isAccessTokenStale());
    }

    /**
     * @inheritdoc
     */
    protected function defaultDescription(): ?string
    {
        return Translation::prep('shopify', 'Refreshing the Shopify access token');
    }
}
