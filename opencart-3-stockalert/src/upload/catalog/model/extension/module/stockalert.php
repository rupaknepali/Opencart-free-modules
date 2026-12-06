<?php
/**
 * Low Stock Alerts for OpenCart 3.0.x: finds products and option values at or below the threshold and remembers which ones
 * were already reported.
 */
class ModelExtensionModuleStockalert extends Model {
	/**
	 * Products (and option values) with stock tracking on whose quantity is at or below $threshold.
	 * Keys are 'p<product_id>' for products and 'o<product_option_value_id>' for option values.
	 */
	public function getLowStock($threshold, $product_ids = array(), $options = true) {
		$language_id = (int)$this->config->get('config_language_id');

		$threshold = (int)$threshold;

		$filter = $product_ids ? " AND p.`product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ")" : '';

		$items = array();

		$query = $this->db->query("SELECT p.`product_id`, p.`model`, p.`quantity`, pd.`name` FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = p.`product_id` AND pd.`language_id` = '" . $language_id . "') WHERE p.`status` = '1' AND p.`subtract` = '1' AND p.`quantity` <= '" . $threshold . "'" . $filter);

		foreach ($query->rows as $row) {
			$items['p' . $row['product_id']] = array(
				'product_id'              => (int)$row['product_id'],
				'product_option_value_id' => 0,
				'name'                    => $row['name'],
				'model'                   => $row['model'],
				'option'                  => '',
				'quantity'                => (int)$row['quantity']
			);
		}

		if ($options) {
			$query = $this->db->query("SELECT pov.`product_option_value_id`, pov.`product_id`, pov.`quantity`, p.`model`, pd.`name`, od.`name` AS option_name, ovd.`name` AS value_name FROM `" . DB_PREFIX . "product_option_value` pov LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = pov.`product_id`) LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = pov.`product_id` AND pd.`language_id` = '" . $language_id . "') LEFT JOIN `" . DB_PREFIX . "option_description` od ON (od.`option_id` = pov.`option_id` AND od.`language_id` = '" . $language_id . "') LEFT JOIN `" . DB_PREFIX . "option_value_description` ovd ON (ovd.`option_value_id` = pov.`option_value_id` AND ovd.`language_id` = '" . $language_id . "') WHERE p.`status` = '1' AND pov.`subtract` = '1' AND pov.`quantity` <= '" . $threshold . "'" . $filter);

			foreach ($query->rows as $row) {
				$items['o' . $row['product_option_value_id']] = array(
					'product_id'              => (int)$row['product_id'],
					'product_option_value_id' => (int)$row['product_option_value_id'],
					'name'                    => $row['name'],
					'model'                   => $row['model'],
					'option'                  => $row['option_name'] . ': ' . $row['value_name'],
					'quantity'                => (int)$row['quantity']
				);
			}
		}

		// Lowest stock first
		uasort($items, function($a, $b) {
			return array($a['quantity'], $a['name'], $a['option']) <=> array($b['quantity'], $b['name'], $b['option']);
		});

		return $items;
	}

	/**
	 * Keys of the items an alert was already sent for.
	 */
	public function getAlerted() {
		$keys = array();

		$query = $this->db->query("SELECT `product_id`, `product_option_value_id` FROM `" . DB_PREFIX . "stockalert`");

		foreach ($query->rows as $row) {
			$keys[$row['product_option_value_id'] ? 'o' . $row['product_option_value_id'] : 'p' . $row['product_id']] = true;
		}

		return $keys;
	}

	public function addAlerted($items) {
		foreach ($items as $item) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "stockalert` SET `product_id` = '" . (int)$item['product_id'] . "', `product_option_value_id` = '" . (int)$item['product_option_value_id'] . "', `quantity` = '" . (int)$item['quantity'] . "', `date_added` = NOW() ON DUPLICATE KEY UPDATE `quantity` = VALUES(`quantity`)");
		}
	}

	/**
	 * Forget items that were restocked above the threshold (or deleted), so they alert again next time.
	 */
	public function clearRestocked($threshold) {
		$threshold = (int)$threshold;

		$this->db->query("DELETE s FROM `" . DB_PREFIX . "stockalert` s LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = s.`product_id`) WHERE s.`product_option_value_id` = '0' AND (p.`product_id` IS NULL OR p.`quantity` > '" . $threshold . "')");
		$this->db->query("DELETE s FROM `" . DB_PREFIX . "stockalert` s LEFT JOIN `" . DB_PREFIX . "product_option_value` pov ON (pov.`product_option_value_id` = s.`product_option_value_id`) WHERE s.`product_option_value_id` > '0' AND (pov.`product_option_value_id` IS NULL OR pov.`quantity` > '" . $threshold . "')");
	}
}
