<?php
class ModelExtensionModuleCsvReviewImport extends Model {
	public function importReviews($file) {
		$handle = fopen($file, 'r');

		if (!$handle) {
			throw new Exception('Unable to open uploaded CSV file.');
		}

		$header = fgetcsv($handle);

		if (!$header || !is_array($header)) {
			fclose($handle);
			throw new Exception('The uploaded CSV file is empty or invalid.');
		}

		$normalized = array();
		foreach ($header as $idx => $col) {
			$col = preg_replace('/^\xEF\xBB\xBF/', '', (string)$col);
			$normalized[$idx] = strtolower(trim($col));
		}

		$required_columns = array('product_model', 'author', 'text', 'rating');
		$column_indexes = array();

		foreach ($required_columns as $required) {
			$index = array_search($required, $normalized, true);
			if ($index === false) {
				fclose($handle);
				throw new Exception('Missing required CSV column: ' . $required);
			}
			$column_indexes[$required] = $index;
		}

		$date_index = array_search('date_added', $normalized, true);
		$status_index = array_search('status', $normalized, true);

		$imported = 0;
		$skipped = 0;
		$warnings = array();
		$row_num = 1;
		$model_cache = array();

		while (($row = fgetcsv($handle)) !== false) {
			$row_num++;

			if (!$row || (count($row) === 1 && trim((string)$row[0]) === '')) {
				continue;
			}

			$product_model = isset($row[$column_indexes['product_model']]) ? trim((string)$row[$column_indexes['product_model']]) : '';
			$author = isset($row[$column_indexes['author']]) ? trim((string)$row[$column_indexes['author']]) : '';
			$text = isset($row[$column_indexes['text']]) ? trim((string)$row[$column_indexes['text']]) : '';
			$rating = isset($row[$column_indexes['rating']]) ? (int)$row[$column_indexes['rating']] : 0;

			if ($product_model === '' || $author === '' || $text === '') {
				$skipped++;
				if (count($warnings) < 20) {
					$warnings[] = 'Row ' . $row_num . ': skipped (empty product_model, author, or text).';
				}
				continue;
			}

			if ($rating < 1 || $rating > 5) {
				$skipped++;
				if (count($warnings) < 20) {
					$warnings[] = 'Row ' . $row_num . ': skipped (rating must be between 1 and 5).';
				}
				continue;
			}

			$cache_key = strtolower($product_model);
			if (!array_key_exists($cache_key, $model_cache)) {
				$query = $this->db->query(
					"SELECT product_id FROM " . DB_PREFIX . "product WHERE model = '" . $this->db->escape($product_model) . "' LIMIT 1"
				);
				$model_cache[$cache_key] = $query->num_rows ? (int)$query->row['product_id'] : 0;
			}

			$product_id = $model_cache[$cache_key];
			if ($product_id <= 0) {
				$skipped++;
				if (count($warnings) < 20) {
					$warnings[] = 'Row ' . $row_num . ': skipped (no product matched model "' . $product_model . '").';
				}
				continue;
			}

			$raw_date = ($date_index !== false && isset($row[$date_index])) ? trim((string)$row[$date_index]) : '';
			$timestamp = $raw_date !== '' ? strtotime($raw_date) : false;
			$date_added = $timestamp !== false ? date('Y-m-d H:i:s', $timestamp) : date('Y-m-d H:i:s');

			$status = ($status_index !== false && isset($row[$status_index]) && trim((string)$row[$status_index]) !== '')
				? ((int)$row[$status_index] ? 1 : 0)
				: 1;

			$this->db->query(
				"INSERT INTO " . DB_PREFIX . "review SET "
				. "product_id = '" . (int)$product_id . "', "
				. "customer_id = '0', "
				. "author = '" . $this->db->escape($author) . "', "
				. "text = '" . $this->db->escape($text) . "', "
				. "rating = '" . (int)$rating . "', "
				. "status = '" . (int)$status . "', "
				. "date_added = '" . $this->db->escape($date_added) . "', "
				. "date_modified = NOW()"
			);

			$imported++;
		}

		fclose($handle);

		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
			'warnings' => $warnings
		);
	}
}
