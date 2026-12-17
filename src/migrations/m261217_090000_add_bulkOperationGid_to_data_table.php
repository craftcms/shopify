<?php

namespace craft\shopify\migrations;

use craft\db\Migration;
use craft\shopify\db\Table;

/**
 * m261217_090000_add_bulkOperationGid_to_data_table migration.
 */
class m261217_090000_add_bulkOperationGid_to_data_table extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(Table::DATA, 'bulkOperationGid')) {
            $this->addColumn(Table::DATA, 'bulkOperationGid', $this->string()->after('position'));
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m261217_090000_add_bulkOperationGid_to_data_table cannot be reverted.\n";
        return false;
    }
}
