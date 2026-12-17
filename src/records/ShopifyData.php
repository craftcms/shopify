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
 * Shopify Data record.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 6.0.0
 *
 * @property int $id
 * @property string $shopifyGid
 * @property string $shopifyId
 * @property string $type
 * @property string|array $data
 * @property string $parentId
 * @property int|null $position The line index of the item in its bulk operation file (since 7.3.1)
 * @property string|null $bulkOperationGid The Shopify GID of the bulk operation that last saved the item (since 8.5.0)
 * @property string $dateCreated
 * @property string $dateUpdated
 * @property string $uid
 */
class ShopifyData extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::DATA;
    }
}
