<?php
namespace Opencart\Admin\Model\Extension\Signupcoupons\Module;
/**
 * SignUpCoupons: log table creation and issued coupon queries.
 */
class Signupcoupons extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "signupcoupons_log` (
			`log_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`customer_id` INT(11) NOT NULL,
			`coupon_id` INT(11) NOT NULL,
			`code` VARCHAR(32) NOT NULL,
			`email` VARCHAR(128) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			`date_end` DATE NOT NULL,
			PRIMARY KEY (`log_id`),
			KEY `store_id` (`store_id`),
			KEY `customer_id` (`customer_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function getLogs(int $store_id): array {
		return $this->db->query("SELECT l.*, CONCAT(c.`firstname`, ' ', c.`lastname`) AS `customer_name`, (SELECT COUNT(*) FROM `" . DB_PREFIX . "coupon_history` ch WHERE ch.`coupon_id` = l.`coupon_id`) AS `used_count` FROM `" . DB_PREFIX . "signupcoupons_log` l LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = l.`customer_id`) WHERE l.`store_id` = '" . $store_id . "' ORDER BY l.`log_id` DESC LIMIT 100")->rows;
	}
}
