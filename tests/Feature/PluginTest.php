<?php

declare(strict_types=1);

use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Shopify\Plugin;
use Illuminate\Support\Facades\Schema;

it('installs the plugin', function () {
    expect(app(Plugins::class)->getPlugin('shopify'))->toBeInstanceOf(Plugin::class)
        ->and(Schema::hasTable('shopify_data'))->toBeTrue();
});
