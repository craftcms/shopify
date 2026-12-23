<?php

namespace craft\shopify\migrations;

use craft\db\Migration;
use craft\shopify\db\Table;

/**
 * m261216_100000_add_expiring_token_columns migration.
 *
 * Expiring offline access tokens come with a refresh token and expiry times, and the encrypted tokens can be longer
 * than 255 characters.
 */
class m261216_100000_add_expiring_token_columns extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $this->alterColumn(Table::ACCESS_TOKENS, 'accessToken', $this->text());

        $columns = [
            'refreshToken' => $this->text(),
            'expiresAt' => $this->dateTime(),
            'refreshTokenExpiresAt' => $this->dateTime(),
            'clientId' => $this->string(),
            'siteUrl' => $this->string(),
            'lastRefreshedAt' => $this->dateTime(),
            'lastError' => $this->text(),
        ];

        foreach ($columns as $name => $type) {
            if (!$this->db->columnExists(Table::ACCESS_TOKENS, $name)) {
                $this->addColumn(Table::ACCESS_TOKENS, $name, $type);
            }
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m261216_100000_add_expiring_token_columns cannot be reverted.\n";
        return false;
    }
}
