<?php
namespace Opencart\Admin\Model\Extension\Productaddons\Total;
/**
 * Admin DB model for ProductAddons rules and order records.
 */
class Productaddons extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "productaddons_addon` (
			`addon_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL DEFAULT '0',
			`title` varchar(128) NOT NULL,
			`type` varchar(24) NOT NULL DEFAULT 'checkbox',
			`options_text` text NOT NULL,
			`fee_mode` varchar(24) NOT NULL DEFAULT 'flat',
			`fee_amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`depends_on_id` int(11) NOT NULL DEFAULT '0',
			`sort_order` int(11) NOT NULL DEFAULT '0',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`addon_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "productaddons_order` (
			`order_addon_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`product_id` int(11) NOT NULL,
			`title` varchar(128) NOT NULL,
			`entered_value` text NOT NULL,
			`fee_mode` varchar(24) NOT NULL DEFAULT 'flat',
			`calculated_fee` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`order_addon_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function seedDefaultsIfEmpty(): void {
		$this->ensureTables();
		$cnt = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "productaddons_addon`")->row['cnt'] ?? 0);
		if ($cnt === 0) {
			$parentId = $this->addAddon([
				'product_id'    => 0,
				'title'         => 'Add Custom Laser Engraving (+$12.00 flat setup)',
				'type'          => 'checkbox',
				'fee_mode'      => 'flat',
				'fee_amount'    => 12.00,
				'depends_on_id' => 0,
				'sort_order'    => 1
			]);
			$this->addAddon([
				'product_id'    => 0,
				'title'         => 'Engraving Text ($0.50 per character)',
				'type'          => 'text',
				'fee_mode'      => 'per_char',
				'fee_amount'    => 0.50,
				'depends_on_id' => $parentId,
				'sort_order'    => 2
			]);
		}
	}

	public function addAddon(array $d): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "productaddons_addon` SET
			`product_id` = '" . max(0, (int)($d['product_id'] ?? 0)) . "',
			`title` = '" . $this->db->escape(trim((string)($d['title'] ?? 'Custom Add-On'))) . "',
			`type` = '" . $this->db->escape((string)($d['type'] ?? 'checkbox')) . "',
			`options_text` = '" . $this->db->escape((string)($d['options_text'] ?? '')) . "',
			`fee_mode` = '" . $this->db->escape((string)($d['fee_mode'] ?? 'flat')) . "',
			`fee_amount` = '" . max(0, (float)($d['fee_amount'] ?? 0)) . "',
			`depends_on_id` = '" . max(0, (int)($d['depends_on_id'] ?? 0)) . "',
			`sort_order` = '" . (int)($d['sort_order'] ?? 0) . "',
			`status` = '1'");
		return $this->db->getLastId();
	}

	public function getAddons(): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT a.*, pd.name AS product_name, p2.title AS parent_title
			FROM `" . DB_PREFIX . "productaddons_addon` a
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = a.product_id AND pd.language_id = '" . $langId . "')
			LEFT JOIN `" . DB_PREFIX . "productaddons_addon` p2 ON (p2.addon_id = a.depends_on_id)
			ORDER BY a.sort_order ASC, a.addon_id ASC")->rows;
	}

	public function deleteAddon(int $addonId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productaddons_addon` WHERE `addon_id` = '" . $addonId . "'");
	}
}
