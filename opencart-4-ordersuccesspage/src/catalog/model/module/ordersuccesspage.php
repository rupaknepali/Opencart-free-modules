<?php
namespace Opencart\Catalog\Model\Extension\Ordersuccesspage\Module;
/**
 * OrderSuccessPage: loads order summary, products, addresses, related products,
 * and issues optional thank-you coupon.
 */
class Ordersuccesspage extends \Opencart\System\Engine\Model {
	public function getOrderDetails(int $order_id): array {
		$language_id = (int)$this->config->get('config_language_id');
		$order = $this->db->query("SELECT o.*, os.`name` AS `order_status` FROM `" . DB_PREFIX . "order` o LEFT JOIN `" . DB_PREFIX . "order_status` os ON (os.`order_status_id` = o.`order_status_id` AND os.`language_id` = '" . $language_id . "') WHERE o.`order_id` = '" . $order_id . "'")->row;

		if (!$order) {
			return [];
		}

		$products = $this->db->query("SELECT op.*, p.`image` FROM `" . DB_PREFIX . "order_product` op LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = op.`product_id`) WHERE op.`order_id` = '" . $order_id . "' ORDER BY op.`order_product_id` ASC")->rows;

		foreach ($products as &$p) {
			$p['options'] = $this->db->query("SELECT `name`, `value` FROM `" . DB_PREFIX . "order_option` WHERE `order_id` = '" . $order_id . "' AND `order_product_id` = '" . (int)$p['order_product_id'] . "'")->rows;
		}
		unset($p);

		$totals = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . $order_id . "' ORDER BY `sort_order` ASC")->rows;

		$order['products'] = $products;
		$order['totals'] = $totals;
		$order['payment_address_html'] = $this->formatAddress($order, 'payment');
		$order['shipping_address_html'] = $this->formatAddress($order, 'shipping');

		return $order;
	}

	private function formatAddress(array $order, string $prefix): string {
		$lines = array_filter([
			trim((string)($order[$prefix . '_firstname'] ?? '') . ' ' . (string)($order[$prefix . '_lastname'] ?? '')),
			(string)($order[$prefix . '_company'] ?? ''),
			(string)($order[$prefix . '_address_1'] ?? ''),
			(string)($order[$prefix . '_address_2'] ?? ''),
			trim((string)($order[$prefix . '_city'] ?? '') . ' ' . (string)($order[$prefix . '_postcode'] ?? '')),
			(string)($order[$prefix . '_zone'] ?? ''),
			(string)($order[$prefix . '_country'] ?? '')
		], fn($l) => trim($l) !== '');

		return implode('<br/>', array_map(fn($l) => htmlspecialchars($l, ENT_QUOTES, 'UTF-8'), $lines));
	}

	public function getRelatedProductIds(array $product_ids): array {
		$ids = array_values(array_filter(array_map('intval', $product_ids), fn($id) => $id > 0));
		if (!$ids) {
			return [];
		}
		$rows = $this->db->query("SELECT DISTINCT `related_id` FROM `" . DB_PREFIX . "product_related` WHERE `product_id` IN (" . implode(',', $ids) . ") LIMIT 12")->rows;

		return array_map(fn($r) => (int)$r['related_id'], $rows);
	}

	public function createThankYouCoupon(int $order_id, int $customer_id, array $settings): array {
		do {
			$code = 'THX' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		$type = ($settings['module_ordersuccesspage_coupon_type'] ?? 'P') === 'F' ? 'F' : 'P';
		$discount = max(0.01, (float)$settings['module_ordersuccesspage_coupon_discount']);
		$min_total = max(0, (float)$settings['module_ordersuccesspage_coupon_min_total']);
		$days = max(1, (int)$settings['module_ordersuccesspage_coupon_days']);
		$date_end = date('Y-m-d', strtotime('+' . $days . ' days'));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = '" . $this->db->escape('OrderSuccess #' . $order_id) . "',
			`code` = '" . $this->db->escape($code) . "',
			`type` = '" . $type . "',
			`discount` = '" . $discount . "',
			`logged` = '" . ($customer_id > 0 ? '1' : '0') . "',
			`shipping` = '0',
			`total` = '" . $min_total . "',
			`date_start` = CURDATE(),
			`date_end` = '" . $this->db->escape($date_end) . "',
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		return [
			'coupon_id' => (int)$this->db->getLastId(),
			'code'      => $code,
			'date_end'  => $date_end
		];
	}
}
