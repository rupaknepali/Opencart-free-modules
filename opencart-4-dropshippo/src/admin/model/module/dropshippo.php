<?php
namespace Opencart\Admin\Model\Extension\Dropshippo\Module;
/**
 * Admin DB model for DropshipPO suppliers, product-cost mapping, and generated POs.
 */
class Dropshippo extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dropshippo_supplier` (
			`supplier_id` int(11) NOT NULL AUTO_INCREMENT,
			`name` varchar(128) NOT NULL,
			`email` varchar(128) NOT NULL,
			`lead_days` int(11) NOT NULL DEFAULT '2',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`supplier_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dropshippo_product` (
			`product_id` int(11) NOT NULL,
			`supplier_id` int(11) NOT NULL,
			`supplier_sku` varchar(64) NOT NULL DEFAULT '',
			`cost` decimal(15,4) NOT NULL DEFAULT '0.0000',
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dropshippo_po` (
			`po_id` int(11) NOT NULL AUTO_INCREMENT,
			`po_number` varchar(64) NOT NULL,
			`order_id` int(11) NOT NULL,
			`supplier_id` int(11) NOT NULL,
			`items_json` text NOT NULL,
			`total_cost` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`status` varchar(32) NOT NULL DEFAULT 'Pending',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`po_id`),
			UNIQUE KEY `ord_sup` (`order_id`, `supplier_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function seedDefaultSupplierIfEmpty(): void {
		$this->ensureTables();
		$cnt = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "dropshippo_supplier`")->row['cnt'] ?? 0);
		if ($cnt === 0) {
			$this->addSupplier('Apex Wholesale Supply', 'supplier@example.com', 2);
		}
	}

	public function addSupplier(string $name, string $email, int $leadDays): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "dropshippo_supplier` SET `name` = '" . $this->db->escape($name) . "', `email` = '" . $this->db->escape($email) . "', `lead_days` = '" . max(0, $leadDays) . "', `status` = '1'");
	}

	public function mapProduct(int $productId, int $supplierId, string $sku, float $cost): void {
		$this->db->query("REPLACE INTO `" . DB_PREFIX . "dropshippo_product` SET `product_id` = '" . $productId . "', `supplier_id` = '" . $supplierId . "', `supplier_sku` = '" . $this->db->escape($sku) . "', `cost` = '" . max(0, $cost) . "'");
	}

	public function getSuppliers(): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "dropshippo_supplier` ORDER BY `supplier_id` ASC")->rows;
	}

	public function getMappings(): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT dp.*, pd.name AS product_name, p.price AS sell_price, s.name AS supplier_name
			FROM `" . DB_PREFIX . "dropshippo_product` dp
			LEFT JOIN `" . DB_PREFIX . "product` p ON (p.product_id = dp.product_id)
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = dp.product_id AND pd.language_id = '" . $langId . "')
			LEFT JOIN `" . DB_PREFIX . "dropshippo_supplier` s ON (s.supplier_id = dp.supplier_id)
			ORDER BY dp.product_id DESC")->rows;
	}

	public function getPurchaseOrders(int $limit = 100): array {
		$this->ensureTables();
		return $this->db->query("SELECT po.*, s.name AS supplier_name, s.email AS supplier_email
			FROM `" . DB_PREFIX . "dropshippo_po` po
			LEFT JOIN `" . DB_PREFIX . "dropshippo_supplier` s ON (s.supplier_id = po.supplier_id)
			ORDER BY po.po_id DESC LIMIT " . max(1, $limit))->rows;
	}

	public function markSent(int $poId): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "dropshippo_po` SET `status` = 'Sent' WHERE `po_id` = '" . $poId . "'");
	}

	public function deleteMapping(int $productId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "dropshippo_product` WHERE `product_id` = '" . $productId . "'");
	}
}
