<?php
/**
 * HowDidYouHearAboutUs for OpenCart 3.0.5.1: admin database schema and statistics queries.
 */
class ModelExtensionModuleHowdidyouhear extends Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "howdidyouhear_source` (
			`source_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`sort_order` INT(11) NOT NULL DEFAULT '0',
			`status` TINYINT(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`source_id`),
			KEY `store_id` (`store_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "howdidyouhear_source_description` (
			`source_id` INT(11) NOT NULL,
			`language_id` INT(11) NOT NULL,
			`title` VARCHAR(255) NOT NULL,
			PRIMARY KEY (`source_id`, `language_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "howdidyouhear_response` (
			`response_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`customer_id` INT(11) NOT NULL DEFAULT '0',
			`order_id` INT(11) NOT NULL DEFAULT '0',
			`source_id` INT(11) NOT NULL DEFAULT '0',
			`source_title` VARCHAR(255) NOT NULL DEFAULT '',
			`other_text` TEXT NOT NULL,
			`customer_type` VARCHAR(32) NOT NULL DEFAULT 'register',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`response_id`),
			KEY `store_id` (`store_id`),
			KEY `customer_id` (`customer_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function seedDefaults(): void {
		$count = (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "howdidyouhear_source` WHERE `store_id` = '0'")->row['total'];
		if ($count > 0) {
			return;
		}

		$languages = $this->db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language`")->rows ?: array(array('language_id' => (int)$this->config->get('config_language_id')));
		$defaults = array(
			'Google / Search Engine',
			'Instagram / Facebook / X',
			'Friend or Colleague',
			'YouTube / Blog Article',
			'Email Newsletter'
		);

		foreach ($defaults as $sort => $title) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "howdidyouhear_source` SET `store_id` = '0', `sort_order` = '" . ($sort + 1) . "', `status` = '1'");
			$source_id = (int)$this->db->getLastId();
			foreach ($languages as $lang) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "howdidyouhear_source_description` SET `source_id` = '" . $source_id . "', `language_id` = '" . (int)$lang['language_id'] . "', `title` = '" . $this->db->escape($title) . "'");
			}
		}
	}

	public function getSources(int $store_id): array {
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "howdidyouhear_source` WHERE `store_id` = '" . $store_id . "' ORDER BY `sort_order` ASC, `source_id` ASC")->rows;
		if (!$rows && $store_id > 0) {
			return array();
		}

		$sources = array();
		foreach ($rows as $row) {
			$desc_rows = $this->db->query("SELECT `language_id`, `title` FROM `" . DB_PREFIX . "howdidyouhear_source_description` WHERE `source_id` = '" . (int)$row['source_id'] . "'")->rows;
			$titles = array();
			foreach ($desc_rows as $d) {
				$titles[(int)$d['language_id']] = $d['title'];
			}

			$sources[] = array(
				'source_id'  => (int)$row['source_id'],
				'sort_order' => (int)$row['sort_order'],
				'status'     => (int)$row['status'],
				'titles'     => $titles
			);
		}

		return $sources;
	}

	public function saveSources(int $store_id, array $sources): void {
		$existing_ids = array_column(
			$this->db->query("SELECT `source_id` FROM `" . DB_PREFIX . "howdidyouhear_source` WHERE `store_id` = '" . $store_id . "'")->rows,
			'source_id'
		);

		$kept = array();

		foreach ($sources as $row) {
			if (!is_array($row)) {
				continue;
			}
			$titles = (array)($row['titles'] ?? array());
			$has_title = false;
			foreach ($titles as $t) {
				if (trim((string)$t) !== '') {
					$has_title = true;
					break;
				}
			}
			if (!$has_title) {
				continue;
			}

			$source_id = (int)($row['source_id'] ?? 0);
			$sort_order = (int)($row['sort_order'] ?? 0);
			$status = (int)!empty($row['status']);

			if ($source_id > 0 && in_array($source_id, array_map('intval', $existing_ids), true)) {
				$this->db->query("UPDATE `" . DB_PREFIX . "howdidyouhear_source` SET `sort_order` = '" . $sort_order . "', `status` = '" . $status . "' WHERE `source_id` = '" . $source_id . "' AND `store_id` = '" . $store_id . "'");
				$this->db->query("DELETE FROM `" . DB_PREFIX . "howdidyouhear_source_description` WHERE `source_id` = '" . $source_id . "'");
			} else {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "howdidyouhear_source` SET `store_id` = '" . $store_id . "', `sort_order` = '" . $sort_order . "', `status` = '" . $status . "'");
				$source_id = (int)$this->db->getLastId();
			}

			foreach ($titles as $lid => $title) {
				$clean = trim(html_entity_decode((string)$title, ENT_QUOTES, 'UTF-8'));
				$this->db->query("INSERT INTO `" . DB_PREFIX . "howdidyouhear_source_description` SET `source_id` = '" . $source_id . "', `language_id` = '" . (int)$lid . "', `title` = '" . $this->db->escape($clean) . "'");
			}

			$kept[] = $source_id;
		}

		foreach ($existing_ids as $old_id) {
			$old_id = (int)$old_id;
			if (!in_array($old_id, $kept, true)) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "howdidyouhear_source` WHERE `source_id` = '" . $old_id . "'");
				$this->db->query("DELETE FROM `" . DB_PREFIX . "howdidyouhear_source_description` WHERE `source_id` = '" . $old_id . "'");
			}
		}
	}

	public function getStatistics(int $store_id): array {
		$rows = $this->db->query("SELECT `source_title`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "howdidyouhear_response` WHERE `store_id` = '" . $store_id . "' GROUP BY `source_title` ORDER BY `total` DESC, `source_title` ASC")->rows;
		$sum = array_sum(array_map(function ($r) { return (int)$r['total']; }, $rows));
		$palette = array('#2563eb', '#16a34a', '#f59e0b', '#ec4899', '#8b5cf6', '#06b6d4', '#ef4444', '#64748b');

		$slices = array();
		foreach ($rows as $i => $row) {
			$count = (int)$row['total'];
			$slices[] = array(
				'label'   => $row['source_title'] !== '' ? $row['source_title'] : 'Other',
				'count'   => $count,
				'percent' => $sum > 0 ? round(($count / $sum) * 100, 1) : 0,
				'color'   => $palette[$i % count($palette)]
			);
		}

		return array(
			'total'  => $sum,
			'slices' => $slices
		);
	}

	public function getRecentOther(int $store_id, int $limit = 20): array {
		return $this->db->query("SELECT r.*, CONCAT(c.`firstname`, ' ', c.`lastname`) AS `customer_name` FROM `" . DB_PREFIX . "howdidyouhear_response` r LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = r.`customer_id`) WHERE r.`store_id` = '" . $store_id . "' AND r.`other_text` != '' ORDER BY r.`response_id` DESC LIMIT " . max(1, $limit))->rows;
	}

	public function getExportRows(int $store_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "howdidyouhear_response` WHERE `store_id` = '" . $store_id . "' ORDER BY `response_id` DESC")->rows;
	}

	public function resetStatistics(int $store_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "howdidyouhear_response` WHERE `store_id` = '" . $store_id . "'");
	}

	public function getCustomerResponses(int $customer_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "howdidyouhear_response` WHERE `customer_id` = '" . $customer_id . "' ORDER BY `response_id` DESC")->rows;
	}
}
