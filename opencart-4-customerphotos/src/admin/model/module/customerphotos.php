<?php
namespace Opencart\Admin\Model\Extension\Customerphotos\Module;
/**
 * CustomerPhotos: database schema, moderation, and product tag metadata.
 */
class Customerphotos extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "customerphotos` (
			`photo_id` INT(11) NOT NULL AUTO_INCREMENT,
			`product_id` INT(11) NOT NULL DEFAULT '0',
			`customer_id` INT(11) NOT NULL DEFAULT '0',
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`author_name` VARCHAR(128) NOT NULL DEFAULT '',
			`author_email` VARCHAR(128) NOT NULL DEFAULT '',
			`source_type` VARCHAR(24) NOT NULL DEFAULT 'upload',
			`image` VARCHAR(255) NOT NULL DEFAULT '',
			`external_url` VARCHAR(512) NOT NULL DEFAULT '',
			`caption` TEXT NOT NULL,
			`tags` VARCHAR(255) NOT NULL DEFAULT '',
			`status` TINYINT(1) NOT NULL DEFAULT '0',
			`layout_visible` TINYINT(1) NOT NULL DEFAULT '1',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`photo_id`),
			KEY `product_id` (`product_id`),
			KEY `store_id` (`store_id`),
			KEY `status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "customerphotos_product` (
			`product_id` INT(11) NOT NULL,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`custom_tags` VARCHAR(255) NOT NULL DEFAULT '',
			`use_short_tag` TINYINT(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`product_id`, `store_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function getPhotos(int $store_id, ?int $status = null): array {
		$language_id = (int)$this->config->get('config_language_id');
		$sql = "SELECT cp.*, pd.`name` AS `product_name` FROM `" . DB_PREFIX . "customerphotos` cp LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = cp.`product_id` AND pd.`language_id` = '" . $language_id . "') WHERE cp.`store_id` = '" . $store_id . "'";
		if ($status !== null) {
			$sql .= " AND cp.`status` = '" . $status . "'";
		}
		$sql .= " ORDER BY cp.`photo_id` DESC LIMIT 200";

		return $this->db->query($sql)->rows;
	}

	public function getPhoto(int $photo_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "customerphotos` WHERE `photo_id` = '" . $photo_id . "'")->row ?: [];
	}

	public function addPhoto(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "customerphotos` SET
			`product_id` = '" . (int)$data['product_id'] . "',
			`customer_id` = '" . (int)$data['customer_id'] . "',
			`store_id` = '" . (int)$data['store_id'] . "',
			`author_name` = '" . $this->db->escape((string)$data['author_name']) . "',
			`author_email` = '" . $this->db->escape((string)$data['author_email']) . "',
			`source_type` = '" . $this->db->escape((string)$data['source_type']) . "',
			`image` = '" . $this->db->escape((string)$data['image']) . "',
			`external_url` = '" . $this->db->escape((string)$data['external_url']) . "',
			`caption` = '" . $this->db->escape((string)$data['caption']) . "',
			`tags` = '" . $this->db->escape((string)$data['tags']) . "',
			`status` = '" . (int)$data['status'] . "',
			`layout_visible` = '" . (int)$data['layout_visible'] . "',
			`date_added` = NOW()");

		return (int)$this->db->getLastId();
	}

	public function setStatus(int $photo_id, int $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "customerphotos` SET `status` = '" . $status . "' WHERE `photo_id` = '" . $photo_id . "'");
	}

	public function toggleLayout(int $photo_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "customerphotos` SET `layout_visible` = IF(`layout_visible` = 1, 0, 1) WHERE `photo_id` = '" . $photo_id . "'");
	}

	public function deletePhoto(int $photo_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "customerphotos` WHERE `photo_id` = '" . $photo_id . "'");
	}

	public function getProductMeta(int $product_id, int $store_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customerphotos_product` WHERE `product_id` = '" . $product_id . "' AND `store_id` = '" . $store_id . "'")->row;
		if (!$row) {
			return ['custom_tags' => '', 'use_short_tag' => 1];
		}

		return [
			'custom_tags'   => (string)$row['custom_tags'],
			'use_short_tag' => (int)$row['use_short_tag']
		];
	}

	public function saveProductMeta(int $product_id, int $store_id, string $custom_tags, int $use_short_tag): void {
		$this->db->query("REPLACE INTO `" . DB_PREFIX . "customerphotos_product` SET `product_id` = '" . $product_id . "', `store_id` = '" . $store_id . "', `custom_tags` = '" . $this->db->escape($custom_tags) . "', `use_short_tag` = '" . $use_short_tag . "'");
	}
}
