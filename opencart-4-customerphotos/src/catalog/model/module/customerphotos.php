<?php
namespace Opencart\Catalog\Model\Extension\Customerphotos\Module;
/**
 * CustomerPhotos: catalog queries for approved photos, tag filtering, and product tags.
 */
class Customerphotos extends \Opencart\System\Engine\Model {
	public function getProductMeta(int $product_id, int $store_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customerphotos_product` WHERE `product_id` = '" . $product_id . "' AND `store_id` = '" . $store_id . "'")->row;
		if (!$row && $store_id > 0) {
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customerphotos_product` WHERE `product_id` = '" . $product_id . "' AND `store_id` = '0'")->row;
		}
		if (!$row) {
			return ['custom_tags' => '', 'use_short_tag' => 1];
		}

		return [
			'custom_tags'   => (string)$row['custom_tags'],
			'use_short_tag' => (int)$row['use_short_tag']
		];
	}

	public function getApprovedPhotos(int $store_id, int $product_id = 0, string $tag = '', int $limit = 24, bool $layout_only = false): array {
		$language_id = (int)$this->config->get('config_language_id');
		$sql = "SELECT cp.*, pd.`name` AS `product_name` FROM `" . DB_PREFIX . "customerphotos` cp LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = cp.`product_id` AND pd.`language_id` = '" . $language_id . "') WHERE cp.`store_id` = '" . $store_id . "' AND cp.`status` = '1'";

		if ($product_id > 0) {
			$sql .= " AND cp.`product_id` = '" . $product_id . "'";
		}

		if ($layout_only) {
			$sql .= " AND cp.`layout_visible` = '1'";
		}

		if ($tag !== '') {
			$clean = $this->db->escape(mb_strtolower(ltrim(trim($tag), '#')));
			$sql .= " AND LOWER(cp.`tags`) LIKE '%" . $clean . "%'";
		}

		$sql .= " ORDER BY cp.`photo_id` DESC LIMIT " . max(1, $limit);

		return $this->db->query($sql)->rows;
	}

	public function getPopularTags(int $store_id): array {
		$rows = $this->db->query("SELECT `tags` FROM `" . DB_PREFIX . "customerphotos` WHERE `store_id` = '" . $store_id . "' AND `status` = '1' AND `tags` != '' ORDER BY `photo_id` DESC LIMIT 100")->rows;
		$tags = [];
		foreach ($rows as $r) {
			foreach (explode(',', (string)$r['tags']) as $t) {
				$t = strtolower(ltrim(trim($t), '#'));
				if ($t !== '') {
					$tags[$t] = ($tags[$t] ?? 0) + 1;
				}
			}
		}
		arsort($tags);

		return array_slice(array_keys($tags), 0, 25);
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
}
