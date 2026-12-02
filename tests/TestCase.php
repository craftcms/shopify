<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Tests;

use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Yii2Adapter\Yii2ServiceProvider;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Override;

use function Orchestra\Testbench\default_skeleton_path;
use function Orchestra\Testbench\package_path;

abstract class TestCase extends PluginTestCase
{
    /**
     * The plugin still requires the Yii 2 adapter (removed in PR 9): the GraphQL client is created with
     * `Craft::createGuzzleClient()`, and the legacy aliases extend adapter classes.
     */
    #[Override]
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), Yii2ServiceProvider::class];
    }

    #[Override]
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // `tests/.env` picks the database, as in Commerce 6 and core. Without it, the suite runs on SQLite in a temporary
        // file rather than in memory: Craft loads the plugin, and so registers its routes, while the app boots, which
        // happens before each test and needs the plugin's install to persist from the first test.
        $app->useEnvironmentPath(__DIR__);
        $app->bootstrapWith([LoadEnvironmentVariables::class]);

        $config = $app->make(Repository::class);
        $connection = env('DB_CONNECTION', 'testing');
        $mysql = in_array($connection, ['mysql', 'mariadb'], true);
        $database = env('DB_DATABASE');

        if ($database === null) {
            // One file per process, so concurrent runs (other checkouts, parallel workers) don't wipe each other's tables.
            $database = sys_get_temp_dir().'/craft-shopify-tests-'.getmypid().'.sqlite';
            touch($database);
        }

        $config->set('database.default', $connection);
        $config->set("database.connections.$connection.database", $database);
        $config->set("database.connections.$connection.host", env('DB_HOST', '127.0.0.1'));
        $config->set("database.connections.$connection.port", env('DB_PORT'));
        $config->set("database.connections.$connection.username", env('DB_USERNAME', 'root'));
        $config->set("database.connections.$connection.password", env('DB_PASSWORD', ''));
        $config->set("database.connections.$connection.charset", $mysql ? 'utf8mb4' : 'utf8');
        $config->set("database.connections.$connection.collation", $mysql ? 'utf8mb4_unicode_ci' : null);
        $config->set("database.connections.$connection.prefix", env('DB_PREFIX', ''));
    }

    #[Override]
    protected function setUp(): void
    {
        // Craft loads plugins while the app boots, from `vendor/craftcms/plugins.php` under the app's base path, which
        // is Testbench's skeleton. Testbench links the skeleton's `vendor` only after the app exists, so on a fresh
        // checkout the plugin loaded late, after the adapter's catch-all action routes, and its action URLs 404ed.
        // Commerce 6 links it here too.
        $skeletonVendor = default_skeleton_path().'/vendor';

        if (is_link($skeletonVendor) && ! file_exists($skeletonVendor)) {
            unlink($skeletonVendor);
        }

        if (! file_exists($skeletonVendor)) {
            symlink(package_path('vendor'), $skeletonVendor);
        }

        parent::setUp();

        // Core's model factories, such as `EntryType::factory()`, live in the CMS package.
        Factory::guessFactoryNamesUsing(fn (string $model) => 'CraftCms\\Cms\\Database\\Factories\\'.class_basename($model).'Factory');
    }

    /**
     * Installs the plugin once, with Craft, before the first test's transaction starts. `PluginTestCase` otherwise
     * installs it in every test, and the transaction rolls back its `plugins` row but not, on MySQL, its tables, as
     * DDL commits there. Commerce 6 installs once too.
     */
    #[Override]
    protected function migrateDatabases(): void
    {
        parent::migrateDatabases();

        $this->composerInstallPlugin();
        $this->installAndEnablePlugin();
        $this->app->get(ProjectConfig::class)->saveModifiedConfigData();
    }
}
