<?php
namespace Opencart\Catalog\Model\Extension\Unpaidcancel\Module;
/**
 * Auto-Cancel Unpaid Orders: which orders are due, and the log of what was done.
 */
class Unpaidcancel extends \Opencart\System\Engine\Model {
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
			return [];
		}

		$first = $remind > 0 ? min($remind, $cancel) : $cancel;

		// OpenCart 4.1 keeps the payment method as JSON: {"name": "Bank Transfer", "code": "bank_transfer.bank_transfer"}.
		$code = "SUBSTRING_INDEX(JSON_UNQUOTE(JSON_EXTRACT(o.`payment_method`, '$.code')), '.', 1)";

		$query = $this->db->query("SELECT o.`order_id`, o.`store_id`, o.`firstname`, o.`lastname`, o.`email`, o.`total`, o.`currency_code`, o.`currency_value`, o.`order_status_id`, o.`date_added`, " . $code . " AS `payment_code`,
			TIMESTAMPDIFF(HOUR, o.`date_added`, NOW()) AS `hours`,
			(SELECT COUNT(*) FROM `" . DB_PREFIX . "unpaidcancel_log` l WHERE l.`order_id` = o.`order_id` AND l.`action` = 'reminder') AS `reminded`
			FROM `" . DB_PREFIX . "order` o
			WHERE o.`order_status_id` IN (" . implode(',', $statuses) . ")
			AND " . $code . " IN ('" . implode("','", array_map([$this->db, 'escape'], $methods)) . "')
			AND o.`date_added` <= DATE_SUB(NOW(), INTERVAL " . (int)$first . " DAY)
			ORDER BY o.`date_added` ASC LIMIT 500");

		$due = [];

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

	public function addLog(int $order_id, string $action, int $order_status_id): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "unpaidcancel_log` SET `order_id` = '" . (int)$order_id . "', `action` = '" . $this->db->escape($action) . "', `order_status_id` = '" . (int)$order_status_id . "', `date_added` = NOW()");
	}

	/**
	 * Remember when the job last ran, for the automatic run on store visits.
	 */
	public function setLastRun(int $time): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_unpaidcancel' AND `key` = 'module_unpaidcancel_last'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'module_unpaidcancel', `key` = 'module_unpaidcancel_last', `value` = '" . (int)$time . "', `serialized` = '0'");
	}
}
