<?php

namespace craft\shopify\jobs;

use Craft;
use craft\base\Batchable;
use craft\helpers\Assets;
use craft\helpers\FileHelper;
use craft\queue\BaseBatchedJob;
use craft\shopify\api\BulkDataBatcher;
use craft\shopify\enums\BulkOperationStatus;
use craft\shopify\Plugin;
use craft\shopify\records\BulkOperation as BulkOperationRecord;
use craft\shopify\records\ShopifyData;
use yii\queue\RetryableJobInterface;

/**
 * Process the data from the completed bulk operation.
 *
 * @since 6.0.0
 */
class ProcessBulkOperationData extends BaseBatchedJob implements RetryableJobInterface
{
    /**
     * How many times a batch is attempted before the job fails. Items are saved by their Shopify ID,
     * so a retried batch updates whatever the failed attempt already saved.
     *
     * @since 8.4.0
     */
    public const MAX_ATTEMPTS = 3;

    /**
     * @var string
     */
    public string $bulkOperationShopifyGid = '';

    /**
     * @var string
     */
    public string $dataUrl;

    /**
     * @var int
     */
    public int $objectCount = 0;

    /**
     * @var string|null
     */
    public ?string $tempFilePath = null;

    /**
     * Signal which data should be cleared before processing the bulk operation.
     * This is either `none`, `all` or a gid string.
     *
     * @var string
     */
    public string $clearData = BulkOperationRecord::CLEAR_DATA_NONE;

    /**
     * The byte position in the data file that the next batch should read back from.
     *
     * @var int|null
     * @see BulkDataBatcher::$reversePosition
     * @since 8.2.0
     */
    public ?int $dataFilePosition = null;

    /**
     * @var int The item offset the current batch started at
     */
    private int $_batchItemOffset = 0;

    /**
     * @var bool Whether a full sync records which data it saved, so it can delete the rest when it finishes. It’s set
     * when the first batch starts, and each batch is a serialized copy of the one before, so the whole sync agrees.
     * A sync that an earlier plugin version or a pre-migration batch started keeps the default, so it deletes nothing
     * that its earlier batches saved without a bulk operation ID. It’s public because only public properties are
     * serialized into the next batch.
     * @internal
     */
    public bool $trackingSavedData = false;

    /**
     * @inheritdoc
     */
    protected function defaultDescription(): ?string
    {
        return Craft::t('shopify', 'Processing bulk operation data');
    }

    /**
     * @inheritdoc
     */
    public function getTtr(): int
    {
        return $this->ttr ?: Craft::$app->getQueue()->ttr;
    }

    /**
     * @inheritdoc
     */
    public function canRetry($attempt, $error): bool
    {
        return $attempt < self::MAX_ATTEMPTS;
    }

    /**
     * @inheritdoc
     */
    public function execute($queue): void
    {
        // The queue can run a batch again after its operation finished, such as when a worker died before the queue
        // recorded the last batch as done. By then a newer sync may have saved its own data.
        if (Plugin::getInstance()->getBulkOperations()->getBulkOperationByShopifyGid($this->bulkOperationShopifyGid)?->getStatus() === BulkOperationStatus::Completed) {
            Craft::warning("Skipping a batch for bulk operation {$this->bulkOperationShopifyGid}, which already finished.", __METHOD__);
            return;
        }

        $this->_ensureDataFile();

        /** @var BulkDataBatcher $data */
        $data = $this->data();
        $data->filePath = $this->tempFilePath;

        parent::execute($queue);
    }

    /**
     * @inheritdoc
     */
    protected function loadData(): Batchable
    {
        $bulkDataBatcher = new BulkDataBatcher();
        $bulkDataBatcher->filePath = $this->tempFilePath;
        $bulkDataBatcher->total = $this->objectCount;
        $bulkDataBatcher->reverse = true;
        $bulkDataBatcher->reversePosition = $this->dataFilePosition;

        return $bulkDataBatcher;
    }

    /**
     * @inheritdoc
     */
    protected function processItem(mixed $item): void
    {
        $json = $item;
        $item = json_decode($json, true);

        if ($item === null || !isset($item['id'])) {
            return;
        }

        $parentId = $item['__parentId'] ?? null;

        // Find data records based on their Shopify ID and parent ID. This is to avoid overwriting
        // records with the same ID but different parents (e.g. Metafields, Images etc).
        $record = ShopifyData::findOne(['shopifyGid' => $item['id'], 'parentId' => $parentId]);
        if (!$record) {
            $record = new ShopifyData();
        }

        // Parse Shopify GraphQl ID to get type.
        $parts = explode('/', str_replace('gid://shopify/', '', $item['id']));
        $type = $parts[0];

        $record->shopifyGid = $item['id'];
        $record->type = $type;
        $record->data = $item;
        $record->parentId = $item['__parentId'] ?? null;
        $record->position = $this->objectCount > 0 ? $this->objectCount - 1 - $this->itemOffset : null;
        if ($this->_hasBulkOperationColumn()) {
            $record->bulkOperationGid = $this->bulkOperationShopifyGid;
        }
        $record->save();

        // Process the data based on the type
        if ($record->type === 'Product') {
            // A product’s children come after it in the file, which is read in reverse, so they’ve all been saved by
            // now. Delete the ones this operation didn’t save, so the product isn’t saved with data Shopify removed.
            if ($this->clearData === BulkOperationRecord::CLEAR_DATA_ALL && $this->trackingSavedData) {
                $childGids = ShopifyData::find()->select('shopifyGid')->where(['parentId' => $item['id']])->column();
                ShopifyData::deleteAll([
                    'and',
                    ['parentId' => [$item['id'], ...$childGids]],
                    $this->_notSavedByThisOperation(),
                ]);
            }

            Plugin::getInstance()->getProducts()->createOrUpdateProduct($item);
        }
    }

    /**
     * Returns whether data rows can record the bulk operation that saved them, which they can’t until `craft up` adds
     * the column. Queue workers can run the new code before that.
     */
    private function _hasBulkOperationColumn(): bool
    {
        return ShopifyData::getTableSchema()->getColumn('bulkOperationGid') !== null;
    }

    /**
     * Returns a condition for the data rows this operation didn’t save.
     */
    private function _notSavedByThisOperation(): array
    {
        return [
            'or',
            ['bulkOperationGid' => null],
            ['not', ['bulkOperationGid' => $this->bulkOperationShopifyGid]],
        ];
    }

    /**
     * @inheritdoc
     */
    protected function before(): void
    {
        parent::before();

        // Make sure bulk op is marked as processing
        $bulkOperation = Plugin::getInstance()->getBulkOperations()->getBulkOperationByShopifyGid($this->bulkOperationShopifyGid);

        if (!$bulkOperation) {
            return;
        }

        $bulkOperation->setStatus(BulkOperationStatus::Processing);

        Plugin::getInstance()->getBulkOperations()->saveBulkOperation($bulkOperation, false);

        // Clear a single product’s data if requested. Clearing all data waits until every item is saved (see after()),
        // unless the rows can’t record which operation saved them yet.
        if ($this->clearData === BulkOperationRecord::CLEAR_DATA_ALL) {
            $this->trackingSavedData = $this->_hasBulkOperationColumn();

            if (!$this->trackingSavedData) {
                ShopifyData::deleteAll();
            }
        } elseif ($this->clearData !== BulkOperationRecord::CLEAR_DATA_NONE) {
            Plugin::getInstance()->getProducts()->deleteShopifyDataByShopifyGid($this->clearData);
        }
    }

    /**
     * @inheritdoc
     */
    protected function beforeBatch(): void
    {
        parent::beforeBatch();

        $this->_batchItemOffset = $this->itemOffset;
    }

    /**
     * @inheritdoc
     */
    protected function afterBatch(): void
    {
        parent::afterBatch();

        /** @var BulkDataBatcher $data */
        $data = $this->data();
        $this->dataFilePosition = $data->getReversePositionAfter($this->itemOffset - $this->_batchItemOffset);
    }

    /**
     * @inheritdoc
     */
    protected function after(): void
    {
        parent::after();

        // Mark bulk op as completed
        $bulkOperation = Plugin::getInstance()->getBulkOperations()->getBulkOperationByShopifyGid($this->bulkOperationShopifyGid);

        if (!$bulkOperation) {
            return;
        }

        // Delete the data that this operation didn’t save, now that it has saved everything else. Deleting it
        // up front would hide products from queries until their data was saved again. An operation that’s no longer
        // processing has already finished, and a newer sync may have saved data since.
        if (
            $this->clearData === BulkOperationRecord::CLEAR_DATA_ALL &&
            $this->trackingSavedData &&
            $bulkOperation->getStatus() === BulkOperationStatus::Processing
        ) {
            ShopifyData::deleteAll($this->_notSavedByThisOperation());
        }

        $bulkOperation->setStatus(BulkOperationStatus::Completed);

        Plugin::getInstance()->getBulkOperations()->saveBulkOperation($bulkOperation, false);

        // Delete the temporary file
        if ($this->tempFilePath !== null && file_exists($this->tempFilePath)) {
            FileHelper::unlink($this->tempFilePath);
        }

        // If a bulk op is already `created` (with its data URL populated), send it to the queue for processing.
        // This can happen if it finished on Shopify’s end while another op was still `processing` locally.
        Plugin::getInstance()->getBulkOperations()->queueNextBulkOperation();

        // Otherwise, start the next queued bulk op on Shopify if there is one
        Plugin::getInstance()->getBulkOperations()->nextBulkOperation();
    }

    /**
     * Makes sure the data file is in temporary storage, downloading it if needed.
     *
     * This only happens when the job executes, so a failed download is recorded as a job failure.
     *
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    private function _ensureDataFile(): void
    {
        if ($this->tempFilePath === null) {
            $this->tempFilePath = Assets::tempFilePath('jsonl');
        }

        if (file_exists($this->tempFilePath) && filesize($this->tempFilePath) > 0) {
            return;
        }

        if (file_exists($this->tempFilePath)) {
            FileHelper::unlink($this->tempFilePath);
        }

        $this->_downloadDataFile();
    }

    /**
     * Streams the remote data file to disk, only moving it into place once the download has completed.
     *
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    private function _downloadDataFile(): void
    {
        $downloadPath = $this->tempFilePath . '.download';
        FileHelper::createDirectory(dirname($downloadPath));

        try {
            Craft::createGuzzleClient()->get($this->dataUrl, ['sink' => $downloadPath]);
            rename($downloadPath, $this->tempFilePath);
        } finally {
            if (file_exists($downloadPath)) {
                FileHelper::unlink($downloadPath);
            }
        }
    }
}
