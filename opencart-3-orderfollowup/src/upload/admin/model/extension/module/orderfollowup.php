<?php
/**
 * OrderFollowUp for OpenCart 3.0.5.1: templates, sent email log, and unsubscribe storage.
 */
class ModelExtensionModuleOrderfollowup extends Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "orderfollowup_template` (
			`template_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`name` VARCHAR(128) NOT NULL,
			`order_status_id` INT(11) NOT NULL DEFAULT '0',
			`delay_hours` INT(11) NOT NULL DEFAULT '24',
			`customer_group_ids` TEXT NOT NULL,
			`product_ids` TEXT NOT NULL,
			`discount_type` VARCHAR(8) NOT NULL DEFAULT 'none',
			`discount` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
			`min_total` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
			`valid_days` INT(11) NOT NULL DEFAULT '7',
			`status` TINYINT(1) NOT NULL DEFAULT '1',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`template_id`),
			KEY `store_id` (`store_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "orderfollowup_template_description` (
			`template_id` INT(11) NOT NULL,
			`language_id` INT(11) NOT NULL,
			`subject` VARCHAR(255) NOT NULL,
			`message` TEXT NOT NULL,
			PRIMARY KEY (`template_id`, `language_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "orderfollowup_log` (
			`log_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`order_id` INT(11) NOT NULL,
			`customer_id` INT(11) NOT NULL DEFAULT '0',
			`customer_name` VARCHAR(128) NOT NULL DEFAULT '',
			`email` VARCHAR(128) NOT NULL DEFAULT '',
			`template_id` INT(11) NOT NULL,
			`template_name` VARCHAR(128) NOT NULL DEFAULT '',
			`subject` VARCHAR(255) NOT NULL DEFAULT '',
			`message` MEDIUMTEXT NOT NULL,
			`coupon_code` VARCHAR(32) NOT NULL DEFAULT '',
			`date_sent` DATETIME NOT NULL,
			PRIMARY KEY (`log_id`),
			UNIQUE KEY `order_template` (`order_id`, `template_id`),
			KEY `store_id` (`store_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "orderfollowup_unsubscribe` (
			`email` VARCHAR(128) NOT NULL,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`email`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function seedDefault(int $order_status_id): void {
		$count = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "orderfollowup_template` WHERE `store_id` = '0'")->row['total'];
		if ($count > 0) {
			return;
		}

		$languages = $this->db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language`")->rows ?: array(array('language_id' => (int)$this->config->get('config_language_id')));
		$descs = array();
		foreach ($languages as $lang) {
			$descs[(int)$lang['language_id']] = array(
				'subject' => 'Thank you for your order #{order_id}, {firstname}!',
				'message' => "Hi {firstname} {lastname},\n\nThank you for your order #{order_id} ({total}) at {store}!\n\nItems ordered:\n{products}\n\n{coupon_block}\n\nBest regards,\n{store}"
			);
		}

		$this->saveTemplate(0, array(
			'template_id'        => 0,
			'name'               => 'Complete Order Thank-You Follow-Up',
			'order_status_id'    => $order_status_id,
			'delay_hours'        => 0,
			'customer_group_ids' => array(),
			'product_ids'        => array(),
			'discount_type'      => 'P',
			'discount'           => 10,
			'min_total'          => 0,
			'valid_days'         => 7,
			'status'             => 1,
			'descriptions'       => $descs
		));
	}

	public function getTemplates(int $store_id): array {
		$language_id = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT t.*, os.`name` AS `order_status_name` FROM `" . DB_PREFIX . "orderfollowup_template` t LEFT JOIN `" . DB_PREFIX . "order_status` os ON (os.`order_status_id` = t.`order_status_id` AND os.`language_id` = '" . $language_id . "') WHERE t.`store_id` = '" . $store_id . "' ORDER BY t.`template_id` ASC")->rows;

		foreach ($rows as &$row) {
			$row['customer_group_ids'] = json_decode((string)$row['customer_group_ids'], true) ?: array();
			$row['product_ids'] = json_decode((string)$row['product_ids'], true) ?: array();
			$desc_rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderfollowup_template_description` WHERE `template_id` = '" . (int)$row['template_id'] . "'")->rows;
			$row['descriptions'] = array();
			foreach ($desc_rows as $d) {
				$row['descriptions'][(int)$d['language_id']] = array(
					'subject' => $d['subject'],
					'message' => $d['message']
				);
			}
		}
		unset($row);

		return $rows;
	}

	public function saveTemplate(int $store_id, array $data): int {
		$template_id = (int)$data['template_id'];
		$groups = json_encode(array_values(array_map('intval', $data['customer_group_ids'])));
		$products = json_encode(array_values(array_map('intval', $data['product_ids'])));

		if ($template_id > 0) {
			$this->db->query("UPDATE `" . DB_PREFIX . "orderfollowup_template` SET
				`name` = '" . $this->db->escape($data['name']) . "',
				`order_status_id` = '" . (int)$data['order_status_id'] . "',
				`delay_hours` = '" . (int)$data['delay_hours'] . "',
				`customer_group_ids` = '" . $this->db->escape($groups) . "',
				`product_ids` = '" . $this->db->escape($products) . "',
				`discount_type` = '" . $this->db->escape($data['discount_type']) . "',
				`discount` = '" . (float)$data['discount'] . "',
				`min_total` = '" . (float)$data['min_total'] . "',
				`valid_days` = '" . (int)$data['valid_days'] . "',
				`status` = '" . (int)$data['status'] . "'
				WHERE `template_id` = '" . $template_id . "' AND `store_id` = '" . $store_id . "'");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "orderfollowup_template_description` WHERE `template_id` = '" . $template_id . "'");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "orderfollowup_template` SET
				`store_id` = '" . $store_id . "',
				`name` = '" . $this->db->escape($data['name']) . "',
				`order_status_id` = '" . (int)$data['order_status_id'] . "',
				`delay_hours` = '" . (int)$data['delay_hours'] . "',
				`customer_group_ids` = '" . $this->db->escape($groups) . "',
				`product_ids` = '" . $this->db->escape($products) . "',
				`discount_type` = '" . $this->db->escape($data['discount_type']) . "',
				`discount` = '" . (float)$data['discount'] . "',
				`min_total` = '" . (float)$data['min_total'] . "',
				`valid_days` = '" . (int)$data['valid_days'] . "',
				`status` = '" . (int)$data['status'] . "',
				`date_added` = NOW()");
			$template_id = (int)$this->db->getLastId();
		}

		foreach ($data['descriptions'] as $lid => $desc) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "orderfollowup_template_description` SET `template_id` = '" . $template_id . "', `language_id` = '" . (int)$lid . "', `subject` = '" . $this->db->escape((string)$desc['subject']) . "', `message` = '" . $this->db->escape((string)$desc['message']) . "'");
		}

		return $template_id;
	}

	public function deleteTemplate(int $template_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "orderfollowup_template` WHERE `template_id` = '" . $template_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "orderfollowup_template_description` WHERE `template_id` = '" . $template_id . "'");
	}

	public function getLogs(int $store_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderfollowup_log` WHERE `store_id` = '" . $store_id . "' ORDER BY `log_id` DESC LIMIT 200")->rows;
	}

	public function getUnsubscribes(int $store_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderfollowup_unsubscribe` WHERE `store_id` = '" . $store_id . "' ORDER BY `date_added` DESC LIMIT 100")->rows;
	}
}
