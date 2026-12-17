<?php
namespace Opencart\Admin\Model\Extension\Saveforlater\Module;
/**
 * Admin DB model for SaveForLater shelf table & saved item analytics.
 */
class Saveforlater extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "saveforlater_item` (
			`saved_id` int(11) NOT NULL AUTO_INCREMENT,
			`customer_id` int(11) NOT NULL DEFAULT '0',
			`session_id` varchar(64) NOT NULL DEFAULT '',
			`store_id` int(11) NOT NULL DEFAULT '0',
			`product_id` int(11) NOT NULL,
			`quantity` int(11) NOT NULL DEFAULT '1',
			`option_json` text NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`saved_id`),
			KEY `cust_sess` (`customer_id`, `session_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getSummary(): array {
		$row = $this->db->query("SELECT COUNT(*) AS total_items, COUNT(DISTINCT `product_id`) AS unique_products FROM `" . DB_PREFIX . "saveforlater_item`")->row;
		return [
			'total_items'     => (int)($row['total_items'] ?? 0),
			'unique_products' => (int)($row['unique_products'] ?? 0)
		];
	}

	public function getItems(int $limit = 100): array {
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT s.*, pd.name AS product_name, c.email AS customer_email
			FROM `" . DB_PREFIX . "saveforlater_item` s
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = s.product_id AND pd.language_id = '" . $langId . "')
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.customer_id = s.customer_id)
			ORDER BY s.saved_id DESC LIMIT " . max(1, $limit))->rows;
	}

	public function deleteItem(int $savedId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "'");
	}
}
