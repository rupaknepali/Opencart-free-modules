<?php
namespace Opencart\Admin\Model\Extension\Salesreport\Report;
/**
 * Sales Report Dashboard: the queries.
 *
 * Product sales = order line totals (oc_order_product.total): excluding tax and shipping, before
 * order-level discounts such as coupons. Order totals are stored in the default currency.
 */
class Salesreport extends \Opencart\System\Engine\Model {
	/**
	 * WHERE clause shared by every query: status list and inclusive date range.
	 */
	private function where(array $filter): string {
		$statuses = array_filter(array_map('intval', $filter['statuses']));

		if (!$statuses) {
			$statuses = [-1];
		}

		return "o.`order_status_id` IN (" . implode(',', $statuses) . ") AND o.`date_added` >= '" . $this->db->escape($filter['start']) . " 00:00:00' AND o.`date_added` <= '" . $this->db->escape($filter['end']) . " 23:59:59'";
	}

	/**
	 * Headline numbers: orders, units, product sales and average order value.
	 */
	public function getSummary(array $filter): array {
		$lines = $this->db->query("SELECT COUNT(DISTINCT o.`order_id`) AS orders, COALESCE(SUM(op.`quantity`), 0) AS units, COALESCE(SUM(op.`total`), 0) AS revenue FROM `" . DB_PREFIX . "order_product` op JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = op.`order_id`) WHERE " . $this->where($filter))->row;

		$orders = $this->db->query("SELECT COALESCE(AVG(o.`total`), 0) AS average FROM `" . DB_PREFIX . "order` o WHERE " . $this->where($filter))->row;

		return [
			'orders'  => (int)$lines['orders'],
			'units'   => (int)$lines['units'],
			'revenue' => (float)$lines['revenue'],
			'average' => (float)$orders['average']
		];
	}

	/**
	 * One row per product, category, brand or month: id, name, units, orders, revenue.
	 */
	public function getRows(array $filter): array {
		$language_id = (int)$this->config->get('config_language_id');

		$from = "FROM `" . DB_PREFIX . "order_product` op JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = op.`order_id`)";

		$measures = "SUM(op.`quantity`) AS units, COUNT(DISTINCT o.`order_id`) AS orders, SUM(op.`total`) AS revenue";

		switch ($filter['group']) {
			case 'category':
				// A product in two categories counts in both, so shares can add up to more than 100%.
				$sql = "SELECT p2c.`category_id` AS id, cd.`name`, " . $measures . " " . $from . " JOIN `" . DB_PREFIX . "product_to_category` p2c ON (p2c.`product_id` = op.`product_id`) LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.`category_id` = p2c.`category_id` AND cd.`language_id` = '" . $language_id . "') WHERE " . $this->where($filter) . " GROUP BY p2c.`category_id`, cd.`name` ORDER BY revenue DESC";
				break;
			case 'manufacturer':
				$sql = "SELECT COALESCE(p.`manufacturer_id`, 0) AS id, m.`name`, " . $measures . " " . $from . " LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = op.`product_id`) LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.`manufacturer_id` = p.`manufacturer_id`) WHERE " . $this->where($filter) . " GROUP BY COALESCE(p.`manufacturer_id`, 0), m.`name` ORDER BY revenue DESC";
				break;
			case 'month':
				$sql = "SELECT DATE_FORMAT(o.`date_added`, '%Y-%m') AS id, DATE_FORMAT(o.`date_added`, '%Y-%m') AS name, " . $measures . " " . $from . " WHERE " . $this->where($filter) . " GROUP BY DATE_FORMAT(o.`date_added`, '%Y-%m') ORDER BY id ASC";
				break;
			default:
				// The name from the order line, so deleted products still show.
				$sql = "SELECT op.`product_id` AS id, COALESCE(MAX(pd.`name`), MAX(op.`name`)) AS name, " . $measures . " " . $from . " LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = op.`product_id` AND pd.`language_id` = '" . $language_id . "') WHERE " . $this->where($filter) . " GROUP BY op.`product_id` ORDER BY revenue DESC";
		}

		return $this->db->query($sql)->rows;
	}
}
