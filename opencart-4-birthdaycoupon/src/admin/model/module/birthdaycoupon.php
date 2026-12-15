<?php
namespace Opencart\Admin\Model\Extension\Birthdaycoupon\Module;
/**
 * Birthday Coupons: the sent log table and the lists for the settings page.
 */
class Birthdaycoupon extends \Opencart\System\Engine\Model {
	public function install(): void {
		// One row per customer and birthday year: the unique key is what stops a second coupon.
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "birthdaycoupon_log` (
			`log_id` int(11) NOT NULL AUTO_INCREMENT,
			`customer_id` int(11) NOT NULL,
			`year` smallint(4) NOT NULL,
			`birthday` date NOT NULL,
			`email` varchar(96) NOT NULL,
			`coupon_id` int(11) NOT NULL,
			`code` varchar(20) NOT NULL,
			`success` tinyint(1) NOT NULL,
			`error` varchar(255) NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`log_id`),
			UNIQUE KEY `customer_year` (`customer_id`, `year`),
			KEY `code` (`code`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		// The coupons stay in Marketing > Coupons, so order history keeps its coupon names.
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "birthdaycoupon_log`");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `code` = 'birthdaycoupon_run'");
	}

	public function getLogs(int $limit = 30): array {
		return $this->db->query("SELECT `l`.*, `c`.`firstname`, `c`.`lastname`, (SELECT COUNT(*) FROM `" . DB_PREFIX . "coupon_history` `ch` WHERE `ch`.`coupon_id` = `l`.`coupon_id` AND `l`.`coupon_id` > '0') AS `used` FROM `" . DB_PREFIX . "birthdaycoupon_log` `l` LEFT JOIN `" . DB_PREFIX . "customer` `c` ON (`l`.`customer_id` = `c`.`customer_id`) ORDER BY `l`.`log_id` DESC LIMIT " . (int)$limit)->rows;
	}

	public function getLog(int $log_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "birthdaycoupon_log` WHERE `log_id` = '" . (int)$log_id . "'")->row;
	}

	/**
	 * Removes a log row so the customer can get this year's coupon again, and switches off the old code.
	 */
	public function deleteLog(int $log_id): void {
		$log = $this->getLog($log_id);

		if ($log) {
			if ($log['coupon_id']) {
				$this->db->query("UPDATE `" . DB_PREFIX . "coupon` SET `status` = '0' WHERE `coupon_id` = '" . (int)$log['coupon_id'] . "'");
			}

			$this->db->query("DELETE FROM `" . DB_PREFIX . "birthdaycoupon_log` WHERE `log_id` = '" . (int)$log_id . "'");
		}
	}

	/**
	 * Customer custom fields of type date: one of them holds the birthday.
	 */
	public function getDateFields(): array {
		return $this->db->query("SELECT `cf`.`custom_field_id`, `cf`.`status`, `cfd`.`name` FROM `" . DB_PREFIX . "custom_field` `cf` LEFT JOIN `" . DB_PREFIX . "custom_field_description` `cfd` ON (`cf`.`custom_field_id` = `cfd`.`custom_field_id` AND `cfd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `cf`.`type` = 'date' AND `cf`.`location` = 'account' ORDER BY `cfd`.`name`")->rows;
	}

	public function getLastRun(): int {
		return (int)($this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'birthdaycoupon_run_last'")->row['value'] ?? 0);
	}

	public function setLastRun(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'birthdaycoupon_run'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'birthdaycoupon_run', `key` = 'birthdaycoupon_run_last', `value` = '" . time() . "', `serialized` = '0'");
	}
}
