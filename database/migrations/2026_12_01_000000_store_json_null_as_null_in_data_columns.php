<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use CraftCms\Shopify\Database\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes the generated `shopify_data` columns store NULL instead of the string `null` when Shopify sends JSON null,
 * such as a product without a template suffix.
 *
 * Only MySQL and MariaDB are affected: their JSON_UNQUOTE() turns JSON null into `null`, and casting that to an
 * integer fails the insert in strict mode. Postgres and SQLite already store NULL. Columns that already check
 * JSON_TYPE() are left alone, so this is a no-op on databases installed with the fix.
 */
return new class() extends Migration {
    public function up(): void
    {
        $connection = DB::connection();

        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $grammar = $connection->getQueryGrammar();

        // Generated column => JSON key
        $keys = [
            'createdAt' => 'createdAt',
            'handle' => 'handle',
            'productType' => 'productType',
            'publishedAt' => 'publishedAt',
            'shopifyStatus' => 'status',
            'templateSuffix' => 'templateSuffix',
            'title' => 'title',
            'updatedAt' => 'updatedAt',
            'vendor' => 'vendor',
            'tags' => 'tags',
            'options' => 'options',
            'totalInventory' => 'totalInventory',
        ];

        $changes = [];

        foreach (Schema::getColumns(Table::DATA) as $column) {
            $key = $keys[$column['name']] ?? null;
            $expression = $column['generation']['expression'] ?? null;

            if ($key === null || $expression === null || stripos($expression, 'json_type') !== false) {
                continue;
            }

            $extract = sprintf('JSON_EXTRACT(%s, %s)', $grammar->wrap('data'), $grammar->quoteString(sprintf('$."%s"', $key)));
            $value = "CASE WHEN JSON_TYPE($extract) = 'NULL' THEN NULL ELSE JSON_UNQUOTE($extract) END";

            if ($column['name'] === 'totalInventory') {
                $value = "CAST($value AS SIGNED)";
            }

            $changes[] = sprintf(
                'MODIFY COLUMN %s %s%s GENERATED ALWAYS AS (%s) STORED',
                $grammar->wrap($column['name']),
                $column['type'],
                $column['collation'] ? ' COLLATE ' . $column['collation'] : '',
                $value,
            );
        }

        if ($changes) {
            DB::statement(sprintf('ALTER TABLE %s %s', $grammar->wrapTable(Table::DATA), implode(', ', $changes)));
        }
    }
};
