<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\records;

use craft\db\ActiveRecord;
use craft\shopify\db\Table;

/**
 * Access Token record.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 7.0.0
 *
 *
 * @property int $id
 * @property string $accessToken Encrypted, or a reference to an environment variable for non-expiring tokens
 * @property string|null $refreshToken Encrypted. Only set for expiring tokens.
 * @property string|null $expiresAt
 * @property string|null $refreshTokenExpiresAt
 * @property string|null $clientId The resolved client ID of the app that authorized the token
 * @property string|null $siteUrl The resolved primary site URL of the environment that authorized the token
 * @property string|null $lastRefreshedAt
 * @property string|null $lastError Why Shopify last rejected the token, until it’s authorized again
 * @property string $dateCreated
 * @property string $dateUpdated
 * @property string $uid
 */
class AccessToken extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::ACCESS_TOKENS;
    }

    /**
     * Returns whether the token expires and has a refresh token.
     *
     * This works before the migration that adds the `refreshToken` column has run.
     *
     * @since 8.5.0
     */
    public function isExpiring(): bool
    {
        return !empty($this->getAttribute('refreshToken'));
    }
}
