<?php
namespace Opencart\Admin\Model\Extension\Aifinder\Module;
/**
 * Admin Model for AIFinder: schema setup & quiz conversion analytics.
 */
class Aifinder extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aifinder_log` (
			`log_id` int(11) NOT NULL AUTO_INCREMENT,
			`use_case` varchar(32) NOT NULL,
			`budget_tier` varchar(32) NOT NULL,
			`priority_mode` varchar(32) NOT NULL,
			`top_product_id` int(11) NOT NULL DEFAULT '0',
			`top_product_name` varchar(255) NOT NULL DEFAULT '',
			`top_score` int(11) NOT NULL DEFAULT '0',
			`added_to_cart` tinyint(1) NOT NULL DEFAULT '0',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`log_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getSummary(): array {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aifinder_log`")->row['c'] ?? 0);
		$carts = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aifinder_log` WHERE `added_to_cart` = '1'")->row['c'] ?? 0);
		$topUc = $this->db->query("SELECT `use_case`, COUNT(*) AS c FROM `" . DB_PREFIX . "aifinder_log` GROUP BY `use_case` ORDER BY c DESC LIMIT 1")->row;
		return [
			'total'    => $total,
			'carts'    => $carts,
			'top_case' => $topUc ? (string)$topUc['use_case'] : 'N/A'
		];
	}

	public function getLogs(int $limit = 20): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aifinder_log` ORDER BY `log_id` DESC LIMIT " . max(1, $limit))->rows;
	}
}
