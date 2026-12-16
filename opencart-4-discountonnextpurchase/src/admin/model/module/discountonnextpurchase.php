<?php
namespace Opencart\Admin\Model\Extension\Discountonnextpurchase\Module;
/**
 * DiscountOnNextPurchase: tracking table creation and sent/used coupon queries.
 */
class Discountonnextpurchase extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "discountonnextpurchase_log` (
			`log_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`order_id` INT(11) NOT NULL,
			`customer_id` INT(11) NOT NULL DEFAULT '0',
			`customer_name` VARCHAR(128) NOT NULL DEFAULT '',
			`email` VARCHAR(128) NOT NULL DEFAULT '',
			`order_total` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
			`coupon_id` INT(11) NOT NULL,
			`code` VARCHAR(32) NOT NULL,
			`discount_text` VARCHAR(32) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			`date_end` DATE NOT NULL,
			PRIMARY KEY (`log_id`),
			UNIQUE KEY `order_id` (`order_id`),
			KEY `store_id` (`store_id`),
			KEY `email` (`email`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function getTrackingStats(int $store_id): array {
		$rows = $this->db->query("SELECT l.*,
			(SELECT COUNT(*) FROM `" . DB_PREFIX . "coupon_history` ch WHERE ch.`coupon_id` = l.`coupon_id`) AS `used_count`,
			(SELECT GROUP_CONCAT(ch.`order_id` ORDER BY ch.`coupon_history_id` DESC SEPARATOR ', ') FROM `" . DB_PREFIX . "coupon_history` ch WHERE ch.`coupon_id` = l.`coupon_id`) AS `used_orders`
			FROM `" . DB_PREFIX . "discountonnextpurchase_log` l
			WHERE l.`store_id` = '" . $store_id . "'
			ORDER BY l.`log_id` DESC LIMIT 200")->rows;

		$issued = count($rows);
		$redeemed = 0;
		foreach ($rows as $r) {
			if ((int)$r['used_count'] > 0) {
				$redeemed++;
			}
		}

		return [
			'summary' => [
				'issued'   => $issued,
				'redeemed' => $redeemed,
				'rate'     => $issued > 0 ? round(($redeemed / $issued) * 100, 1) : 0
			],
			'rows' => $rows
		];
	}
}
