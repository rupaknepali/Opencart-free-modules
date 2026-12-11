<?php
/**
 * Per-Product Shipping for OpenCart 3: the shipping cost of each product. A product without a row uses the default cost.
 */
class ModelExtensionShippingProductship extends Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "productship` (
			`product_id` INT(11) NOT NULL,
			`cost` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
			`additional` DECIMAL(15,4) DEFAULT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
	}

	public function getCost(int $product_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "productship` WHERE `product_id` = '" . (int)$product_id . "'")->row;
	}

	/**
	 * $cost null removes the product's own cost, so it uses the default again. $additional null means
	 * every unit costs $cost.
	 */
	public function setCost(int $product_id, $cost, $additional): void {
		if ($cost === null) {
			$this->deleteCost($product_id);
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "productship` SET `product_id` = '" . (int)$product_id . "', `cost` = '" . (float)$cost . "', `additional` = " . ($additional === null ? "NULL" : "'" . (float)$additional . "'") . " ON DUPLICATE KEY UPDATE `cost` = VALUES(`cost`), `additional` = VALUES(`additional`)");
		}
	}

	public function deleteCost(int $product_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productship` WHERE `product_id` = '" . (int)$product_id . "'");
	}

	public function copyCost(int $from, int $to): void {
		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "productship` (`product_id`, `cost`, `additional`) SELECT '" . (int)$to . "', `cost`, `additional` FROM `" . DB_PREFIX . "productship` WHERE `product_id` = '" . (int)$from . "'");
	}

	public function getMaxProductId(): int {
		return (int)$this->db->query("SELECT MAX(`product_id`) AS `id` FROM `" . DB_PREFIX . "product`")->row['id'];
	}

	public function getProductIdsAbove(int $product_id): array {
		return array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` > '" . (int)$product_id . "'")->rows, 'product_id');
	}

	/**
	 * Products with their own cost, for the overview on the settings page.
	 */
	public function getProducts(int $limit = 200): array {
		return $this->db->query("SELECT ps.*, pd.`name`, p.`model`, p.`shipping` FROM `" . DB_PREFIX . "productship` ps LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = ps.`product_id`) LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = ps.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE p.`product_id` IS NOT NULL ORDER BY pd.`name` ASC LIMIT " . (int)$limit)->rows;
	}

	public function getTotalProducts(): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "productship` ps INNER JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = ps.`product_id`)")->row['total'];
	}
}
