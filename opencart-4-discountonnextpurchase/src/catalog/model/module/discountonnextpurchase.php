<?php
namespace Opencart\Catalog\Model\Extension\Discountonnextpurchase\Module;
/**
 * DiscountOnNextPurchase: coupon issuance, eligibility checks, and log persistence.
 */
class Discountonnextpurchase extends \Opencart\System\Engine\Model {
	public function getOrder(int $order_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row ?: [];
	}

	public function hasOrderLog(int $order_id): bool {
		return (bool)$this->db->query("SELECT `log_id` FROM `" . DB_PREFIX . "discountonnextpurchase_log` WHERE `order_id` = '" . $order_id . "'")->num_rows;
	}

	public function hasCustomerLog(int $customer_id, string $email): bool {
		$sql = "SELECT `log_id` FROM `" . DB_PREFIX . "discountonnextpurchase_log` WHERE ";
		if ($customer_id > 0) {
			$sql .= "(`customer_id` = '" . $customer_id . "' OR LOWER(`email`) = '" . $this->db->escape($email) . "')";
		} else {
			$sql .= "LOWER(`email`) = '" . $this->db->escape($email) . "'";
		}

		return (bool)$this->db->query($sql . " LIMIT 1")->num_rows;
	}

	public function createNextPurchaseCoupon(array $order, array $settings): array {
		$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$settings['module_discountonnextpurchase_prefix']));
		if ($prefix === '') {
			$prefix = 'NEXT';
		}

		do {
			$code = substr($prefix, 0, 10) . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		$type = ($settings['module_discountonnextpurchase_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
		$discount = max(0.01, (float)$settings['module_discountonnextpurchase_discount']);
		$min_cart = max(0, (float)$settings['module_discountonnextpurchase_min_cart_total']);
		$days = max(1, (int)$settings['module_discountonnextpurchase_valid_days']);
		$logged = !empty($settings['module_discountonnextpurchase_logged_only']) ? 1 : 0;
		$shipping = !empty($settings['module_discountonnextpurchase_free_shipping']) ? 1 : 0;
		$date_end = date('Y-m-d', strtotime('+' . $days . ' days'));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = '" . $this->db->escape('NextPurchase #' . (int)$order['order_id']) . "',
			`code` = '" . $this->db->escape($code) . "',
			`type` = '" . $type . "',
			`discount` = '" . $discount . "',
			`logged` = '" . $logged . "',
			`shipping` = '" . $shipping . "',
			`total` = '" . $min_cart . "',
			`date_start` = CURDATE(),
			`date_end` = '" . $this->db->escape($date_end) . "',
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		$coupon_id = (int)$this->db->getLastId();

		foreach ((array)($settings['module_discountonnextpurchase_products'] ?? []) as $pid) {
			$pid = (int)$pid;
			if ($pid > 0) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon_product` SET `coupon_id` = '" . $coupon_id . "', `product_id` = '" . $pid . "'");
			}
		}

		foreach ((array)($settings['module_discountonnextpurchase_categories'] ?? []) as $cid) {
			$cid = (int)$cid;
			if ($cid > 0) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon_category` SET `coupon_id` = '" . $coupon_id . "', `category_id` = '" . $cid . "'");
			}
		}

		$discount_text = $type === 'F'
			? $this->currency->format($discount, (string)$order['currency_code'], 1.0)
			: rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.') . '%';

		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "discountonnextpurchase_log` SET
			`store_id` = '" . (int)$order['store_id'] . "',
			`order_id` = '" . (int)$order['order_id'] . "',
			`customer_id` = '" . (int)$order['customer_id'] . "',
			`customer_name` = '" . $this->db->escape(trim($order['firstname'] . ' ' . $order['lastname'])) . "',
			`email` = '" . $this->db->escape(strtolower(trim((string)$order['email']))) . "',
			`order_total` = '" . (float)$order['total'] . "',
			`coupon_id` = '" . $coupon_id . "',
			`code` = '" . $this->db->escape($code) . "',
			`discount_text` = '" . $this->db->escape($discount_text) . "',
			`date_added` = NOW(),
			`date_end` = '" . $this->db->escape($date_end) . "'");

		return [
			'coupon_id'     => $coupon_id,
			'code'          => $code,
			'discount_text' => $discount_text,
			'date_end'      => $date_end
		];
	}
}
