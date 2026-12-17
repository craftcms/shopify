# Release Notes for Shopify 8.5 (WIP)

- Added a “Compare-at price” column to the “Variants” field on product edit pages. ([#252](https://github.com/craftcms/shopify/pull/252))
- Added support for replacing `craft\shopify\events\ShopifyProductSyncEvent::$element` from event handlers. ([#264](https://github.com/craftcms/shopify/issues/264), [#283](https://github.com/craftcms/shopify/pull/283))
- Added `craft\shopify\records\ShopifyData::$bulkOperationGid`.
- Fixed a bug where products were missing from product queries while all products were being synced. ([#283](https://github.com/craftcms/shopify/pull/283))
