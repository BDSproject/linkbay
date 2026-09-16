<?php
/**
 * Copyright since 2024 Beassisted
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 *
 * @author    Beassisted
 * @copyright Copyright (c) 2024-present Beassisted
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

declare(strict_types=1);

namespace LinkBay\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use LinkBay\Config\Config;
use LinkBay\Entity\LinkBayLog;
use LinkBay\Entity\LinkBayProduct;
use LinkBay\Repository\LinkBayCategoryMapRepository;
use LinkBay\Repository\LinkBayLogRepository;
use LinkBay\Repository\LinkBayProductRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Imports eBay listings into PrestaShop (automatic and manual).
 */
final class ImportManager
{
    private EbayApiClient $apiClient;
    private EbayProductMapper $mapper;
    private LinkBayProductRepository $productLinkRepository;
    private LinkBayLogRepository $logRepository;
    private LinkBayCategoryMapRepository $categoryMapRepository;
    private ?Client $httpClient = null;

    /** In-memory caches reused across the whole import run. */
    private static array $taxRateCache = [];
    private static array $categoryCache = [];
    private static array $attributeGroupCache = [];
    private static array $attributeValueCache = [];
    private static ?array $languageIds = null;

    /** Per-run cap on the number of products whose images are re-attached. */
    private const IMAGE_HEAL_BUDGET = 3;

    /** Number of products whose images were re-attached during this run. */
    private static int $healedProducts = 0;

    public function __construct(
        EbayApiClient $apiClient,
        EbayProductMapper $mapper,
        LinkBayProductRepository $productLinkRepository,
        LinkBayLogRepository $logRepository,
        LinkBayCategoryMapRepository $categoryMapRepository,
    ) {
        $this->apiClient = $apiClient;
        $this->mapper = $mapper;
        $this->productLinkRepository = $productLinkRepository;
        $this->logRepository = $logRepository;
        $this->categoryMapRepository = $categoryMapRepository;
    }

    /**
     * Imports every active eBay listing and deactivates products whose listing
     * no longer exists on eBay.
     *
     * @return array{imported: int, updated: int, deactivated: int, skipped: int}
     */
    public function autoImport(): array
    {
        $summary = ['imported' => 0, 'updated' => 0, 'deactivated' => 0, 'skipped' => 0];

        // 1) Light scan (search summaries only, no detail call) + enqueue.
        //    A fresh full pass starts only once the previous queue is drained,
        //    so every cron run stays short and bounded.
        $snapshot = (string) \Configuration::get(Config::IMPORT_SNAPSHOT);

        if ($snapshot === '' || $this->pendingImportCount() === 0) {
            try {
                $active = $this->apiClient->scanActiveListings();
            } catch (\Throwable $e) {
                $this->log(0, '', 'import', LinkBayLog::STATUS_ERROR, 'Auto import scan failed: ' . $e->getMessage());

                return $summary;
            }

            if (empty($active)) {
                $this->log(0, '', 'import', LinkBayLog::STATUS_SUCCESS, 'No active listing found; existing products were left untouched.');

                return $summary;
            }

            $this->enqueueImport($active);
            \Configuration::updateValue(
                Config::IMPORT_SNAPSHOT,
                json_encode(array_values(array_unique(array_column($active, 'item_id'))))
            );
        }

        // 2) Process one bounded batch: a single HTTP request never runs long
        //    enough to hit a server/gateway timeout (no more 504).
        $batch = $this->processQueuedImport(10, 25);
        $summary['imported'] = (int) $batch['imported'];
        $summary['updated'] = (int) $batch['updated'];
        $summary['skipped'] = (int) $batch['skipped'];

        // 3) Safety net: deactivate only once the whole queued pass has been
        //    processed, and never in demo mode.
        if ((int) $batch['remaining'] === 0 && (string) \Configuration::get(Config::DEMO_MODE) !== '1') {
            $ids = json_decode((string) \Configuration::get(Config::IMPORT_SNAPSHOT), true);
            if (is_array($ids)) {
                $summary['deactivated'] = $this->deactivateMissing(array_map('strval', $ids));
            }
            \Configuration::deleteByName(Config::IMPORT_SNAPSHOT);
        }

        return $summary;
    }

    /**
     * Adds item ids to the background import queue.
     *
     * @param array<int, string|array{item_id?: string, id?: string, marketplace?: string, marketplace_id?: string}> $items
     * @param string $defaultMarketplace
     */
    public function enqueueImport(array $items, string $defaultMarketplace = ''): int
    {
        $this->ensureImportQueueTable();
        $added = 0;

        foreach ($items as $item) {
            if (is_array($item)) {
                $itemId = (string) ($item['item_id'] ?? $item['id'] ?? '');
                $marketplaceId = (string) ($item['marketplace_id'] ?? $item['marketplace'] ?? $defaultMarketplace);
            } else {
                $itemId = (string) $item;
                $marketplaceId = $defaultMarketplace;
            }

            if ($itemId === '') {
                continue;
            }

            $inserted = \Db::getInstance()->execute(
                'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'linkbay_import_queue`
                    (`ebay_item_id`, `marketplace_id`, `status`, `date_add`)
                 VALUES ("' . pSQL($itemId) . '", "' . pSQL($marketplaceId) . '", "pending", "' . date('Y-m-d H:i:s') . '")'
            );
            $added += $inserted ? 1 : 0;
        }

        // Refresh the live progress state for the back office progress bar.
        $progress = $this->readProgress();
        if ($progress['phase'] === 'done' || $progress['phase'] === 'idle') {
            $progress = [
                'phase' => 'waiting', 'total' => 0, 'processed' => 0,
                'imported' => 0, 'updated' => 0, 'skipped' => 0,
                'current' => '', 'remaining' => 0,
            ];
        }
        $progress['remaining'] = $this->pendingImportCount();
        $progress['total'] = max((int) $progress['total'], (int) $progress['processed'] + $progress['remaining']);
        $progress['phase'] = 'waiting';
        $this->writeProgress($progress);

        return $added;
    }

    /**
     * Processes one bounded batch of the import queue.
     *
     * The batch stops after $maxItems items or $maxSeconds of work, whichever
     * comes first, so a single HTTP request never runs long enough to hit a
     * server/gateway timeout.
     *
     * @return array{processed: int, remaining: int, imported: int, updated: int, skipped: int}
     */
    public function processQueuedImport(int $maxItems = 10, int $maxSeconds = 25): array
    {
        $result = ['processed' => 0, 'remaining' => 0, 'imported' => 0, 'updated' => 0, 'skipped' => 0];
        $this->ensureImportQueueTable();

        $rows = $this->queueRows($maxItems);
        $result['remaining'] = $this->pendingImportCount();
        if (empty($rows)) {
            return $result;
        }

        $started = microtime(true);

        // Live progress state for the back office progress bar.
        $progress = $this->readProgress();
        if ($progress['phase'] === 'done' || $progress['phase'] === 'idle') {
            $progress = [
                'phase' => 'fetch', 'total' => 0, 'processed' => 0,
                'imported' => 0, 'updated' => 0, 'skipped' => 0,
                'current' => '', 'remaining' => 0,
            ];
        }
        $progress['phase'] = 'fetch';
        $progress['total'] = max((int) $progress['total'], (int) $progress['processed'] + $this->pendingImportCount());
        $this->writeProgress($progress);

        // Fetch the batch details in one parallel round (bounded concurrency).
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (string) $row['ebay_item_id'],
                'marketplace' => (string) $row['marketplace_id'],
            ];
        }
        $details = $this->apiClient->getItemDetails($items);

        foreach ($rows as $row) {
            $itemId = (string) $row['ebay_item_id'];
            $this->deleteQueueRow((int) $row['id_import_queue']);
            ++$result['processed'];

            $progress['current'] = $itemId;
            $progress['phase'] = 'import';
            $this->writeProgress($progress);

            $outcome = 'failed';

            if (!isset($details[$itemId])) {
                ++$result['skipped'];
                $this->log(
                    0,
                    $itemId,
                    'import',
                    LinkBayLog::STATUS_ERROR,
                    'Queued import failed for listing "' . $itemId . '": the listing detail could not be fetched from eBay.'
                );
            } else {
                try {
                    $mapped = $this->mapper->mapItem($details[$itemId]);
                    $outcome = $this->createOrUpdateProduct($mapped);
                } catch (\Throwable $e) {
                    ++$result['skipped'];
                    $this->log(
                        0,
                        $itemId,
                        'import',
                        LinkBayLog::STATUS_ERROR,
                        'Queued import failed for listing "' . $itemId . '": ' . $e->getMessage()
                    );
                    $outcome = 'failed';
                }

                if ($outcome === 'created') {
                    ++$result['imported'];
                } elseif ($outcome === 'updated') {
                    ++$result['updated'];
                } elseif ($outcome !== 'failed') {
                    ++$result['skipped'];
                }

                // Keep the processed id in the active snapshot so the final
                // deactivation pass never touches a product imported meanwhile.
                $this->addToSnapshot($itemId);
            }

            $progress['processed'] = (int) $progress['processed'] + 1;
            $progress['imported'] = (int) $progress['imported'] + ($outcome === 'created' ? 1 : 0);
            $progress['updated'] = (int) $progress['updated'] + ($outcome === 'updated' ? 1 : 0);
            $progress['skipped'] = (int) $progress['skipped'] + (($outcome === 'skipped' || $outcome === 'failed' || !isset($details[$itemId])) ? 1 : 0);
            $progress['remaining'] = max(0, (int) $progress['total'] - (int) $progress['processed']);
            $this->writeProgress($progress);

            if (microtime(true) - $started >= $maxSeconds) {
                break;
            }
        }

        $result['remaining'] = $this->pendingImportCount();
        $progress['remaining'] = $result['remaining'];
        $progress['total'] = max((int) $progress['total'], (int) $progress['processed'] + $result['remaining']);
        $progress['current'] = '';

        if ($result['remaining'] === 0) {
            $progress['phase'] = 'done';
        } else {
            $progress['phase'] = 'waiting';
        }
        $this->writeProgress($progress);

        return $result;
    }

    /**
     * Returns the live import progress for the back office progress bar.
     *
     * @return array{phase: string, total: int, processed: int, imported: int, updated: int, skipped: int, remaining: int, current: string}
     */
    public function readProgress(): array
    {
        $raw = (string) \Configuration::get(Config::IMPORT_PROGRESS);
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            return [
                'phase' => 'idle', 'total' => 0, 'processed' => 0,
                'imported' => 0, 'updated' => 0, 'skipped' => 0,
                'current' => '', 'remaining' => 0,
            ];
        }

        foreach (['total', 'processed', 'imported', 'updated', 'skipped', 'remaining'] as $key) {
            $data[$key] = (int) ($data[$key] ?? 0);
        }
        $data['phase'] = (string) ($data['phase'] ?? 'idle');
        $data['current'] = (string) ($data['current'] ?? '');

        return $data;
    }

    private function writeProgress(array $progress): void
    {
        \Configuration::updateValue(Config::IMPORT_PROGRESS, json_encode($progress, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Number of items still waiting in the import queue.
     */
    public function pendingImportCount(): int
    {
        $this->ensureImportQueueTable();

        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'linkbay_import_queue` WHERE `status` = "pending"'
        );
    }

    /**
     * Creates the import queue table when missing (covers upgrades without a
     * reinstall).
     */
    private function ensureImportQueueTable(): void
    {
        \Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'linkbay_import_queue` (
                `id_import_queue` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `ebay_item_id` VARCHAR(64) NOT NULL,
                `marketplace_id` VARCHAR(16) NOT NULL DEFAULT \'\',
                `status` VARCHAR(16) NOT NULL DEFAULT \'pending\',
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_import_queue`),
                UNIQUE KEY `ebay_item_id` (`ebay_item_id`),
                KEY `status` (`status`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=UTF8'
        );
    }

    /**
     * @return array<int, array{id_import_queue: int|string, ebay_item_id: string, marketplace_id: string}>
     */
    private function queueRows(int $limit): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT `id_import_queue`, `ebay_item_id`, `marketplace_id`
             FROM `' . _DB_PREFIX_ . 'linkbay_import_queue`
             WHERE `status` = "pending"
             ORDER BY `id_import_queue` ASC
             LIMIT ' . (int) $limit
        );

        return is_array($rows) ? $rows : [];
    }

    private function deleteQueueRow(int $idQueue): void
    {
        \Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'linkbay_import_queue` WHERE `id_import_queue` = ' . (int) $idQueue
        );
    }

    private function addToSnapshot(string $itemId): void
    {
        $ids = json_decode((string) \Configuration::get(Config::IMPORT_SNAPSHOT), true);
        if (!is_array($ids)) {
            return;
        }
        $ids[] = $itemId;
        \Configuration::updateValue(Config::IMPORT_SNAPSHOT, json_encode(array_values(array_unique($ids))));
    }

    /**
     * Imports a specific set of eBay items (manual import).
     *
     * @param string[] $itemIds
     *
     * @return array{imported: int, updated: int, skipped: int}
     */
    public function manualImport(array $itemIds): array
    {
        $summary = ['imported' => 0, 'updated' => 0, 'skipped' => 0];

        $itemIds = array_values(array_unique(array_filter(
            array_map('strval', $itemIds),
            static fn (string $id): bool => $id !== ''
        )));

        if (empty($itemIds)) {
            return $summary;
        }

        // Fetch every listing detail in one parallel batch instead of one
        // sequential API call per item (the dominant cost of a manual import).
        $details = $this->apiClient->getItemDetails($itemIds);

        foreach ($itemIds as $itemId) {
            if (!isset($details[$itemId])) {
                $this->log(
                    0,
                    $itemId,
                    'import',
                    LinkBayLog::STATUS_ERROR,
                    'Manual import failed for listing "' . $itemId . '": the listing detail could not be fetched from eBay.'
                );
                ++$summary['skipped'];
                continue;
            }

            try {
                $mapped = $this->mapper->mapItem($details[$itemId]);
                $result = $this->createOrUpdateProduct($mapped);
            } catch (\Throwable $e) {
                $this->log(
                    0,
                    $itemId,
                    'import',
                    LinkBayLog::STATUS_ERROR,
                    'Manual import failed for listing "' . $itemId . '": ' . $e->getMessage()
                );
                ++$summary['skipped'];
                continue;
            }

            ++$summary[$result === 'created' ? 'imported' : ($result === 'updated' ? 'updated' : 'skipped')];
        }

        return $summary;
    }

    /**
     * Removes the products that were imported from the simulated demo catalog.
     *
     * Only items whose id belongs to the demo catalog are touched: the real
     * eBay products are never affected.
     */
    public function removeDemoImports(): int
    {
        $removed = 0;

        foreach ($this->productLinkRepository->findAll() as $link) {
            if ($link->getIdProductAttribute() !== 0) {
                continue;
            }

            if (!DemoData::isDemoItemId($link->getEbayItemId())) {
                continue;
            }

            $idProduct = $link->getIdProduct();
            $this->productLinkRepository->deleteByProduct($idProduct);

            $product = new \Product($idProduct);
            if (\Validate::isLoadedObject($product)) {
                $product->delete();
                ++$removed;
            }
        }

        return $removed;
    }

    /**
     * Creates or updates the PrestaShop product for a mapped eBay item.
     *
     * @param array<string, mixed> $mapped
     */
    public function createOrUpdateProduct(array $mapped): string
    {
        $itemId = $mapped['ebay_item_id'] ?? '';
        if ($itemId === '') {
            return 'skipped';
        }

        $existing = $this->productLinkRepository->findOneByEbayItemId($itemId);

        if ($existing !== null) {
            $this->updateProduct($existing->getIdProduct(), $mapped);

            return 'updated';
        }

        // Anti-duplicate: when the mapping row is missing (module reset, wiped
        // table, re-import after uninstall...), reuse the product that was
        // already imported from this listing instead of creating a second
        // copy. Products are matched by their eBay reference (legacy item id,
        // item id or SKU, the same values the module stores as reference).
        $existingProductId = $this->findExistingProductForItem($mapped);
        if ($existingProductId > 0) {
            $this->updateProduct($existingProductId, $mapped);

            return 'updated';
        }

        $idProduct = $this->createProduct($mapped);

        return $idProduct > 0 ? 'created' : 'skipped';
    }

    /**
     * Finds an existing PrestaShop product that was previously imported from
     * the same eBay listing (matched by the reference the module assigns).
     *
     * @param array<string, mixed> $mapped
     */
    private function findExistingProductForItem(array $mapped): int
    {
        $references = [];
        foreach (['legacy_item_id', 'ebay_item_id', 'sku'] as $key) {
            $value = trim((string) ($mapped[$key] ?? ''));
            if ($value !== '') {
                $references[$value] = true;
            }
        }

        if (empty($references)) {
            return 0;
        }

        $quoted = implode(',', array_map(static fn (string $reference): string => '"' . pSQL($reference) . '"', array_keys($references)));

        return (int) \Db::getInstance()->getValue(
            'SELECT `id_product` FROM ' . _DB_PREFIX_ . 'product
             WHERE `reference` IN (' . $quoted . ')
             ORDER BY `id_product` ASC
             LIMIT 1'
        );
    }

    /**
     * Deactivates PrestaShop products whose eBay listing disappeared.
     *
     * @param string[] $activeItemIds
     */
    public function deactivateMissing(array $activeItemIds): int
    {
        $mapped = $this->productLinkRepository->findAllEbayItemIds();
        $missing = array_diff($mapped, $activeItemIds);
        $deactivated = 0;

        foreach ($missing as $itemId) {
            $link = $this->productLinkRepository->findOneByEbayItemId($itemId);
            if ($link === null) {
                continue;
            }

            $product = new \Product($link->getIdProduct());
            if (!\Validate::isLoadedObject($product)) {
                $this->productLinkRepository->deleteByProduct($link->getIdProduct());
                continue;
            }

            $product->active = false;
            $product->update();
            ++$deactivated;

            $this->log(
                (int) $product->id,
                $itemId,
                'deactivate',
                LinkBayLog::STATUS_SUCCESS,
                'Listing no longer active on eBay; product deactivated.'
            );
        }

        return $deactivated;
    }

    /**
     * Creates a PrestaShop product from a mapped eBay item.
     *
     * @param array<string, mixed> $mapped
     */
    private function createProduct(array $mapped): int
    {
        $variations = $mapped['variations'] ?? [];
        $basePrice = $this->computeBasePrice($mapped['price'], $variations);

        $product = new \Product();
        $product->name = $this->multiLang($mapped['title']);
        $product->description = $this->multiLang($mapped['description']);
        $product->description_short = $this->multiLang($mapped['description_short']);
        $product->id_category_default = $this->resolveCategory($mapped['ebay_category_id']);
        $product->link_rewrite = $this->multiLang((string) \Tools::str2url($mapped['title']));
        $product->price = \Tools::ps_round($this->priceExcludingTax($basePrice), 6);
        $product->id_tax_rules_group = (int) \Configuration::get(Config::TAX_RULE);
        $product->reference = !empty($variations) ? $mapped['ebay_item_id'] : $mapped['sku'];
        $product->active = true;
        $product->visibility = 'both';

        if (!$product->add()) {
            $this->log(
                0,
                $mapped['ebay_item_id'],
                'import',
                LinkBayLog::STATUS_ERROR,
                'Failed to create the PrestaShop product for listing "' . $mapped['ebay_item_id'] . '" ("' . mb_substr($mapped['title'], 0, 60) . '"). Check the PrestaShop error logs for the underlying cause.'
            );

            return 0;
        }

        $product->addToCategories([(int) $product->id_category_default]);
        $this->attachProductImages($product, $mapped['images']);

        if (!empty($variations)) {
            $total = $this->createVariations($product, $variations, $mapped['ebay_item_id'], $basePrice, $mapped['marketplace_id']);
            $this->linkProduct((int) $product->id, 0, $mapped['ebay_item_id'], $mapped['sku'], $total, $mapped['marketplace_id'], $basePrice, (string) $mapped['currency']);
        } else {
            \StockAvailable::setQuantity((int) $product->id, 0, (int) $mapped['quantity']);
            $this->linkProduct((int) $product->id, 0, $mapped['ebay_item_id'], $mapped['sku'], (int) $mapped['quantity'], $mapped['marketplace_id'], $basePrice, (string) $mapped['currency']);
        }

        $this->log((int) $product->id, $mapped['ebay_item_id'], 'import', LinkBayLog::STATUS_SUCCESS, 'Product created from eBay listing.');

        return (int) $product->id;
    }

    /**
     * Updates an existing PrestaShop product from a mapped eBay item.
     *
     * @param array<string, mixed> $mapped
     */
    private function updateProduct(int $idProduct, array $mapped): void
    {
        $product = new \Product($idProduct);
        if (!\Validate::isLoadedObject($product)) {
            $this->log(
                $idProduct,
                $mapped['ebay_item_id'] ?? '',
                'import',
                LinkBayLog::STATUS_ERROR,
                'Product id ' . $idProduct . ' no longer exists in PrestaShop; the eBay listing could not be updated.'
            );

            return;
        }

        $variations = $mapped['variations'] ?? [];
        $basePrice = $this->computeBasePrice($mapped['price'], $variations);

        // When a dynamic price rule was applied to the PrestaShop product,
        // the import must not overwrite it with the eBay base price.
        $priceForPs = $this->priceExcludingTax($basePrice);
        if ((bool) \Configuration::get(Config::PRICE_RULE_APPLY_TO_PS)) {
            $parent = $this->productLinkRepository->findOneByEbayItemId((string) $mapped['ebay_item_id'], 0);
            if ($parent !== null && $parent->getTargetPrice() !== null && $parent->getPriceStatus() !== '') {
                $priceForPs = $this->priceExcludingTax($parent->getTargetPrice());
            }
        }

        $product->name = $this->multiLang($mapped['title']);
        $product->description = $this->multiLang($mapped['description']);
        $product->description_short = $this->multiLang($mapped['description_short']);
        $product->price = \Tools::ps_round($priceForPs, 6);
        $product->id_tax_rules_group = (int) \Configuration::get(Config::TAX_RULE);
        $product->active = true;

        if (!$product->update()) {
            $this->log(
                $idProduct,
                $mapped['ebay_item_id'] ?? '',
                'import',
                LinkBayLog::STATUS_ERROR,
                'Failed to update the PrestaShop product ' . $idProduct . ' for listing "' . ($mapped['ebay_item_id'] ?? '') . '". Check the PrestaShop error logs for the underlying cause.'
            );

            return;
        }

        // Self-heal: when the product has no usable image (download failed at
        // creation, files deleted...), re-attach the eBay images so the front
        // office never shows a product without pictures.
        //
        // The original image is stored at getPathForCreation() . ".jpg" (the
        // path itself carries no extension); checking the wrong path would
        // mark every product as image-less and re-download its pictures on
        // every import run. A per-run budget keeps the healing bounded so a
        // single run can never turn into a massive download session.
        $cover = \Image::getCover($idProduct);
        $needsImages = !is_array($cover) || empty($cover['id_image']);
        if (!$needsImages) {
            $coverImage = new \Image((int) $cover['id_image']);
            $needsImages = !file_exists($coverImage->getPathForCreation() . '.jpg');
        }

        if ($needsImages && !empty($mapped['images']) && $this->consumeImageHealBudget()) {
            $this->attachProductImages($product, $mapped['images']);
        }

        if (!empty($variations)) {
            $total = $this->syncVariations($product, $variations, $mapped['ebay_item_id'], $basePrice, $mapped['marketplace_id']);
            $this->updateParentLink($mapped['ebay_item_id'], $total, $basePrice, (string) $mapped['currency']);
        } else {
            \StockAvailable::setQuantity($idProduct, 0, (int) $mapped['quantity']);
            $this->updateParentLink($mapped['ebay_item_id'], (int) $mapped['quantity'], $basePrice, (string) $mapped['currency']);
        }

        $this->log($idProduct, $mapped['ebay_item_id'], 'import', LinkBayLog::STATUS_SUCCESS, 'Product updated from eBay listing.');
    }

    /**
     * Creates combinations for a multi-variation listing and returns the total quantity.
     *
     * @param array<int, array<string, mixed>> $variations
     */
    private function createVariations(\Product $product, array $variations, string $ebayItemId, float $basePrice, string $marketplaceId = ''): int
    {
        $total = 0;
        $index = 0;
        $convertedBasePrice = $this->priceExcludingTax($basePrice);

        foreach ($variations as $variation) {
            $combinationId = $this->createCombination($product, $variation, $index === 0, $convertedBasePrice);
            if ($combinationId <= 0) {
                ++$index;
                continue;
            }

            $total += (int) ($variation['quantity'] ?? 0);
            $this->linkProduct(
                (int) $product->id,
                $combinationId,
                $ebayItemId,
                (string) ($variation['sku'] ?? ''),
                (int) ($variation['quantity'] ?? 0),
                $marketplaceId
            );
            ++$index;
        }

        return $total;
    }

    /**
     * Creates or updates combinations for a multi-variation listing.
     *
     * @param array<int, array<string, mixed>> $variations
     */
    private function syncVariations(\Product $product, array $variations, string $ebayItemId, float $basePrice, string $marketplaceId = ''): int
    {
        $total = 0;
        $convertedBasePrice = $this->priceExcludingTax($basePrice);

        foreach ($variations as $variation) {
            $sku = (string) ($variation['sku'] ?? '');
            $quantity = (int) ($variation['quantity'] ?? 0);

            $link = $this->productLinkRepository->findByEbayItemIdAndSku($ebayItemId, $sku);

            if ($link === null || $link->getIdProductAttribute() === 0) {
                $combinationId = $this->createCombination($product, $variation, false, $convertedBasePrice);
                if ($combinationId > 0) {
                    $this->linkProduct((int) $product->id, $combinationId, $ebayItemId, $sku, $quantity, $marketplaceId);
                }
            } else {
                $combinationId = $link->getIdProductAttribute();
                \StockAvailable::setQuantity((int) $product->id, $combinationId, $quantity);
                $this->productLinkRepository->updateSyncState((int) $link->getId(), $quantity, 'synced');

                // Update the price impact of the existing combination.
                $combination = new \Combination($combinationId);
                if (\Validate::isLoadedObject($combination)) {
                    $combination->price = \Tools::ps_round(
                        $this->priceExcludingTax((float) ($variation['price'] ?? 0)) - $convertedBasePrice,
                        6
                    );
                    $combination->update();
                }
            }

            $total += $quantity;
        }

        return $total;
    }

    /**
     * Creates a single combination from a variation descriptor.
     *
     * @param array<string, mixed> $variation
     */
    private function createCombination(\Product $product, array $variation, bool $isDefault, float $convertedBasePrice): int
    {
        $sku = (string) ($variation['sku'] ?? '');

        // Anti-duplicate: when the product is re-linked after a mapping loss,
        // its combinations still exist, so reuse them by reference instead of
        // creating a second set of combinations.
        if ($sku !== '') {
            $existingId = (int) \Db::getInstance()->getValue(
                'SELECT `id_product_attribute` FROM ' . _DB_PREFIX_ . 'product_attribute
                 WHERE `id_product` = ' . (int) $product->id . ' AND `reference` = "' . pSQL($sku) . '"'
            );

            if ($existingId > 0) {
                $combination = new \Combination($existingId);
                if (\Validate::isLoadedObject($combination)) {
                    $combination->price = \Tools::ps_round(
                        $this->priceExcludingTax((float) ($variation['price'] ?? 0)) - $convertedBasePrice,
                        6
                    );
                    $combination->update();
                    \StockAvailable::setQuantity((int) $product->id, $existingId, (int) ($variation['quantity'] ?? 0));

                    return $existingId;
                }
            }
        }

        $attributeIds = [];
        foreach (($variation['attributes'] ?? []) as $name => $value) {
            $groupId = $this->findOrCreateAttributeGroup((string) $name);
            if ($groupId <= 0) {
                continue;
            }
            $attributeIds[] = $this->findOrCreateAttributeValue($groupId, (string) $value);
        }

        $combination = new \Combination();
        $combination->id_product = (int) $product->id;
        $combination->reference = $sku;
        $combination->price = \Tools::ps_round(
            $this->priceExcludingTax((float) ($variation['price'] ?? 0)) - $convertedBasePrice,
            6
        );
        $combination->default_on = $isDefault;

        if (!$combination->add()) {
            $this->log(
                (int) $product->id,
                '',
                'import',
                LinkBayLog::STATUS_ERROR,
                'Failed to create the combination "' . (string) ($variation['sku'] ?? '') . '" for product ' . (int) $product->id . '. Check the PrestaShop error logs for the underlying cause.'
            );

            return 0;
        }

        if (!empty($attributeIds)) {
            $combination->setAttributes($attributeIds);
        }

        \StockAvailable::setQuantity((int) $product->id, (int) $combination->id, (int) ($variation['quantity'] ?? 0));

        return (int) $combination->id;
    }

    /**
     * Computes the product base price (minimum variation price when applicable).
     *
     * @param array<int, array<string, mixed>> $variations
     */
    private function computeBasePrice(float $itemPrice, array $variations): float
    {
        if (empty($variations)) {
            return $itemPrice;
        }

        $prices = array_map(static fn (array $variation): float => (float) ($variation['price'] ?? 0), $variations);
        $prices = array_filter($prices, static fn (float $price): bool => $price > 0);

        return !empty($prices) ? (float) min($prices) : $itemPrice;
    }

    /**
     * Converts an eBay gross price (taxes included) into the tax-excluded
     * price PrestaShop stores, using the configured tax rule.
     */
    private function priceExcludingTax(float $grossPrice): float
    {
        $taxRuleId = (int) \Configuration::get(Config::TAX_RULE);
        if ($taxRuleId <= 0 || $grossPrice <= 0) {
            return $grossPrice;
        }

        $rate = $this->defaultTaxRate($taxRuleId);
        if ($rate <= 0) {
            return $grossPrice;
        }

        return $grossPrice / (1 + $rate / 100);
    }

    /**
     * Returns the tax rate of a tax rules group for the shop default country.
     */
    private function defaultTaxRate(int $idTaxRulesGroup): float
    {
        if (isset(self::$taxRateCache[$idTaxRulesGroup])) {
            return self::$taxRateCache[$idTaxRulesGroup];
        }

        $idCountry = (int) \Configuration::get('PS_COUNTRY_DEFAULT');

        $rate = (float) \Db::getInstance()->getValue(
            'SELECT t.`rate` FROM ' . _DB_PREFIX_ . 'tax_rule tr
             INNER JOIN ' . _DB_PREFIX_ . 'tax t ON t.`id_tax` = tr.`id_tax`
             WHERE tr.`id_tax_rules_group` = ' . (int) $idTaxRulesGroup . '
               AND tr.`id_country` = ' . (int) $idCountry
        );

        if ($rate <= 0) {
            $rate = (float) \Db::getInstance()->getValue(
                'SELECT t.`rate` FROM ' . _DB_PREFIX_ . 'tax_rule tr
                 INNER JOIN ' . _DB_PREFIX_ . 'tax t ON t.`id_tax` = tr.`id_tax`
                 WHERE tr.`id_tax_rules_group` = ' . (int) $idTaxRulesGroup
            );
        }

        self::$taxRateCache[$idTaxRulesGroup] = $rate;

        return $rate;
    }

    /**
     * Resolves the PrestaShop category for an eBay category id.
     */
    private function resolveCategory(string $ebayCategoryId): int
    {
        if (isset(self::$categoryCache[$ebayCategoryId])) {
            return self::$categoryCache[$ebayCategoryId];
        }

        $map = $this->categoryMapRepository->findByEbayCategoryId($ebayCategoryId);
        if ($map !== null && $map->getIdCategory() > 0) {
            self::$categoryCache[$ebayCategoryId] = $map->getIdCategory();

            return $map->getIdCategory();
        }

        $default = (int) \Configuration::get(Config::DEFAULT_CATEGORY);
        if ($default > 0) {
            self::$categoryCache[$ebayCategoryId] = $default;

            return $default;
        }

        $home = (int) \Configuration::get('PS_HOME_CATEGORY');
        self::$categoryCache[$ebayCategoryId] = $home;

        return $home;
    }

    /**
     * Consumes one slot of the per-run image healing budget.
     *
     * Returns false once the budget is exhausted, so a run with many
     * image-less products only heals a few of them and stays fast.
     */
    private function consumeImageHealBudget(): bool
    {
        if (self::$healedProducts >= self::IMAGE_HEAL_BUDGET) {
            return false;
        }

        ++self::$healedProducts;

        return true;
    }

    /**
     * Downloads and attaches the eBay images to a product.
     *
     * @param array<int, mixed> $urls
     */
    private function attachProductImages(\Product $product, array $urls): void
    {
        $contents = $this->downloadImages($urls);
        $position = 0;

        foreach ($urls as $url) {
            $url = (string) $url;
            $content = $contents[$url] ?? null;

            if ($content === null || $content === '') {
                if ($url !== '') {
                    $this->log(
                        (int) $product->id,
                        '',
                        'image',
                        LinkBayLog::STATUS_ERROR,
                        'Failed to download the eBay image "' . $url . '" for product ' . (int) $product->id . '.'
                    );
                }
                ++$position;
                continue;
            }

            $this->attachImage($product, $content, $position === 0, $position + 1);
            ++$position;
        }
    }

    /**
     * Downloads several eBay images in parallel (bounded concurrency).
     *
     * @param array<int, mixed> $urls
     *
     * @return array<string, string|null> image bytes keyed by URL (null = failed)
     */
    private function downloadImages(array $urls): array
    {
        $urls = array_values(array_unique(array_filter(
            array_map('strval', $urls),
            static fn (string $url): bool => $url !== ''
        )));

        $results = [];
        if (empty($urls)) {
            return $results;
        }

        $requests = function () use ($urls) {
            foreach ($urls as $url) {
                yield $url => new Request('GET', $url);
            }
        };

        $pool = new Pool($this->httpClient(), $requests(), [
            'concurrency' => 4,
            'fulfilled' => function (\Psr\Http\Message\ResponseInterface $response, string $key) use (&$results): void {
                $results[$key] = (string) $response->getBody();
            },
            'rejected' => function (\Throwable $reason, string $key) use (&$results): void {
                $results[$key] = null;
            },
        ]);

        $pool->promise()->wait();

        return $results;
    }

    /**
     * Attaches already-downloaded image bytes to a product and generates the
     * PrestaShop image types.
     */
    private function attachImage(\Product $product, string $content, bool $cover, int $position): bool
    {
        $tmpFile = tempnam(_PS_TMP_IMG_DIR_, 'linkbay_');
        if ($tmpFile === false) {
            return false;
        }

        file_put_contents($tmpFile, $content);

        $image = new \Image();
        $image->id_product = (int) $product->id;
        $image->position = $position;
        $image->cover = $cover;

        if (!$image->add()) {
            @unlink($tmpFile);

            return false;
        }

        $image->associateTo(\Shop::getContextListShopID());

        $newPath = $image->getPathForCreation();
        \ImageManager::resize($tmpFile, $newPath . '.jpg');

        foreach (\ImageType::getImagesTypes('products') as $imageType) {
            \ImageManager::resize(
                $tmpFile,
                $newPath . '-' . stripslashes($imageType['name']) . '.jpg',
                (int) $imageType['width'],
                (int) $imageType['height'],
                'jpg'
            );
        }

        @unlink($tmpFile);

        return true;
    }

    /**
     * Inserts a mapping row between an eBay item and a PrestaShop product/combination.
     *
     * The base price (eBay gross price) and currency are stored on the parent
     * rows: they are the reference used by the dynamic price rules.
     */
    private function linkProduct(
        int $idProduct,
        int $idProductAttribute,
        string $ebayItemId,
        string $ebaySku,
        int $quantity,
        string $marketplaceId = '',
        float $basePrice = 0.0,
        string $priceCurrency = '',
    ): void {
        $link = new LinkBayProduct();
        $link->setIdProduct($idProduct)
            ->setIdProductAttribute($idProductAttribute)
            ->setEbayItemId($ebayItemId)
            ->setEbaySku($ebaySku)
            ->setMarketplaceId($marketplaceId)
            ->setLastSyncedQuantity($quantity)
            ->setSyncStatus('synced');

        if ($idProductAttribute === 0) {
            $link->setBasePrice($basePrice)
                ->setPriceCurrency($priceCurrency);
        }

        try {
            $this->productLinkRepository->save($link);
        } catch (\Throwable $e) {
            // A mapping row is never allowed to break the import itself.
            $this->log($idProduct, $ebayItemId, 'import', LinkBayLog::STATUS_ERROR, 'Failed to save the mapping row: ' . $e->getMessage());
        }
    }

    /**
     * Updates the parent mapping row quantity snapshot and base price.
     */
    private function updateParentLink(string $ebayItemId, int $quantity, float $basePrice = 0.0, string $priceCurrency = ''): void
    {
        $link = $this->productLinkRepository->findOneByEbayItemId($ebayItemId, 0);
        if ($link !== null) {
            $this->productLinkRepository->updateSyncState((int) $link->getId(), $quantity, 'synced');

            if ($basePrice > 0) {
                $this->productLinkRepository->updateBasePrice((int) $link->getId(), $basePrice, $priceCurrency);
            }
        }
    }

    /**
     * Finds or creates an attribute group by its public name.
     */
    private function findOrCreateAttributeGroup(string $name): int
    {
        if (isset(self::$attributeGroupCache[$name])) {
            return self::$attributeGroupCache[$name];
        }

        $id = (int) \Db::getInstance()->getValue(
            'SELECT `id_attribute_group` FROM ' . _DB_PREFIX_ . 'attribute_group_lang
            WHERE `name` = "' . pSQL($name) . '"'
        );

        if ($id > 0) {
            self::$attributeGroupCache[$name] = $id;

            return $id;
        }

        $attributeGroup = new \AttributeGroup();
        $attributeGroup->name = $this->multiLang($name);
        $attributeGroup->public_name = $this->multiLang($name);
        $attributeGroup->group_type = 'select';

        if (!$attributeGroup->add()) {
            return 0;
        }

        self::$attributeGroupCache[$name] = (int) $attributeGroup->id;

        return (int) $attributeGroup->id;
    }

    /**
     * Finds or creates an attribute value inside a group.
     */
    private function findOrCreateAttributeValue(int $idGroup, string $value): int
    {
        $cacheKey = $idGroup . '|' . $value;
        if (isset(self::$attributeValueCache[$cacheKey])) {
            return self::$attributeValueCache[$cacheKey];
        }

        $id = (int) \Db::getInstance()->getValue(
            'SELECT a.`id_attribute` FROM ' . _DB_PREFIX_ . 'attribute a
            INNER JOIN ' . _DB_PREFIX_ . 'attribute_lang al ON a.`id_attribute` = al.`id_attribute`
            WHERE a.`id_attribute_group` = ' . (int) $idGroup . ' AND al.`name` = "' . pSQL($value) . '"'
        );

        if ($id > 0) {
            self::$attributeValueCache[$cacheKey] = $id;

            return $id;
        }

        $attribute = new \ProductAttribute();
        $attribute->id_attribute_group = $idGroup;
        $attribute->name = $this->multiLang($value);

        if (!$attribute->add()) {
            return 0;
        }

        self::$attributeValueCache[$cacheKey] = (int) $attribute->id;

        return (int) $attribute->id;
    }

    /**
     * Builds a value for every active language.
     *
     * @return array<int, string>
     */
    private function multiLang(string $value): array
    {
        $result = [];
        foreach ($this->languageIds() as $idLang) {
            $result[$idLang] = $value;
        }

        return $result;
    }

    /**
     * @return int[]
     */
    private function languageIds(): array
    {
        if (self::$languageIds === null) {
            self::$languageIds = [];
            foreach (\Language::getLanguages(false) as $language) {
                if (is_array($language)) {
                    self::$languageIds[] = (int) $language['id_lang'];
                }
            }
        }

        return self::$languageIds;
    }

    /**
     * Writes a log entry without letting logging failures break the import.
     */
    private function log(int $idProduct, string $ebayItemId, string $action, string $status, string $message): void
    {
        try {
            $log = new LinkBayLog();
            $log->setIdProduct($idProduct)
                ->setEbayItemId($ebayItemId)
                ->setAction($action)
                ->setStatus($status)
                ->setMessage($message);

            $this->logRepository->add($log);
        } catch (\Throwable $e) {
            // Logging must never interrupt the import flow.
        }
    }

    private function httpClient(): Client
    {
        if ($this->httpClient === null) {
            $this->httpClient = new Client([
                'timeout' => 30,
                'connect_timeout' => 10,
            ]);
        }

        return $this->httpClient;
    }
}
