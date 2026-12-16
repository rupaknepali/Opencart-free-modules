<?php
/**
 * OrderFollowUp for OpenCart 3.0.5.1: qualifying order queries, coupon generation, and logging.
 */
class ModelExtensionModuleOrderfollowup extends Model {
	public function getActiveTemplates(int $store_id): array {
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderfollowup_template` WHERE `store_id` = '" . $store_id . "' AND `status` = '1' ORDER BY `template_id` ASC")->rows;

		foreach ($rows as &$row) {
			$row['customer_group_ids'] = json_decode((string)$row['customer_group_ids'], true) ?: array();
			$row['product_ids'] = json_decode((string)$row['product_ids'], true) ?: array();
		}
		unset($row);

		return $rows;
	}

	public function getQualifyingOrders(int $store_id, array $tpl): array {
		$sql = "SELECT o.* FROM `" . DB_PREFIX . "order` o
			LEFT JOIN `" . DB_PREFIX . "orderfollowup_log` l ON (l.`order_id` = o.`order_id` AND l.`template_id` = '" . (int)$tpl['template_id'] . "')
			WHERE o.`store_id` = '" . $store_id . "'
			AND o.`order_status_id` = '" . (int)$tpl['order_status_id'] . "'
			AND l.`log_id` IS NULL
			AND NOW() >= DATE_ADD(o.`date_modified`, INTERVAL " . max(0, (int)$tpl['delay_hours']) . " HOUR)";

		$groups = array_filter(array_map('intval', $tpl['customer_group_ids']), function ($g) { return $g > 0; });
		if ($groups) {
			$sql .= " AND o.`customer_group_id` IN (" . implode(',', $groups) . ")";
		}

		$sql .= " ORDER BY o.`order_id` ASC LIMIT 50";

		return $this->db->query($sql)->rows;
	}

	public function orderMatchesProducts(int $order_id, array $product_ids): bool {
		$ids = array_values(array_filter(array_map('intval', $product_ids), function ($id) { return $id > 0; }));
		if (!$ids) {
			return true;
		}
		$row = $this->db->query("SELECT `order_product_id` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "' AND `product_id` IN (" . implode(',', $ids) . ") LIMIT 1")->row;

		return (bool)$row;
	}

	public function getOrderProductNames(int $order_id): array {
		$rows = $this->db->query("SELECT `name` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "' ORDER BY `order_product_id` ASC")->rows;

		return array_map(function ($r) { return html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8'); }, $rows);
	}

	public function getTemplateDescription(int $template_id, int $language_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderfollowup_template_description` WHERE `template_id` = '" . $template_id . "' AND `language_id` = '" . $language_id . "'")->row;
		if (!$row) {
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderfollowup_template_description` WHERE `template_id` = '" . $template_id . "' LIMIT 1")->row;
		}

		return $row ?: array();
	}

	public function isUnsubscribed(string $email): bool {
		return (bool)$this->db->query("SELECT `email` FROM `" . DB_PREFIX . "orderfollowup_unsubscribe` WHERE `email` = '" . $this->db->escape($email) . "'")->num_rows;
	}

	public function unsubscribe(string $email, int $store_id): void {
		$this->db->query("REPLACE INTO `" . DB_PREFIX . "orderfollowup_unsubscribe` SET `email` = '" . $this->db->escape($email) . "', `store_id` = '" . $store_id . "', `date_added` = NOW()");
	}

	public function createCoupon(int $order_id, int $customer_id, array $tpl): array {
		do {
			$code = 'FU' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		$type = $tpl['discount_type'] === 'F' ? 'F' : 'P';
		$days = max(1, (int)$tpl['valid_days']);
		$date_end = date('Y-m-d', strtotime('+' . $days . ' days'));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = '" . $this->db->escape('OrderFollowUp #' . $order_id) . "',
			`code` = '" . $this->db->escape($code) . "',
			`type` = '" . $type . "',
			`discount` = '" . (float)$tpl['discount'] . "',
			`logged` = '" . ($customer_id > 0 ? '1' : '0') . "',
			`shipping` = '0',
			`total` = '" . (float)$tpl['min_total'] . "',
			`date_start` = CURDATE(),
			`date_end` = '" . $this->db->escape($date_end) . "',
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		return array('code' => $code, 'date_end' => $date_end);
	}

	public function logSent(array $data): void {
		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "orderfollowup_log` SET
			`store_id` = '" . (int)$data['store_id'] . "',
			`order_id` = '" . (int)$data['order_id'] . "',
			`customer_id` = '" . (int)$data['customer_id'] . "',
			`customer_name` = '" . $this->db->escape((string)$data['customer_name']) . "',
			`email` = '" . $this->db->escape((string)$data['email']) . "',
			`template_id` = '" . (int)$data['template_id'] . "',
			`template_name` = '" . $this->db->escape((string)$data['template_name']) . "',
			`subject` = '" . $this->db->escape((string)$data['subject']) . "',
			`message` = '" . $this->db->escape((string)$data['message']) . "',
			`coupon_code` = '" . $this->db->escape((string)$data['coupon_code']) . "',
			`date_sent` = NOW()");
	}
}
