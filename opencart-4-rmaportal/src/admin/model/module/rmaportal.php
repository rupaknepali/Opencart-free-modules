<?php
namespace Opencart\Admin\Model\Extension\Rmaportal\Module;

class Rmaportal extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "rmaportal_request` (
			`rma_id` INT(11) NOT NULL AUTO_INCREMENT,
			`rma_code` VARCHAR(32) NOT NULL,
			`order_id` INT(11) NOT NULL,
			`customer_id` INT(11) NOT NULL,
			`customer_name` VARCHAR(128) NOT NULL,
			`email` VARCHAR(128) NOT NULL,
			`product_name` VARCHAR(255) NOT NULL,
			`quantity` INT(11) NOT NULL DEFAULT 1,
			`reason` VARCHAR(128) NOT NULL,
			`condition_type` VARCHAR(32) NOT NULL DEFAULT 'Unopened',
			`resolution` VARCHAR(64) NOT NULL DEFAULT 'Refund',
			`photo` VARCHAR(255) NOT NULL DEFAULT '',
			`customer_note` TEXT NOT NULL,
			`admin_note` TEXT NOT NULL,
			`status` VARCHAR(48) NOT NULL DEFAULT 'Pending Review',
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`rma_id`),
			KEY `customer_id` (`customer_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getRequests(): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "rmaportal_request` ORDER BY `rma_id` DESC LIMIT 100")->rows;
	}

	public function updateRequest(int $rma_id, string $status, string $admin_note): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "rmaportal_request` SET `status` = '" . $this->db->escape($status) . "', `admin_note` = '" . $this->db->escape($admin_note) . "', `date_modified` = NOW() WHERE `rma_id` = '" . $rma_id . "'");
	}
}
