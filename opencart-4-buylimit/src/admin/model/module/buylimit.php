<?php
namespace Opencart\Admin\Model\Extension\Buylimit\Module;
/**
 * Purchase Limit per Customer: the per-product rules.
 */
class Buylimit extends \Opencart\System\Engine\Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "buylimit_rule` (
			`rule_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`quantity` int(11) NOT NULL,
			`days` int(11) NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`rule_id`),
			UNIQUE KEY `product_id` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "buylimit_rule`");
	}

	/**
	 * One rule per product: saving a product again replaces its rule.
	 */
	public function addRule(int $product_id, int $quantity, int $days): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "buylimit_rule` SET `product_id` = '" . (int)$product_id . "', `quantity` = '" . (int)$quantity . "', `days` = '" . (int)$days . "', `date_added` = NOW() ON DUPLICATE KEY UPDATE `quantity` = '" . (int)$quantity . "', `days` = '" . (int)$days . "'");
	}

	public function deleteRule(int $rule_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "buylimit_rule` WHERE `rule_id` = '" . (int)$rule_id . "'");
	}

	public function getRules(): array {
		return $this->db->query("SELECT `r`.*, `pd`.`name` FROM `" . DB_PREFIX . "buylimit_rule` `r` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`r`.`product_id` = `pd`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') ORDER BY `pd`.`name` ASC")->rows;
	}

	/**
	 * Units ordered in each rule's window, to show how much the limit is used.
	 */
	public function getOrdered(int $product_id, int $days, array $ignore): array {
		$sql = "SELECT COALESCE(SUM(`op`.`quantity`), 0) AS `units`, COUNT(DISTINCT IF(`o`.`customer_id` > 0, CONCAT('c', `o`.`customer_id`), LOWER(`o`.`email`))) AS `customers` FROM `" . DB_PREFIX . "order_product` `op` LEFT JOIN `" . DB_PREFIX . "order` `o` ON (`op`.`order_id` = `o`.`order_id`) WHERE `op`.`product_id` = '" . (int)$product_id . "' AND `o`.`order_status_id` > '0' AND `o`.`date_added` > DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY)";

		if ($ignore) {
			$sql .= " AND `o`.`order_status_id` NOT IN (" . implode(',', array_map('intval', $ignore)) . ")";
		}

		return $this->db->query($sql)->row;
	}
}
