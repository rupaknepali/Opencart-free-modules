<?php
namespace Opencart\Admin\Model\Extension\Logincode\Module;
/**
 * Passwordless Login Code: the request table and the log on the settings page.
 */
class Logincode extends \Opencart\System\Engine\Model {
	public function install(): void {
		// `code` holds a password_hash() of the code, never the code itself.
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "logincode` (
			`request_id` int(11) NOT NULL AUTO_INCREMENT,
			`customer_id` int(11) NOT NULL,
			`email` varchar(96) NOT NULL,
			`code` varchar(255) NOT NULL,
			`ip` varchar(40) NOT NULL,
			`attempts` int(3) NOT NULL,
			`status` varchar(16) NOT NULL,
			`date_added` datetime NOT NULL,
			`date_expire` datetime NOT NULL,
			`date_used` datetime DEFAULT NULL,
			PRIMARY KEY (`request_id`),
			KEY `email` (`email`),
			KEY `ip` (`ip`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "logincode`");
	}

	public function getRequests(int $limit = 40): array {
		return $this->db->query("SELECT `l`.*, `c`.`firstname`, `c`.`lastname` FROM `" . DB_PREFIX . "logincode` `l` LEFT JOIN `" . DB_PREFIX . "customer` `c` ON (`l`.`customer_id` = `c`.`customer_id`) ORDER BY `l`.`request_id` DESC LIMIT " . (int)$limit)->rows;
	}

	public function getTotals(int $days = 30): array {
		$totals = ['sent' => 0, 'used' => 0, 'unknown' => 0, 'locked' => 0, 'failed' => 0];

		foreach ($this->db->query("SELECT `status`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "logincode` WHERE `date_added` > DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY) GROUP BY `status`")->rows as $row) {
			$totals[$row['status']] = (int)$row['total'];
		}

		return $totals;
	}
}
