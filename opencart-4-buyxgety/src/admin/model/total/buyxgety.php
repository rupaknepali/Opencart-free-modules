<?php
namespace Opencart\Admin\Model\Extension\Buyxgety\Total;

class Buyxgety extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "buyxgety_rule` (
			`rule_id` INT(11) NOT NULL AUTO_INCREMENT,
			`name` VARCHAR(128) NOT NULL,
			`mode` VARCHAR(16) NOT NULL DEFAULT 'bogo',
			`buy_qty` INT(11) NOT NULL DEFAULT 2,
			`get_qty` INT(11) NOT NULL DEFAULT 1,
			`discount_type` CHAR(1) NOT NULL DEFAULT 'P',
			`discount_val` DECIMAL(15,4) NOT NULL DEFAULT 100.0000,
			`product_ids` TEXT NOT NULL,
			`category_ids` TEXT NOT NULL,
			`customer_groups` VARCHAR(255) NOT NULL DEFAULT '',
			`date_start` VARCHAR(10) NOT NULL DEFAULT '',
			`date_end` VARCHAR(10) NOT NULL DEFAULT '',
			`sort_order` INT(11) NOT NULL DEFAULT 0,
			`status` TINYINT(1) NOT NULL DEFAULT 1,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`rule_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getRules(): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "buyxgety_rule` ORDER BY `sort_order` ASC, `rule_id` DESC")->rows;
	}

	public function addRule(array $d): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "buyxgety_rule` SET
			`name` = '" . $this->db->escape($d['name']) . "',
			`mode` = '" . $this->db->escape($d['mode']) . "',
			`buy_qty` = '" . (int)$d['buy_qty'] . "',
			`get_qty` = '" . (int)$d['get_qty'] . "',
			`discount_type` = '" . $this->db->escape($d['discount_type']) . "',
			`discount_val` = '" . (float)$d['discount_val'] . "',
			`product_ids` = '" . $this->db->escape($d['product_ids']) . "',
			`category_ids` = '" . $this->db->escape($d['category_ids']) . "',
			`customer_groups` = '" . $this->db->escape($d['customer_groups']) . "',
			`date_start` = '" . $this->db->escape($d['date_start']) . "',
			`date_end` = '" . $this->db->escape($d['date_end']) . "',
			`sort_order` = '" . (int)$d['sort_order'] . "',
			`status` = '" . (int)$d['status'] . "',
			`date_added` = NOW()");
	}

	public function deleteRule(int $rule_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "buyxgety_rule` WHERE `rule_id` = '" . $rule_id . "'");
	}

	public function toggleRule(int $rule_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "buyxgety_rule` SET `status` = 1 - `status` WHERE `rule_id` = '" . $rule_id . "'");
	}
}
