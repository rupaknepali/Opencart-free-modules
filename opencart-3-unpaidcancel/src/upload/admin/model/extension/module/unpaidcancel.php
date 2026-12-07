<?php
/**
 * Auto-Cancel Unpaid Orders: the log table, the "due now" preview and the log on the settings page.
 */
class ModelExtensionModuleUnpaidcancel extends Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "unpaidcancel_log` (
			`log_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`action` varchar(16) NOT NULL,
			`order_status_id` int(11) NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`log_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "unpaidcancel_log`");
	}

	/**
	 * Orders that are due for a reminder or for cancelling now, oldest first.
	 *
	 * Each row gets 'action' => 'reminder' or 'cancel' and 'hours' (the order's age in hours).
	 */
	public function getDue(array $setting, int $limit = 50): array {
		$statuses = array_map('intval', (array)$setting['module_unpaidcancel_statuses']);
		$methods = (array)$setting['module_unpaidcancel_methods'];
		$remind = (int)$setting['module_unpaidcancel_remind'];
		$cancel = (int)$setting['module_unpaidcancel_cancel'];

		if (!$statuses || !$methods || $cancel < 1) {
			return array();
		}

		$first = $remind > 0 ? min($remind, $cancel) : $cancel;

		$code = "o.`payment_code`";

		$query = $this->db->query("SELECT o.`order_id`, o.`store_id`, o.`firstname`, o.`lastname`, o.`email`, o.`total`, o.`currency_code`, o.`currency_value`, o.`order_status_id`, o.`date_added`, " . $code . " AS `payment_code`,
			TIMESTAMPDIFF(HOUR, o.`date_added`, NOW()) AS `hours`,
			(SELECT COUNT(*) FROM `" . DB_PREFIX . "unpaidcancel_log` l WHERE l.`order_id` = o.`order_id` AND l.`action` = 'reminder') AS `reminded`
			FROM `" . DB_PREFIX . "order` o
			WHERE o.`order_status_id` IN (" . implode(',', $statuses) . ")
			AND " . $code . " IN ('" . implode("','", array_map(array($this->db, 'escape'), $methods)) . "')
			AND o.`date_added` <= DATE_SUB(NOW(), INTERVAL " . (int)$first . " DAY)
			ORDER BY o.`date_added` ASC LIMIT 500");

		$due = array();

		foreach ($query->rows as $row) {
			if ($row['hours'] >= $cancel * 24) {
				$row['action'] = 'cancel';
			} elseif ($remind > 0 && $row['hours'] >= $remind * 24 && !$row['reminded']) {
				$row['action'] = 'reminder';
			} else {
				continue;
			}

			$due[] = $row;

			if (count($due) >= $limit) {
				break;
			}
		}

		return $due;
	}

	public function getLog(int $limit = 20): array {
		return $this->db->query("SELECT l.*, o.`firstname`, o.`lastname` FROM `" . DB_PREFIX . "unpaidcancel_log` l LEFT JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = l.`order_id`) ORDER BY l.`log_id` DESC LIMIT " . (int)$limit)->rows;
	}
}
