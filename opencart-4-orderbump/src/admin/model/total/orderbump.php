<?php
namespace Opencart\Admin\Model\Extension\Orderbump\Total;

class Orderbump extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "orderbump_offer` (
			`offer_id` INT(11) NOT NULL AUTO_INCREMENT,
			`product_id` INT(11) NOT NULL,
			`title` VARCHAR(160) NOT NULL,
			`badge_text` VARCHAR(64) NOT NULL DEFAULT 'One-Time Add-On',
			`pitch` TEXT NOT NULL,
			`discount_type` CHAR(1) NOT NULL DEFAULT 'P',
			`discount_val` DECIMAL(15,4) NOT NULL DEFAULT 15.0000,
			`min_subtotal` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`impressions` INT(11) NOT NULL DEFAULT 0,
			`adds` INT(11) NOT NULL DEFAULT 0,
			`orders_count` INT(11) NOT NULL DEFAULT 0,
			`sort_order` INT(11) NOT NULL DEFAULT 0,
			`status` TINYINT(1) NOT NULL DEFAULT 1,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`offer_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getOffers(): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderbump_offer` ORDER BY `sort_order` ASC, `offer_id` DESC")->rows;
	}

	public function addOffer(array $d): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "orderbump_offer` SET
			`product_id` = '" . (int)$d['product_id'] . "',
			`title` = '" . $this->db->escape($d['title']) . "',
			`badge_text` = '" . $this->db->escape($d['badge_text']) . "',
			`pitch` = '" . $this->db->escape($d['pitch']) . "',
			`discount_type` = '" . $this->db->escape($d['discount_type']) . "',
			`discount_val` = '" . (float)$d['discount_val'] . "',
			`min_subtotal` = '" . (float)$d['min_subtotal'] . "',
			`sort_order` = '" . (int)$d['sort_order'] . "',
			`status` = 1,
			`date_added` = NOW()");
	}

	public function deleteOffer(int $offer_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "orderbump_offer` WHERE `offer_id` = '" . $offer_id . "'");
	}

	public function toggleOffer(int $offer_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "orderbump_offer` SET `status` = 1 - `status` WHERE `offer_id` = '" . $offer_id . "'");
	}
}
