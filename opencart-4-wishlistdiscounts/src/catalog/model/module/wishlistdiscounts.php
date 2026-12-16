<?php
namespace Opencart\Catalog\Model\Extension\Wishlistdiscounts\Module;
/**
 * WishlistDiscounts: archive persistence helpers.
 */
class Wishlistdiscounts extends \Opencart\System\Engine\Model {
	public function recordAdd(int $store_id, int $customer_id, int $product_id): void {
		$lang_id = (int)$this->config->get('config_language_id');
		$row = $this->db->query("SELECT `name` FROM `" . DB_PREFIX . "product_description` WHERE `product_id` = '" . $product_id . "' AND `language_id` = '" . $lang_id . "'")->row;
		$name = $row['name'] ?? ('#' . $product_id);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "wishlistdiscounts_archive` SET
			`store_id` = '" . $store_id . "',
			`customer_id` = '" . $customer_id . "',
			`product_id` = '" . $product_id . "',
			`product_name` = '" . $this->db->escape((string)$name) . "',
			`date_added` = NOW(),
			`archived_at` = NULL,
			`status` = 'active'
			ON DUPLICATE KEY UPDATE `product_name` = VALUES(`product_name`), `date_added` = NOW(), `archived_at` = NULL, `status` = 'active'");
	}

	public function recordArchive(int $store_id, int $customer_id, int $product_id = 0): void {
		$sql = "UPDATE `" . DB_PREFIX . "wishlistdiscounts_archive` SET `status` = 'archived', `archived_at` = NOW()
			WHERE `store_id` = '" . $store_id . "' AND `customer_id` = '" . $customer_id . "'";
		if ($product_id > 0) {
			$sql .= " AND `product_id` = '" . $product_id . "'";
		}
		$this->db->query($sql);
	}
}
