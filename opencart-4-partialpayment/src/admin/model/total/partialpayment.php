<?php
namespace Opencart\Admin\Model\Extension\Partialpayment\Total;

class Partialpayment extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "partialpayment_order` (
			`partial_id` INT(11) NOT NULL AUTO_INCREMENT,
			`order_id` INT(11) NOT NULL,
			`full_total` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`deposit_paid` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`balance_due` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`currency_code` VARCHAR(3) NOT NULL DEFAULT 'USD',
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`partial_id`),
			UNIQUE KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getLedger(): array {
		return $this->db->query("SELECT p.*, o.`firstname`, o.`lastname`, o.`email` FROM `" . DB_PREFIX . "partialpayment_order` p LEFT JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = p.`order_id`) ORDER BY p.`partial_id` DESC LIMIT 50")->rows;
	}

	public function getByOrder(int $order_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "partialpayment_order` WHERE `order_id` = '" . $order_id . "'")->row;
	}

	public function markPaid(int $partial_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "partialpayment_order` SET `status` = 'paid', `balance_due` = 0 WHERE `partial_id` = '" . $partial_id . "'");
	}
}
