<?php
namespace Opencart\Admin\Model\Extension\Excelport\Module;
/**
 * ExcelPort model for OpenCart 4: exports all product tables to a multi-sheet
 * structure and validates/imports edits transactionally.
 */
class Excelport extends \Opencart\System\Engine\Model {
	private const CODE_TYPES = ['SKU', 'UPC', 'EAN', 'JAN', 'ISBN', 'MPN'];
	private const DATE_COLUMNS = ['date_available', 'date_start', 'date_end'];

	/**
	 * Build all requested workbook sheets for matching products.
	 */
	public function buildExportSheets(array $filter, array $includeSheets): array {
		$products = $this->getFilteredProducts($filter);
		$productIds = array_map(static fn(array $row): int => (int)$row['product_id'], $products);

		$manufacturers = $this->getManufacturersMap();
		$codes = $this->getProductCodesMap($productIds);
		$categories = $this->getProductJoinMap('product_to_category', 'category_id', $productIds);
		$stores = $this->getProductJoinMap('product_to_store', 'store_id', $productIds);
		$filters = $this->getProductJoinMap('product_filter', 'filter_id', $productIds);
		$downloads = $this->getProductJoinMap('product_to_download', 'download_id', $productIds);
		$related = $this->getProductJoinMap('product_related', 'related_id', $productIds);

		$productRows = [];

		foreach ($products as $p) {
			$pid = (int)$p['product_id'];
			$pCodes = $codes[$pid] ?? [];

			$productRows[] = [
				$pid,
				$this->decode((string)$p['model']),
				$pCodes['SKU'] ?? '',
				$pCodes['UPC'] ?? '',
				$pCodes['EAN'] ?? '',
				$pCodes['JAN'] ?? '',
				$pCodes['ISBN'] ?? '',
				$pCodes['MPN'] ?? '',
				$this->decode((string)$p['location']),
				(float)$p['price'],
				(int)$p['quantity'],
				(int)$p['minimum'],
				(int)$p['subtract'],
				(int)$p['stock_status_id'],
				(int)$p['shipping'],
				(string)$p['date_available'],
				(int)$p['manufacturer_id'],
				$manufacturers[(int)$p['manufacturer_id']] ?? '',
				(int)$p['tax_class_id'],
				(float)$p['weight'],
				(int)$p['weight_class_id'],
				(float)$p['length'],
				(float)$p['width'],
				(float)$p['height'],
				(int)$p['length_class_id'],
				(int)$p['points'],
				(int)$p['sort_order'],
				(int)$p['status'],
				(string)$p['image'],
				implode(',', $categories[$pid] ?? []),
				implode(',', $stores[$pid] ?? []),
				implode(',', $filters[$pid] ?? []),
				implode(',', $downloads[$pid] ?? []),
				implode(',', $related[$pid] ?? [])
			];
		}

		$sheets = [
			[
				'name'    => 'Products',
				'headers' => [
					'product_id', 'model', 'sku', 'upc', 'ean', 'jan', 'isbn', 'mpn', 'location',
					'price', 'quantity', 'minimum', 'subtract', 'stock_status_id', 'shipping',
					'date_available', 'manufacturer_id', 'manufacturer_name', 'tax_class_id',
					'weight', 'weight_class_id', 'length', 'width', 'height', 'length_class_id',
					'points', 'sort_order', 'status', 'image',
					'categories', 'stores', 'filters', 'downloads', 'related'
				],
				'rows'    => $productRows
			]
		];

		$sheets[] = $this->buildDescriptionsSheet($productIds);

		if (!empty($includeSheets['attributes'])) {
			$sheets[] = $this->buildAttributesSheet($productIds);
		}

		if (!empty($includeSheets['options'])) {
			$sheets[] = $this->buildOptionsSheet($productIds);
		}

		if (!empty($includeSheets['discounts'])) {
			$sheets[] = $this->buildDiscountsSheet($productIds, 0, 'Discounts');
		}

		if (!empty($includeSheets['specials'])) {
			$sheets[] = $this->buildDiscountsSheet($productIds, 1, 'Specials');
		}

		if (!empty($includeSheets['images'])) {
			$sheets[] = $this->buildImagesSheet($productIds);
		}

		if (!empty($includeSheets['rewards'])) {
			$sheets[] = $this->buildRewardsSheet($productIds);
		}

		if (!empty($includeSheets['seo_urls'])) {
			$sheets[] = $this->buildSeoUrlsSheet($productIds);
		}

		if (!empty($includeSheets['reference'])) {
			$sheets[] = $this->buildReferenceSheet();
		}

		return [
			'product_count' => count($products),
			'sheets'        => $sheets
		];
	}

	/**
	 * Count matching products for export UI preview.
	 */
	public function getTotalFilteredProducts(array $filter): int {
		[$where, $join] = $this->buildFilterClauses($filter);
		$sql = "SELECT COUNT(DISTINCT p.`product_id`) AS total FROM `" . DB_PREFIX . "product` p" . $join . $where;
		$query = $this->db->query($sql);

		return (int)$query->row['total'];
	}

	/**
	 * Validate a parsed workbook without writing to the database.
	 */
	public function previewWorkbook(array $rawSheets, array $options): array {
		$sheets = $this->normalizeSheets($rawSheets);
		$errors = [];
		$warnings = [];

		if (!isset($sheets['products'])) {
			$errors[] = 'Missing required "Products" worksheet.';

			return [
				'valid'       => false,
				'errors'      => $errors,
				'warnings'    => $warnings,
				'summary'     => [],
				'sheet_names' => array_keys($rawSheets)
			];
		}

		$existingProducts = $this->getExistingProductsLookup();
		$lookups = $this->getValidationLookups();
		$createMissing = !empty($options['create_missing']);
		$matchByModel = !empty($options['match_by_model']);

		$productRows = $sheets['products']['rows'];
		$descProductRefs = [];

		if (isset($sheets['descriptions'])) {
			foreach ($sheets['descriptions']['rows'] as $i => $row) {
				$ref = trim((string)($row['product_id'] ?? ''));

				if ($ref !== '') {
					$descProductRefs[$ref] = true;
				}

				$langId = (int)($row['language_id'] ?? 0);

				if (!isset($lookups['languages'][$langId])) {
					$errors[] = 'Descriptions row ' . ($i + 2) . ': unknown language_id "' . $langId . '".';
				}

				if (trim((string)($row['name'] ?? '')) === '') {
					$errors[] = 'Descriptions row ' . ($i + 2) . ': product name cannot be empty.';
				}
			}
		}

		$toUpdate = 0;
		$toCreate = 0;
		$toSkip = 0;
		$seenRefs = [];
		$samples = [];

		foreach ($productRows as $i => $row) {
			$rowNum = $i + 2;
			$rawId = trim((string)($row['product_id'] ?? ''));
			$model = trim((string)($row['model'] ?? ''));
			$action = '';
			$resolvedId = 0;

			if ($rawId !== '' && ctype_digit($rawId) && (int)$rawId > 0) {
				$pid = (int)$rawId;

				if (isset($existingProducts['by_id'][$pid])) {
					$action = 'update';
					$resolvedId = $pid;
				} elseif ($createMissing) {
					$action = 'create';
				} else {
					$action = 'skip';
				}
			} elseif ($matchByModel && $model !== '' && isset($existingProducts['by_model'][strtolower($model)])) {
				$matches = $existingProducts['by_model'][strtolower($model)];

				if (count($matches) > 1) {
					$errors[] = 'Products row ' . $rowNum . ': model "' . $model . '" matches multiple products; specify product_id.';
					continue;
				}

				$action = 'update';
				$resolvedId = $matches[0];
			} elseif ($createMissing) {
				$action = 'create';
			} else {
				$action = 'skip';
			}

			if ($rawId !== '') {
				if (isset($seenRefs[$rawId])) {
					$errors[] = 'Products row ' . $rowNum . ': duplicate product_id "' . $rawId . '".';
				}

				$seenRefs[$rawId] = true;
			}

			if ($model === '' && $action !== 'skip') {
				$errors[] = 'Products row ' . $rowNum . ': model is required.';
			}

			if (isset($row['price']) && $row['price'] !== '' && (!is_numeric($row['price']) || (float)$row['price'] < 0)) {
				$errors[] = 'Products row ' . $rowNum . ': invalid price "' . $row['price'] . '".';
			}

			if (isset($row['quantity']) && $row['quantity'] !== '' && !is_numeric($row['quantity'])) {
				$errors[] = 'Products row ' . $rowNum . ': invalid quantity "' . $row['quantity'] . '".';
			}

			$stockStatusId = (int)($row['stock_status_id'] ?? 0);

			if ($stockStatusId > 0 && !isset($lookups['stock_statuses'][$stockStatusId])) {
				$warnings[] = 'Products row ' . $rowNum . ': stock_status_id ' . $stockStatusId . ' not found in store.';
			}

			$manufacturerId = (int)($row['manufacturer_id'] ?? 0);

			if ($manufacturerId > 0 && !isset($lookups['manufacturers'][$manufacturerId])) {
				$warnings[] = 'Products row ' . $rowNum . ': manufacturer_id ' . $manufacturerId . ' not found in store.';
			}

			if ($action === 'create') {
				if ($rawId === '' && !$matchByModel && !isset($sheets['descriptions'])) {
					$errors[] = 'Products row ' . $rowNum . ': new product requires a Descriptions sheet row.';
				} elseif ($rawId !== '' && isset($sheets['descriptions']) && !isset($descProductRefs[$rawId])) {
					$warnings[] = 'Products row ' . $rowNum . ': new product "' . $rawId . '" has no matching Descriptions row.';
				}

				$toCreate++;
			} elseif ($action === 'update') {
				$toUpdate++;
			} else {
				$toSkip++;
			}

			if (count($samples) < 8) {
				$samples[] = [
					'row'        => $rowNum,
					'product_id' => $resolvedId ?: ($rawId ?: 'NEW'),
					'model'      => $model,
					'price'      => isset($row['price']) && $row['price'] !== '' ? number_format((float)$row['price'], 2) : '',
					'quantity'   => (string)($row['quantity'] ?? ''),
					'status'     => (string)($row['status'] ?? ''),
					'action'     => $action
				];
			}
		}

		$this->validateChildSheets($sheets, $lookups, $errors, $warnings);

		$sheetCounts = [];

		foreach ($rawSheets as $name => $sheetData) {
			if (strtolower($name) === 'reference') {
				continue;
			}

			$sheetCounts[$name] = count($sheetData['rows'] ?? []);
		}

		return [
			'valid'       => empty($errors),
			'errors'      => array_slice($errors, 0, 50),
			'error_total' => count($errors),
			'warnings'    => array_slice($warnings, 0, 50),
			'summary'     => [
				'total_rows'   => count($productRows),
				'to_update'    => $toUpdate,
				'to_create'    => $toCreate,
				'to_skip'      => $toSkip,
				'sheet_counts' => $sheetCounts
			],
			'samples'     => $samples
		];
	}

	/**
	 * Import a validated workbook inside a single database transaction.
	 */
	public function importWorkbook(array $rawSheets, array $options): array {
		$preview = $this->previewWorkbook($rawSheets, $options);

		if (!$preview['valid']) {
			return [
				'success' => false,
				'errors'  => $preview['errors'],
				'summary' => $preview['summary']
			];
		}

		$sheets = $this->normalizeSheets($rawSheets);
		$existingProducts = $this->getExistingProductsLookup();
		$createMissing = !empty($options['create_missing']);
		$matchByModel = !empty($options['match_by_model']);
		$defaultStockStatusId = (int)$this->config->get('config_stock_status_id');

		$refToProductId = [];
		$touchedIds = [];
		$updated = 0;
		$created = 0;
		$skipped = 0;

		$this->db->query("START TRANSACTION");

		try {
			foreach ($sheets['products']['rows'] as $row) {
				$rawId = trim((string)($row['product_id'] ?? ''));
				$model = trim((string)($row['model'] ?? ''));
				$targetId = 0;
				$isNew = false;

				if ($rawId !== '' && ctype_digit($rawId) && (int)$rawId > 0) {
					$pid = (int)$rawId;

					if (isset($existingProducts['by_id'][$pid])) {
						$targetId = $pid;
					} elseif ($createMissing) {
						$isNew = true;
					} else {
						$skipped++;
						continue;
					}
				} elseif ($matchByModel && $model !== '' && isset($existingProducts['by_model'][strtolower($model)])) {
					$targetId = $existingProducts['by_model'][strtolower($model)][0];
				} elseif ($createMissing) {
					$isNew = true;
				} else {
					$skipped++;
					continue;
				}

				$fields = $this->extractProductColumns($row, $isNew ? $defaultStockStatusId : 0);

				if ($isNew) {
					$this->db->query($this->buildInsertProductSql($fields));
					$targetId = (int)$this->db->getLastId();
					$created++;
				} else {
					$this->db->query($this->buildUpdateProductSql($targetId, $fields));
					$updated++;
				}

				if ($rawId !== '') {
					$refToProductId[$rawId] = $targetId;
				}

				$touchedIds[$targetId] = $targetId;

				$this->syncProductCodes($targetId, $row);
				$this->syncProductJoins($targetId, $row, $isNew);
			}

			$touchedList = array_values($touchedIds);

			if ($touchedList) {
				if (isset($sheets['descriptions'])) {
					$this->syncDescriptions($touchedList, $sheets['descriptions']['rows'], $refToProductId);
				}

				if (isset($sheets['attributes'])) {
					$this->syncAttributes($touchedList, $sheets['attributes']['rows'], $refToProductId);
				}

				if (isset($sheets['options'])) {
					$this->syncOptions($touchedList, $sheets['options']['rows'], $refToProductId);
				}

				if (isset($sheets['discounts'])) {
					$this->syncDiscounts($touchedList, $sheets['discounts']['rows'], $refToProductId, 0);
				}

				if (isset($sheets['specials'])) {
					$this->syncDiscounts($touchedList, $sheets['specials']['rows'], $refToProductId, 1);
				}

				if (isset($sheets['images'])) {
					$this->syncImages($touchedList, $sheets['images']['rows'], $refToProductId);
				}

				if (isset($sheets['rewards'])) {
					$this->syncRewards($touchedList, $sheets['rewards']['rows'], $refToProductId);
				}

				if (isset($sheets['seo_urls'])) {
					$this->syncSeoUrls($touchedList, $sheets['seo_urls']['rows'], $refToProductId);
				}
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");
			throw $e;
		}

		$this->cache->delete('product');
		$this->cache->delete('seo_url');

		return [
			'success' => true,
			'updated' => $updated,
			'created' => $created,
			'skipped' => $skipped,
			'touched' => count($touchedList),
			'sheets'  => array_keys($sheets)
		];
	}

	private function buildFilterClauses(array $filter): array {
		$where = [];
		$join = '';

		if (!empty($filter['filter_name'])) {
			$join .= " LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "')";
			$where[] = "pd.`name` LIKE '%" . $this->db->escape((string)$filter['filter_name']) . "%'";
		}

		if (!empty($filter['filter_model'])) {
			$where[] = "p.`model` LIKE '%" . $this->db->escape((string)$filter['filter_model']) . "%'";
		}

		if (!empty($filter['filter_category_id'])) {
			$join .= " INNER JOIN `" . DB_PREFIX . "product_to_category` p2c ON (p.`product_id` = p2c.`product_id`)";
			$where[] = "p2c.`category_id` = '" . (int)$filter['filter_category_id'] . "'";
		}

		if (isset($filter['filter_manufacturer_id']) && $filter['filter_manufacturer_id'] !== '') {
			$where[] = "p.`manufacturer_id` = '" . (int)$filter['filter_manufacturer_id'] . "'";
		}

		if (isset($filter['filter_status']) && $filter['filter_status'] !== '') {
			$where[] = "p.`status` = '" . (int)$filter['filter_status'] . "'";
		}

		if (!empty($filter['filter_product_id_from'])) {
			$where[] = "p.`product_id` >= '" . (int)$filter['filter_product_id_from'] . "'";
		}

		if (!empty($filter['filter_product_id_to'])) {
			$where[] = "p.`product_id` <= '" . (int)$filter['filter_product_id_to'] . "'";
		}

		$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

		return [$whereSql, $join];
	}

	private function getFilteredProducts(array $filter): array {
		[$where, $join] = $this->buildFilterClauses($filter);

		$sql = "SELECT DISTINCT p.* FROM `" . DB_PREFIX . "product` p" . $join . $where . " ORDER BY p.`product_id` ASC";

		if (!empty($filter['limit'])) {
			$start = max(0, (int)($filter['start'] ?? 0));
			$limit = max(1, (int)$filter['limit']);
			$sql .= " LIMIT " . $start . "," . $limit;
		}

		return $this->db->query($sql)->rows;
	}

	private function inClause(array $ids): string {
		return implode(',', array_map('intval', $ids));
	}

	private function getManufacturersMap(): array {
		$map = [];

		foreach ($this->db->query("SELECT `manufacturer_id`, `name` FROM `" . DB_PREFIX . "manufacturer`")->rows as $row) {
			$map[(int)$row['manufacturer_id']] = $this->decode((string)$row['name']);
		}

		return $map;
	}

	private function getProductCodesMap(array $productIds): array {
		if (!$productIds) {
			return [];
		}

		$map = [];
		$query = $this->db->query("SELECT `product_id`, `code`, `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` IN (" . $this->inClause($productIds) . ")");

		foreach ($query->rows as $row) {
			$map[(int)$row['product_id']][strtoupper((string)$row['code'])] = (string)$row['value'];
		}

		return $map;
	}

	private function getProductJoinMap(string $table, string $col, array $productIds): array {
		if (!$productIds) {
			return [];
		}

		$map = [];
		$query = $this->db->query("SELECT `product_id`, `" . $col . "` FROM `" . DB_PREFIX . $table . "` WHERE `product_id` IN (" . $this->inClause($productIds) . ") ORDER BY `" . $col . "` ASC");

		foreach ($query->rows as $row) {
			$map[(int)$row['product_id']][] = (int)$row[$col];
		}

		return $map;
	}

	private function buildDescriptionsSheet(array $productIds): array {
		$rows = [];

		if ($productIds) {
			$query = $this->db->query("SELECT pd.*, l.`code` AS language_code FROM `" . DB_PREFIX . "product_description` pd LEFT JOIN `" . DB_PREFIX . "language` l ON (pd.`language_id` = l.`language_id`) WHERE pd.`product_id` IN (" . $this->inClause($productIds) . ") ORDER BY pd.`product_id` ASC, pd.`language_id` ASC");

			foreach ($query->rows as $r) {
				$rows[] = [
					(int)$r['product_id'],
					(int)$r['language_id'],
					(string)$r['language_code'],
					$this->decode((string)$r['name']),
					$this->decode((string)$r['description']),
					$this->decode((string)$r['meta_title']),
					$this->decode((string)$r['meta_description']),
					$this->decode((string)$r['meta_keyword']),
					$this->decode((string)$r['tag'])
				];
			}
		}

		return [
			'name'    => 'Descriptions',
			'headers' => ['product_id', 'language_id', 'language_code', 'name', 'description', 'meta_title', 'meta_description', 'meta_keyword', 'tag'],
			'rows'    => $rows
		];
	}

	private function buildAttributesSheet(array $productIds): array {
		$rows = [];

		if ($productIds) {
			$langId = (int)$this->config->get('config_language_id');
			$query = $this->db->query("SELECT pa.*, ad.`name` AS attribute_name FROM `" . DB_PREFIX . "product_attribute` pa LEFT JOIN `" . DB_PREFIX . "attribute_description` ad ON (pa.`attribute_id` = ad.`attribute_id` AND ad.`language_id` = '" . $langId . "') WHERE pa.`product_id` IN (" . $this->inClause($productIds) . ") ORDER BY pa.`product_id` ASC, pa.`attribute_id` ASC, pa.`language_id` ASC");

			foreach ($query->rows as $r) {
				$rows[] = [
					(int)$r['product_id'],
					(int)$r['attribute_id'],
					$this->decode((string)$r['attribute_name']),
					(int)$r['language_id'],
					$this->decode((string)$r['text'])
				];
			}
		}

		return [
			'name'    => 'Attributes',
			'headers' => ['product_id', 'attribute_id', 'attribute_name', 'language_id', 'text'],
			'rows'    => $rows
		];
	}

	private function buildOptionsSheet(array $productIds): array {
		$rows = [];

		if ($productIds) {
			$langId = (int)$this->config->get('config_language_id');
			$in = $this->inClause($productIds);

			$options = $this->db->query("SELECT po.*, o.`type`, od.`name` AS option_name FROM `" . DB_PREFIX . "product_option` po LEFT JOIN `" . DB_PREFIX . "option` o ON (po.`option_id` = o.`option_id`) LEFT JOIN `" . DB_PREFIX . "option_description` od ON (po.`option_id` = od.`option_id` AND od.`language_id` = '" . $langId . "') WHERE po.`product_id` IN (" . $in . ") ORDER BY po.`product_id` ASC, po.`product_option_id` ASC")->rows;
			$values = $this->db->query("SELECT pov.*, ovd.`name` AS option_value_name FROM `" . DB_PREFIX . "product_option_value` pov LEFT JOIN `" . DB_PREFIX . "option_value_description` ovd ON (pov.`option_value_id` = ovd.`option_value_id` AND ovd.`language_id` = '" . $langId . "') WHERE pov.`product_id` IN (" . $in . ") ORDER BY pov.`product_id` ASC, pov.`product_option_value_id` ASC")->rows;

			$valuesByPo = [];

			foreach ($values as $v) {
				$valuesByPo[(int)$v['product_option_id']][] = $v;
			}

			foreach ($options as $po) {
				$poId = (int)$po['product_option_id'];
				$poValues = $valuesByPo[$poId] ?? [];

				if ($poValues) {
					foreach ($poValues as $v) {
						$rows[] = [
							(int)$po['product_id'],
							(int)$po['option_id'],
							$this->decode((string)$po['option_name']),
							(string)$po['type'],
							(int)$po['required'],
							'',
							(int)$v['option_value_id'],
							$this->decode((string)$v['option_value_name']),
							(int)$v['quantity'],
							(int)$v['subtract'],
							(float)$v['price'],
							(string)$v['price_prefix'],
							(int)$v['points'],
							(string)$v['points_prefix'],
							(float)$v['weight'],
							(string)$v['weight_prefix']
						];
					}
				} else {
					$rows[] = [
						(int)$po['product_id'],
						(int)$po['option_id'],
						$this->decode((string)$po['option_name']),
						(string)$po['type'],
						(int)$po['required'],
						$this->decode((string)$po['value']),
						0, '', 0, 0, 0.0, '+', 0, '+', 0.0, '+'
					];
				}
			}
		}

		return [
			'name'    => 'Options',
			'headers' => ['product_id', 'option_id', 'option_name', 'type', 'required', 'value', 'option_value_id', 'option_value_name', 'quantity', 'subtract', 'price', 'price_prefix', 'points', 'points_prefix', 'weight', 'weight_prefix'],
			'rows'    => $rows
		];
	}

	private function buildDiscountsSheet(array $productIds, int $specialFlag, string $sheetName): array {
		$rows = [];

		if ($productIds) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` IN (" . $this->inClause($productIds) . ") AND `special` = '" . (int)$specialFlag . "' ORDER BY `product_id` ASC, `priority` ASC, `product_discount_id` ASC");

			foreach ($query->rows as $r) {
				if ($specialFlag === 0) {
					$rows[] = [
						(int)$r['product_id'],
						(int)$r['customer_group_id'],
						(int)$r['quantity'],
						(int)$r['priority'],
						(float)$r['price'],
						(string)($r['type'] ?: 'F'),
						(string)$r['date_start'],
						(string)$r['date_end']
					];
				} else {
					$rows[] = [
						(int)$r['product_id'],
						(int)$r['customer_group_id'],
						(int)$r['priority'],
						(float)$r['price'],
						(string)($r['type'] ?: 'F'),
						(string)$r['date_start'],
						(string)$r['date_end']
					];
				}
			}
		}

		$headers = $specialFlag === 0
			? ['product_id', 'customer_group_id', 'quantity', 'priority', 'price', 'type', 'date_start', 'date_end']
			: ['product_id', 'customer_group_id', 'priority', 'price', 'type', 'date_start', 'date_end'];

		return [
			'name'    => $sheetName,
			'headers' => $headers,
			'rows'    => $rows
		];
	}

	private function buildImagesSheet(array $productIds): array {
		$rows = [];

		if ($productIds) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_image` WHERE `product_id` IN (" . $this->inClause($productIds) . ") ORDER BY `product_id` ASC, `sort_order` ASC, `product_image_id` ASC");

			foreach ($query->rows as $r) {
				$rows[] = [(int)$r['product_id'], (string)$r['image'], (int)$r['sort_order']];
			}
		}

		return [
			'name'    => 'Images',
			'headers' => ['product_id', 'image', 'sort_order'],
			'rows'    => $rows
		];
	}

	private function buildRewardsSheet(array $productIds): array {
		$rows = [];

		if ($productIds) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_reward` WHERE `product_id` IN (" . $this->inClause($productIds) . ") ORDER BY `product_id` ASC, `customer_group_id` ASC");

			foreach ($query->rows as $r) {
				$rows[] = [(int)$r['product_id'], (int)$r['customer_group_id'], (int)$r['points']];
			}
		}

		return [
			'name'    => 'Rewards',
			'headers' => ['product_id', 'customer_group_id', 'points'],
			'rows'    => $rows
		];
	}

	private function buildSeoUrlsSheet(array $productIds): array {
		$rows = [];

		if ($productIds) {
			$in = implode(',', array_map(static fn(int $id): string => "'" . $id . "'", $productIds));
			$query = $this->db->query("SELECT `value` AS product_id, `store_id`, `language_id`, `keyword`, `sort_order` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'product_id' AND `value` IN (" . $in . ") ORDER BY CAST(`value` AS UNSIGNED) ASC, `store_id` ASC, `language_id` ASC");

			foreach ($query->rows as $r) {
				$rows[] = [
					(int)$r['product_id'],
					(int)$r['store_id'],
					(int)$r['language_id'],
					(string)$r['keyword'],
					(int)$r['sort_order']
				];
			}
		}

		return [
			'name'    => 'SEO_URLs',
			'headers' => ['product_id', 'store_id', 'language_id', 'keyword', 'sort_order'],
			'rows'    => $rows
		];
	}

	private function buildReferenceSheet(): array {
		$langId = (int)$this->config->get('config_language_id');
		$rows = [];

		foreach ($this->db->query("SELECT `language_id`, `name`, `code` FROM `" . DB_PREFIX . "language` ORDER BY `language_id` ASC")->rows as $r) {
			$rows[] = ['language_id', (int)$r['language_id'], $r['name'], $r['code']];
		}

		$rows[] = ['store_id', 0, $this->config->get('config_name'), 'Default store'];

		foreach ($this->db->query("SELECT `store_id`, `name`, `url` FROM `" . DB_PREFIX . "store` ORDER BY `store_id` ASC")->rows as $r) {
			$rows[] = ['store_id', (int)$r['store_id'], $r['name'], $r['url']];
		}

		foreach ($this->db->query("SELECT `stock_status_id`, `name` FROM `" . DB_PREFIX . "stock_status` WHERE `language_id` = '" . $langId . "' ORDER BY `stock_status_id` ASC")->rows as $r) {
			$rows[] = ['stock_status_id', (int)$r['stock_status_id'], $this->decode($r['name']), ''];
		}

		foreach ($this->db->query("SELECT `tax_class_id`, `title` FROM `" . DB_PREFIX . "tax_class` ORDER BY `tax_class_id` ASC")->rows as $r) {
			$rows[] = ['tax_class_id', (int)$r['tax_class_id'], $this->decode($r['title']), ''];
		}

		foreach ($this->db->query("SELECT `weight_class_id`, `title`, `unit` FROM `" . DB_PREFIX . "weight_class_description` WHERE `language_id` = '" . $langId . "' ORDER BY `weight_class_id` ASC")->rows as $r) {
			$rows[] = ['weight_class_id', (int)$r['weight_class_id'], $this->decode($r['title']), $r['unit']];
		}

		foreach ($this->db->query("SELECT `length_class_id`, `title`, `unit` FROM `" . DB_PREFIX . "length_class_description` WHERE `language_id` = '" . $langId . "' ORDER BY `length_class_id` ASC")->rows as $r) {
			$rows[] = ['length_class_id', (int)$r['length_class_id'], $this->decode($r['title']), $r['unit']];
		}

		foreach ($this->db->query("SELECT `customer_group_id`, `name` FROM `" . DB_PREFIX . "customer_group_description` WHERE `language_id` = '" . $langId . "' ORDER BY `customer_group_id` ASC")->rows as $r) {
			$rows[] = ['customer_group_id', (int)$r['customer_group_id'], $this->decode($r['name']), ''];
		}

		foreach ($this->db->query("SELECT `manufacturer_id`, `name` FROM `" . DB_PREFIX . "manufacturer` ORDER BY `name` ASC")->rows as $r) {
			$rows[] = ['manufacturer_id', (int)$r['manufacturer_id'], $this->decode($r['name']), ''];
		}

		$catSql = "SELECT cp.`category_id`, GROUP_CONCAT(cd1.`name` ORDER BY cp.`level` SEPARATOR ' > ') AS path FROM `" . DB_PREFIX . "category_path` cp LEFT JOIN `" . DB_PREFIX . "category_description` cd1 ON (cp.`path_id` = cd1.`category_id` AND cd1.`language_id` = '" . $langId . "') GROUP BY cp.`category_id` ORDER BY path ASC";

		foreach ($this->db->query($catSql)->rows as $r) {
			$rows[] = ['category_id', (int)$r['category_id'], $this->decode((string)$r['path']), ''];
		}

		foreach ($this->db->query("SELECT `attribute_id`, `name` FROM `" . DB_PREFIX . "attribute_description` WHERE `language_id` = '" . $langId . "' ORDER BY `name` ASC")->rows as $r) {
			$rows[] = ['attribute_id', (int)$r['attribute_id'], $this->decode($r['name']), ''];
		}

		foreach ($this->db->query("SELECT o.`option_id`, o.`type`, od.`name` FROM `" . DB_PREFIX . "option` o LEFT JOIN `" . DB_PREFIX . "option_description` od ON (o.`option_id` = od.`option_id` AND od.`language_id` = '" . $langId . "') ORDER BY od.`name` ASC")->rows as $r) {
			$rows[] = ['option_id', (int)$r['option_id'], $this->decode((string)$r['name']), $r['type']];
		}

		return [
			'name'    => 'Reference',
			'headers' => ['type', 'id', 'name', 'extra'],
			'rows'    => $rows
		];
	}

	private function normalizeSheets(array $rawSheets): array {
		$out = [];

		foreach ($rawSheets as $name => $data) {
			$out[strtolower(trim((string)$name))] = $data;
		}

		return $out;
	}

	private function getExistingProductsLookup(): array {
		$byId = [];
		$byModel = [];

		foreach ($this->db->query("SELECT `product_id`, `model` FROM `" . DB_PREFIX . "product`")->rows as $r) {
			$pid = (int)$r['product_id'];
			$byId[$pid] = true;
			$modelKey = strtolower(trim($this->decode((string)$r['model'])));

			if ($modelKey !== '') {
				$byModel[$modelKey][] = $pid;
			}
		}

		return ['by_id' => $byId, 'by_model' => $byModel];
	}

	private function getValidationLookups(): array {
		$lookups = [
			'languages'       => [],
			'stores'          => [0 => true],
			'stock_statuses'  => [],
			'manufacturers'   => [],
			'customer_groups' => [],
			'attributes'      => [],
			'options'         => []
		];

		foreach ($this->db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language`")->rows as $r) {
			$lookups['languages'][(int)$r['language_id']] = true;
		}

		foreach ($this->db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows as $r) {
			$lookups['stores'][(int)$r['store_id']] = true;
		}

		foreach ($this->db->query("SELECT `stock_status_id` FROM `" . DB_PREFIX . "stock_status`")->rows as $r) {
			$lookups['stock_statuses'][(int)$r['stock_status_id']] = true;
		}

		foreach ($this->db->query("SELECT `manufacturer_id` FROM `" . DB_PREFIX . "manufacturer`")->rows as $r) {
			$lookups['manufacturers'][(int)$r['manufacturer_id']] = true;
		}

		foreach ($this->db->query("SELECT `customer_group_id` FROM `" . DB_PREFIX . "customer_group`")->rows as $r) {
			$lookups['customer_groups'][(int)$r['customer_group_id']] = true;
		}

		foreach ($this->db->query("SELECT `attribute_id` FROM `" . DB_PREFIX . "attribute`")->rows as $r) {
			$lookups['attributes'][(int)$r['attribute_id']] = true;
		}

		foreach ($this->db->query("SELECT `option_id` FROM `" . DB_PREFIX . "option`")->rows as $r) {
			$lookups['options'][(int)$r['option_id']] = true;
		}

		return $lookups;
	}

	private function validateChildSheets(array $sheets, array $lookups, array &$errors, array &$warnings): void {
		if (isset($sheets['attributes'])) {
			foreach ($sheets['attributes']['rows'] as $i => $row) {
				$attrId = (int)($row['attribute_id'] ?? 0);
				$langId = (int)($row['language_id'] ?? 0);

				if (!isset($lookups['attributes'][$attrId])) {
					$errors[] = 'Attributes row ' . ($i + 2) . ': unknown attribute_id "' . $attrId . '".';
				}

				if (!isset($lookups['languages'][$langId])) {
					$errors[] = 'Attributes row ' . ($i + 2) . ': unknown language_id "' . $langId . '".';
				}
			}
		}

		if (isset($sheets['options'])) {
			foreach ($sheets['options']['rows'] as $i => $row) {
				$optionId = (int)($row['option_id'] ?? 0);

				if (!isset($lookups['options'][$optionId])) {
					$errors[] = 'Options row ' . ($i + 2) . ': unknown option_id "' . $optionId . '".';
				}
			}
		}

		foreach (['discounts' => 'Discounts', 'specials' => 'Specials'] as $key => $label) {
			if (isset($sheets[$key])) {
				foreach ($sheets[$key]['rows'] as $i => $row) {
					$cgId = (int)($row['customer_group_id'] ?? 0);

					if (!isset($lookups['customer_groups'][$cgId])) {
						$warnings[] = $label . ' row ' . ($i + 2) . ': customer_group_id "' . $cgId . '" not found.';
					}

					if (!is_numeric($row['price'] ?? '')) {
						$errors[] = $label . ' row ' . ($i + 2) . ': price must be numeric.';
					}
				}
			}
		}

		if (isset($sheets['rewards'])) {
			foreach ($sheets['rewards']['rows'] as $i => $row) {
				$cgId = (int)($row['customer_group_id'] ?? 0);

				if (!isset($lookups['customer_groups'][$cgId])) {
					$warnings[] = 'Rewards row ' . ($i + 2) . ': customer_group_id "' . $cgId . '" not found.';
				}
			}
		}

		if (isset($sheets['seo_urls'])) {
			foreach ($sheets['seo_urls']['rows'] as $i => $row) {
				$storeId = (int)($row['store_id'] ?? 0);
				$langId = (int)($row['language_id'] ?? 0);

				if (!isset($lookups['stores'][$storeId])) {
					$errors[] = 'SEO_URLs row ' . ($i + 2) . ': unknown store_id "' . $storeId . '".';
				}

				if (!isset($lookups['languages'][$langId])) {
					$errors[] = 'SEO_URLs row ' . ($i + 2) . ': unknown language_id "' . $langId . '".';
				}
			}
		}
	}

	private function extractProductColumns(array $row, int $defaultStockStatusId): array {
		$fields = [];

		$stringCols = ['model', 'location', 'image'];

		foreach ($stringCols as $col) {
			if (array_key_exists($col, $row)) {
				$fields[$col] = $col === 'image' ? trim((string)$row[$col]) : $this->encode(trim((string)$row[$col]));
			}
		}

		$intCols = ['quantity', 'minimum', 'subtract', 'stock_status_id', 'shipping', 'manufacturer_id', 'tax_class_id', 'weight_class_id', 'length_class_id', 'points', 'sort_order', 'status'];

		foreach ($intCols as $col) {
			if (array_key_exists($col, $row) && $row[$col] !== '') {
				$fields[$col] = (int)$row[$col];
			}
		}

		$floatCols = ['price', 'weight', 'length', 'width', 'height'];

		foreach ($floatCols as $col) {
			if (array_key_exists($col, $row) && $row[$col] !== '') {
				$fields[$col] = (float)$row[$col];
			}
		}

		if (array_key_exists('date_available', $row) && trim((string)$row['date_available']) !== '') {
			$fields['date_available'] = \Opencart\System\Library\Extension\Excelport\Xlsx::normalizeDate((string)$row['date_available']);
		}

		if ($defaultStockStatusId > 0) {
			$fields += [
				'model'           => '',
				'location'        => '',
				'image'           => '',
				'quantity'        => 0,
				'minimum'         => 1,
				'subtract'        => 1,
				'stock_status_id' => $defaultStockStatusId,
				'shipping'        => 1,
				'manufacturer_id' => 0,
				'tax_class_id'    => 0,
				'weight_class_id' => (int)$this->config->get('config_weight_class_id'),
				'length_class_id' => (int)$this->config->get('config_length_class_id'),
				'points'          => 0,
				'sort_order'      => 0,
				'status'          => 1,
				'price'           => 0.0,
				'weight'          => 0.0,
				'length'          => 0.0,
				'width'           => 0.0,
				'height'          => 0.0,
				'date_available'  => date('Y-m-d')
			];
		}

		return $fields;
	}

	private function buildInsertProductSql(array $fields): string {
		$sets = ["`master_id` = '0'", "`variant` = ''", "`override` = ''", "`date_added` = NOW()", "`date_modified` = NOW()"];

		foreach ($fields as $col => $val) {
			$sets[] = "`" . $col . "` = '" . $this->db->escape((string)$val) . "'";
		}

		return "INSERT INTO `" . DB_PREFIX . "product` SET " . implode(', ', $sets);
	}

	private function buildUpdateProductSql(int $productId, array $fields): string {
		$sets = ["`date_modified` = NOW()"];

		foreach ($fields as $col => $val) {
			$sets[] = "`" . $col . "` = '" . $this->db->escape((string)$val) . "'";
		}

		return "UPDATE `" . DB_PREFIX . "product` SET " . implode(', ', $sets) . " WHERE `product_id` = '" . (int)$productId . "'";
	}

	private function syncProductCodes(int $productId, array $row): void {
		$present = [];

		foreach (self::CODE_TYPES as $code) {
			$key = strtolower($code);

			if (array_key_exists($key, $row)) {
				$present[$code] = trim((string)$row[$key]);
			}
		}

		if (!$present) {
			return;
		}

		foreach ($present as $code => $value) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = '" . (int)$productId . "' AND `code` = '" . $this->db->escape($code) . "'");

			if ($value !== '') {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_code` SET `product_id` = '" . (int)$productId . "', `code` = '" . $this->db->escape($code) . "', `value` = '" . $this->db->escape($value) . "'");
			}
		}
	}

	private function syncProductJoins(int $productId, array $row, bool $isNew): void {
		$joins = [
			'categories' => ['product_to_category', 'category_id'],
			'stores'     => ['product_to_store', 'store_id'],
			'filters'    => ['product_filter', 'filter_id'],
			'downloads'  => ['product_to_download', 'download_id'],
			'related'    => ['product_related', 'related_id']
		];

		foreach ($joins as $col => [$table, $targetCol]) {
			if (!array_key_exists($col, $row)) {
				if ($isNew && $col === 'stores') {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_to_store` SET `product_id` = '" . (int)$productId . "', `store_id` = '0'");
				}

				continue;
			}

			$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "` WHERE `product_id` = '" . (int)$productId . "'");
			$ids = $this->parseIdList((string)$row[$col], $col === 'stores');

			if ($isNew && $col === 'stores' && !$ids) {
				$ids = [0];
			}

			foreach ($ids as $id) {
				$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . $table . "` SET `product_id` = '" . (int)$productId . "', `" . $targetCol . "` = '" . (int)$id . "'");
			}
		}
	}

	private function syncDescriptions(array $touchedIds, array $rows, array $refToProductId): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			if (!$items) {
				continue;
			}

			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_description` WHERE `product_id` = '" . (int)$pid . "'");

			foreach ($items as $r) {
				$this->db->query("REPLACE INTO `" . DB_PREFIX . "product_description` SET `product_id` = '" . (int)$pid . "', `language_id` = '" . (int)$r['language_id'] . "', `name` = '" . $this->db->escape($this->encode((string)($r['name'] ?? ''))) . "', `description` = '" . $this->db->escape($this->encode((string)($r['description'] ?? ''))) . "', `meta_title` = '" . $this->db->escape($this->encode((string)($r['meta_title'] ?? ''))) . "', `meta_description` = '" . $this->db->escape($this->encode((string)($r['meta_description'] ?? ''))) . "', `meta_keyword` = '" . $this->db->escape($this->encode((string)($r['meta_keyword'] ?? ''))) . "', `tag` = '" . $this->db->escape($this->encode((string)($r['tag'] ?? ''))) . "'");
			}
		}
	}

	private function syncAttributes(array $touchedIds, array $rows, array $refToProductId): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_attribute` WHERE `product_id` = '" . (int)$pid . "'");

			foreach ($items as $r) {
				$attrId = (int)($r['attribute_id'] ?? 0);
				$langId = (int)($r['language_id'] ?? 0);

				if ($attrId > 0 && $langId > 0) {
					$this->db->query("REPLACE INTO `" . DB_PREFIX . "product_attribute` SET `product_id` = '" . (int)$pid . "', `attribute_id` = '" . $attrId . "', `language_id` = '" . $langId . "', `text` = '" . $this->db->escape($this->encode((string)($r['text'] ?? ''))) . "'");
				}
			}
		}
	}

	private function syncOptions(array $touchedIds, array $rows, array $refToProductId): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_option` WHERE `product_id` = '" . (int)$pid . "'");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_option_value` WHERE `product_id` = '" . (int)$pid . "'");

			$poMap = [];

			foreach ($items as $r) {
				$optionId = (int)($r['option_id'] ?? 0);

				if ($optionId <= 0) {
					continue;
				}

				if (!isset($poMap[$optionId])) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_option` SET `product_id` = '" . (int)$pid . "', `option_id` = '" . $optionId . "', `value` = '" . $this->db->escape($this->encode((string)($r['value'] ?? ''))) . "', `required` = '" . (int)($r['required'] ?? 0) . "'");
					$poMap[$optionId] = (int)$this->db->getLastId();
				}

				$optionValueId = (int)($r['option_value_id'] ?? 0);

				if ($optionValueId > 0) {
					$pricePrefix = ($r['price_prefix'] ?? '+') === '-' ? '-' : '+';
					$pointsPrefix = ($r['points_prefix'] ?? '+') === '-' ? '-' : '+';
					$weightPrefix = ($r['weight_prefix'] ?? '+') === '-' ? '-' : '+';

					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_option_value` SET `product_option_id` = '" . $poMap[$optionId] . "', `product_id` = '" . (int)$pid . "', `option_id` = '" . $optionId . "', `option_value_id` = '" . $optionValueId . "', `quantity` = '" . (int)($r['quantity'] ?? 0) . "', `subtract` = '" . (int)($r['subtract'] ?? 0) . "', `price` = '" . (float)($r['price'] ?? 0) . "', `price_prefix` = '" . $this->db->escape($pricePrefix) . "', `points` = '" . (int)($r['points'] ?? 0) . "', `points_prefix` = '" . $this->db->escape($pointsPrefix) . "', `weight` = '" . (float)($r['weight'] ?? 0) . "', `weight_prefix` = '" . $this->db->escape($weightPrefix) . "'");
				}
			}
		}
	}

	private function syncDiscounts(array $touchedIds, array $rows, array $refToProductId, int $specialFlag): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` = '" . (int)$pid . "' AND `special` = '" . (int)$specialFlag . "'");

			foreach ($items as $r) {
				$type = strtoupper(trim((string)($r['type'] ?? 'F')));

				if (!in_array($type, ['F', 'S', 'P'], true)) {
					$type = 'F';
				}

				$qty = $specialFlag === 1 ? 1 : max(1, (int)($r['quantity'] ?? 1));
				$dateStart = \Opencart\System\Library\Extension\Excelport\Xlsx::normalizeDate((string)($r['date_start'] ?? ''));
				$dateEnd = \Opencart\System\Library\Extension\Excelport\Xlsx::normalizeDate((string)($r['date_end'] ?? ''));

				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_discount` SET `product_id` = '" . (int)$pid . "', `customer_group_id` = '" . (int)($r['customer_group_id'] ?? 1) . "', `quantity` = '" . $qty . "', `priority` = '" . (int)($r['priority'] ?? 1) . "', `price` = '" . (float)($r['price'] ?? 0) . "', `type` = '" . $this->db->escape($type) . "', `special` = '" . (int)$specialFlag . "', `date_start` = '" . $this->db->escape($dateStart) . "', `date_end` = '" . $this->db->escape($dateEnd) . "'");
			}
		}
	}

	private function syncImages(array $touchedIds, array $rows, array $refToProductId): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_image` WHERE `product_id` = '" . (int)$pid . "'");

			foreach ($items as $r) {
				$image = trim((string)($r['image'] ?? ''));

				if ($image !== '') {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_image` SET `product_id` = '" . (int)$pid . "', `image` = '" . $this->db->escape($image) . "', `sort_order` = '" . (int)($r['sort_order'] ?? 0) . "'");
				}
			}
		}
	}

	private function syncRewards(array $touchedIds, array $rows, array $refToProductId): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_reward` WHERE `product_id` = '" . (int)$pid . "'");

			foreach ($items as $r) {
				$points = (int)($r['points'] ?? 0);

				if ($points > 0) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_reward` SET `product_id` = '" . (int)$pid . "', `customer_group_id` = '" . (int)($r['customer_group_id'] ?? 1) . "', `points` = '" . $points . "'");
				}
			}
		}
	}

	private function syncSeoUrls(array $touchedIds, array $rows, array $refToProductId): void {
		$grouped = $this->groupByResolvedProduct($touchedIds, $rows, $refToProductId);

		foreach ($grouped as $pid => $items) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'product_id' AND `value` = '" . (int)$pid . "'");

			foreach ($items as $r) {
				$keyword = trim((string)($r['keyword'] ?? ''));

				if ($keyword !== '') {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET `store_id` = '" . (int)($r['store_id'] ?? 0) . "', `language_id` = '" . (int)($r['language_id'] ?? 1) . "', `key` = 'product_id', `value` = '" . (int)$pid . "', `keyword` = '" . $this->db->escape($keyword) . "', `sort_order` = '" . (int)($r['sort_order'] ?? 0) . "'");
				}
			}
		}
	}

	private function groupByResolvedProduct(array $touchedIds, array $rows, array $refToProductId): array {
		$grouped = [];

		foreach ($touchedIds as $pid) {
			$grouped[$pid] = [];
		}

		foreach ($rows as $row) {
			$ref = trim((string)($row['product_id'] ?? ''));

			if ($ref === '') {
				continue;
			}

			$pid = $refToProductId[$ref] ?? (ctype_digit($ref) ? (int)$ref : 0);

			if ($pid > 0 && isset($grouped[$pid])) {
				$grouped[$pid][] = $row;
			}
		}

		return $grouped;
	}

	private function parseIdList(string $raw, bool $allowZero): array {
		$ids = [];

		foreach (explode(',', $raw) as $part) {
			$part = trim($part);

			if ($part === '' || !is_numeric($part)) {
				continue;
			}

			$id = (int)$part;

			if ($id > 0 || ($allowZero && $id === 0)) {
				$ids[$id] = $id;
			}
		}

		return array_values($ids);
	}

	private function decode(string $value): string {
		return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
	}

	private function encode(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
	}
}
