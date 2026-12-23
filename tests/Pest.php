<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

use craft\shopify\tests\TestCase;
use craft\shopify\tests\UnitTestCase;
use craft\test\TestSetup;
use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;

$envRepository = RepositoryBuilder::createWithDefaultAdapters()
    ->addAdapter(PutenvAdapter::class)
    ->make();

// The tests wipe the database they connect to, so refuse to start unless tests/_craft/.env sets
// it. Otherwise DDEV's CRAFT_DB_* vars, which point at the project's main database, would be used.
$testEnv = Dotenv::create($envRepository, __DIR__ . '/_craft', '.env')->load();
foreach (['CRAFT_DB_DRIVER', 'CRAFT_DB_SERVER', 'CRAFT_DB_DATABASE'] as $name) {
    if (empty($testEnv[$name])) {
        throw new RuntimeException("tests/_craft/.env must set $name. See tests/README.md.");
    }
}

// Craft prefers these over the server and database checked above, and reads secrets before the environment, so
// refuse to start when they come from anywhere but tests/_craft/.env
foreach (['CRAFT_DB_DSN', 'CRAFT_DB_URL', 'CRAFT_DB_UNIX_SOCKET', 'CRAFT_SECRETS_PATH'] as $name) {
    if (!isset($testEnv[$name]) && (getenv($name) !== false || isset($_SERVER[$name]))) {
        throw new RuntimeException("Unset $name before running the tests, or set it in tests/_craft/.env, so they can’t connect to another database.");
    }
}

ini_set('date.timezone', 'UTC');
date_default_timezone_set('UTC');

define('CRAFT_TESTS_PATH', __DIR__);
define('CRAFT_ROOT_PATH', dirname(__DIR__));
define('CRAFT_STORAGE_PATH', __DIR__ . '/_craft/storage');
define('CRAFT_TEMPLATES_PATH', __DIR__ . '/_craft/templates');
define('CRAFT_CONFIG_PATH', __DIR__ . '/_craft/config');
define('CRAFT_MIGRATIONS_PATH', __DIR__ . '/_craft/migrations');
define('CRAFT_TRANSLATIONS_PATH', __DIR__ . '/_craft/translations');
define('CRAFT_VENDOR_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor');

// Storage is gitignored, so it may not exist on a fresh checkout. `TestSetup::configureCraft()`
// resolves it with `realpath()`, which returns false for a missing path and silently breaks the
// `@storage`/`@runtime` aliases (surfaces as a `mkdir(): Permission denied` on `/runtime`).
foreach ([
    CRAFT_STORAGE_PATH,
    CRAFT_STORAGE_PATH . '/config-deltas',
    CRAFT_STORAGE_PATH . '/logs',
    CRAFT_STORAGE_PATH . '/rebrand',
    CRAFT_STORAGE_PATH . '/runtime',
    CRAFT_STORAGE_PATH . '/runtime/assets',
    CRAFT_STORAGE_PATH . '/runtime/cache',
    CRAFT_STORAGE_PATH . '/runtime/compiled_classes',
    CRAFT_STORAGE_PATH . '/runtime/compiled_templates',
    CRAFT_STORAGE_PATH . '/runtime/temp',
] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

$devMode = true;

TestSetup::configureCraft();

// Set the @webroot alias so that the cpresources folder is created in the correct directory
Craft::setAlias('@webroot', __DIR__ . '/_craft/web');

uses(TestCase::class)->in('Feature');
uses(UnitTestCase::class)->in('Unit');
