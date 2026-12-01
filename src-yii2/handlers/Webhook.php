<?php

namespace craft\shopify\handlers;

use CraftCms\Shopify\Webhook\WebhookHandler;

/** @deprecated in 9.0.0. Use {@see WebhookHandler} instead. */
class_alias(WebhookHandler::class, 'craft\shopify\handlers\Webhook');

/** @phpstan-ignore-next-line Gives IDEs and static analysis a real symbol. */
if (false) {
    readonly class Webhook extends WebhookHandler {}
}
