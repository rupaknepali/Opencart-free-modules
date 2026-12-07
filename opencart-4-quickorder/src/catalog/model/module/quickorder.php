<?php
namespace Opencart\Catalog\Model\Extension\Quickorder\Module;
/**
 * Quick Order Form: find products by an exact code.
 */
class Quickorder extends \Opencart\System\Engine\Model {
	/**
	 * Enabled products whose model or product code (SKU, EAN, UPC, MPN in OpenCart 4.1) is exactly $code.
	 */
	public function findByCode(string $code, array $fields): array {
		// Codes are saved HTML-encoded, so A&B is stored as A&amp;B.
		$values = array_unique([$code, htmlspecialchars($code, ENT_COMPAT, 'UTF-8')]);
		$in = implode(',', array_map(fn($value) => "'" . $this->db->escape($value) . "'", $values));

		$where = [];

		if (in_array('MODEL', $fields)) {
			$where[] = "p.`model` IN (" . $in . ")";
		}

		$codes = array_diff($fields, ['MODEL']);

		if ($codes) {
			$where[] = "p.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE `code` IN ('" . implode("','", array_map([$this->db, 'escape'], $codes)) . "') AND `value` IN (" . $in . "))";
		}

		if (!$where) {
			return [];
		}

		$query = $this->db->query("SELECT p.`product_id` FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.`product_id` = p.`product_id`)
			WHERE (" . implode(' OR ', $where) . ") AND p.`status` = '1' AND p.`date_available` <= NOW() AND p2s.`store_id` = '" . (int)$this->config->get('config_store_id') . "'
			ORDER BY p.`product_id` LIMIT 5");

		return array_column($query->rows, 'product_id');
	}
}
