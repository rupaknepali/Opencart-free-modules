<?php
namespace Opencart\Catalog\Model\Extension\Howdidyouhear\Module;
/**
 * HowDidYouHearAboutUs: catalog queries and response persistence.
 */
class Howdidyouhear extends \Opencart\System\Engine\Model {
	public function getActiveSources(int $store_id, int $language_id): array {
		$query = $this->db->query("SELECT s.`source_id`, sd.`title` FROM `" . DB_PREFIX . "howdidyouhear_source` s LEFT JOIN `" . DB_PREFIX . "howdidyouhear_source_description` sd ON (sd.`source_id` = s.`source_id` AND sd.`language_id` = '" . $language_id . "') WHERE s.`store_id` = '" . $store_id . "' AND s.`status` = '1' ORDER BY s.`sort_order` ASC, s.`source_id` ASC");

		if (!$query->num_rows && $store_id > 0) {
			$query = $this->db->query("SELECT s.`source_id`, sd.`title` FROM `" . DB_PREFIX . "howdidyouhear_source` s LEFT JOIN `" . DB_PREFIX . "howdidyouhear_source_description` sd ON (sd.`source_id` = s.`source_id` AND sd.`language_id` = '" . $language_id . "') WHERE s.`store_id` = '0' AND s.`status` = '1' ORDER BY s.`sort_order` ASC, s.`source_id` ASC");
		}

		$rows = [];
		foreach ($query->rows as $row) {
			if (trim((string)$row['title']) !== '') {
				$rows[] = [
					'source_id' => (int)$row['source_id'],
					'title'     => $row['title']
				];
			}
		}

		return $rows;
	}

	public function recordResponses(int $store_id, int $language_id, int $customer_id, int $order_id, array $selected, string $other_text, string $customer_type, string $other_label): array {
		$ids = [];

		foreach ($selected as $val) {
			if ($val === 'other') {
				$source_id = 0;
				$source_title = $other_label !== '' ? $other_label : 'Other';
				$custom = $other_text;
			} else {
				$source_id = (int)$val;
				$row = $this->db->query("SELECT `title` FROM `" . DB_PREFIX . "howdidyouhear_source_description` WHERE `source_id` = '" . $source_id . "' AND `language_id` = '" . $language_id . "'")->row;
				if (!$row) {
					$row = $this->db->query("SELECT `title` FROM `" . DB_PREFIX . "howdidyouhear_source_description` WHERE `source_id` = '" . $source_id . "' LIMIT 1")->row;
				}
				if (!$row) {
					continue;
				}
				$source_title = (string)$row['title'];
				$custom = '';
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "howdidyouhear_response` SET `store_id` = '" . $store_id . "', `customer_id` = '" . $customer_id . "', `order_id` = '" . $order_id . "', `source_id` = '" . $source_id . "', `source_title` = '" . $this->db->escape($source_title) . "', `other_text` = '" . $this->db->escape($custom) . "', `customer_type` = '" . $this->db->escape($customer_type) . "', `date_added` = NOW()");
			$ids[] = (int)$this->db->getLastId();
		}

		return $ids;
	}

	public function attachOrderToResponses(array $response_ids, int $order_id): void {
		$clean = array_values(array_filter(array_map('intval', $response_ids), fn($id) => $id > 0));
		if (!$clean) {
			return;
		}
		$this->db->query("UPDATE `" . DB_PREFIX . "howdidyouhear_response` SET `order_id` = '" . $order_id . "' WHERE `response_id` IN (" . implode(',', $clean) . ")");
	}
}
