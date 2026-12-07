<?php
/**
 * Quick Order Form for OpenCart 3: find products by an exact code.
 */
class ModelExtensionModuleQuickorder extends Model {
	/**
	 * Enabled products whose model, SKU, EAN, UPC or MPN (the fields chosen in the settings) is exactly $code.
	 */
	public function findByCode(string $code, array $fields): array {
		// Codes are saved HTML-encoded, so A&B is stored as A&amp;B.
		$db = $this->db;

		$in = implode(',', array_map(function ($value) use ($db) {
			return "'" . $db->escape($value) . "'";
		}, array_unique(array($code, htmlspecialchars($code, ENT_COMPAT, 'UTF-8')))));

		$where = array();

		foreach (array_intersect(array('MODEL', 'SKU', 'EAN', 'UPC', 'MPN'), $fields) as $field) {
			$where[] = "p.`" . strtolower($field) . "` IN (" . $in . ")";
		}

		if (!$where) {
			return array();
		}

		$query = $this->db->query("SELECT p.`product_id` FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.`product_id` = p.`product_id`)
			WHERE (" . implode(' OR ', $where) . ") AND p.`status` = '1' AND p.`date_available` <= NOW() AND p2s.`store_id` = '" . (int)$this->config->get('config_store_id') . "'
			ORDER BY p.`product_id` LIMIT 5");

		return array_column($query->rows, 'product_id');
	}
}
