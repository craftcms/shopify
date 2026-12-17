<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace craft\shopify\tests\Helpers;

use Craft;
use craft\shopify\db\Table;
use craft\shopify\models\BulkOperation;
use craft\shopify\Plugin;

/**
 * Seeds the test database from the files in `tests/_data`. Call these from a test's `setUp()`;
 * the test's transaction rolls the rows back afterwards.
 */
class Fixtures
{
    /**
     * Inserts the `shopify_data` rows in `tests/_data/shopify-data.php`.
     *
     * The rows are inserted directly, because no service saves `shopify_data` rows and the
     * table's generated columns must be left out of the insert.
     */
    public static function shopifyData(): void
    {
        foreach (require dirname(__DIR__) . '/_data/shopify-data.php' as $row) {
            Craft::$app->getDb()->createCommand()->insert(Table::DATA, [
                'shopifyGid' => $row['shopifyGid'],
                'type' => $row['type'],
                'data' => $row['data'],
                'parentId' => $row['parentId'],
                'uid' => $row['uid'],
                'dateCreated' => $row['dateCreated'],
                'dateUpdated' => $row['dateUpdated'],
            ])->execute();
        }
    }

    /**
     * Saves the bulk operations in `tests/_data/shopify-bulk-operations.php`.
     */
    public static function bulkOperations(): void
    {
        $service = Plugin::getInstance()->getBulkOperations();

        foreach (require dirname(__DIR__) . '/_data/shopify-bulk-operations.php' as $row) {
            $model = new BulkOperation();
            $model->shopifyGid = $row['shopifyGid'];
            $model->url = $row['url'];
            $model->objectCount = (int)($row['objectCount'] ?? 0);
            $model->query = $row['query'] ?? null;
            $model->shopifyStatus = $row['shopifyStatus'] ?? null;
            $model->clearData = $row['clearData'] ?? $model->clearData;
            $model->setStatus($row['status']);

            $service->saveBulkOperation($model, false);
        }
    }
}
