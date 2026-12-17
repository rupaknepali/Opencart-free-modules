<?php
namespace Opencart\Admin\Model\Extension\Checkoutfields\Module;
/**
 * Admin DB model for CheckoutFields custom definitions & order submissions.
 */
class Checkoutfields extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "checkoutfields_field` (
			`field_id` int(11) NOT NULL AUTO_INCREMENT,
			`label` varchar(128) NOT NULL,
			`field_key` varchar(64) NOT NULL,
			`type` varchar(24) NOT NULL DEFAULT 'text',
			`options_text` text NOT NULL,
			`placeholder` varchar(255) NOT NULL DEFAULT '',
			`required` tinyint(1) NOT NULL DEFAULT '0',
			`sort_order` int(11) NOT NULL DEFAULT '0',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`field_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "checkoutfields_order` (
			`value_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`field_id` int(11) NOT NULL,
			`field_label` varchar(128) NOT NULL,
			`field_value` text NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`value_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function seedDefaultsIfEmpty(): void {
		$this->ensureTables();
		$cnt = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "checkoutfields_field`")->row['cnt'] ?? 0);
		if ($cnt === 0) {
			$this->addField(['label' => 'Purchase Order (PO) Number', 'type' => 'text', 'placeholder' => 'Optional company PO reference', 'required' => 0, 'sort_order' => 1]);
			$this->addField(['label' => 'Delivery Gate Code / Courier Notes', 'type' => 'textarea', 'placeholder' => 'Building access or dock instructions', 'required' => 0, 'sort_order' => 2]);
		}
	}

	public function addField(array $d): void {
		$label = trim((string)($d['label'] ?? 'Custom Field'));
		$key = trim(preg_replace('/[^a-z0-9_]+/', '_', strtolower($label)), '_');
		if ($key === '') $key = 'field_' . time();
		$this->db->query("INSERT INTO `" . DB_PREFIX . "checkoutfields_field` SET
			`label` = '" . $this->db->escape($label) . "',
			`field_key` = '" . $this->db->escape($key) . "',
			`type` = '" . $this->db->escape((string)($d['type'] ?? 'text')) . "',
			`options_text` = '" . $this->db->escape((string)($d['options_text'] ?? '')) . "',
			`placeholder` = '" . $this->db->escape((string)($d['placeholder'] ?? '')) . "',
			`required` = '" . (int)!empty($d['required']) . "',
			`sort_order` = '" . (int)($d['sort_order'] ?? 0) . "',
			`status` = '1'");
	}

	public function getFields(): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_field` ORDER BY `sort_order` ASC, `field_id` ASC")->rows;
	}

	public function deleteField(int $fieldId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "checkoutfields_field` WHERE `field_id` = '" . $fieldId . "'");
	}

	public function getRecentSubmissions(int $limit = 60): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_order` ORDER BY `value_id` DESC LIMIT " . max(1, $limit))->rows;
	}
}
