<?php
namespace Opencart\Catalog\Model\Extension\Signupcoupons\Module;
/**
 * SignUpCoupons: creates native OpenCart coupons (with product/category scope) and logs issuance.
 */
class Signupcoupons extends \Opencart\System\Engine\Model {
	public function createCoupon(int $customer_id, int $store_id, array $customer, array $settings): array {
		$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$settings['module_signupcoupons_prefix']));
		if ($prefix === '') {
			$prefix = 'WELCOME';
		}

		do {
			$code = substr($prefix, 0, 10) . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		$type = ($settings['module_signupcoupons_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
		$discount = max(0.01, (float)$settings['module_signupcoupons_discount']);
		$min_total = max(0, (float)$settings['module_signupcoupons_min_total']);
		$days = max(1, (int)$settings['module_signupcoupons_valid_days']);
		$date_end = date('Y-m-d', strtotime('+' . $days . ' days'));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = '" . $this->db->escape('SignUpCoupon #' . $customer_id) . "',
			`code` = '" . $this->db->escape($code) . "',
			`type` = '" . $type . "',
			`discount` = '" . $discount . "',
			`logged` = '1',
			`shipping` = '0',
			`total` = '" . $min_total . "',
			`date_start` = CURDATE(),
			`date_end` = '" . $this->db->escape($date_end) . "',
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		$coupon_id = (int)$this->db->getLastId();

		foreach ((array)($settings['module_signupcoupons_products'] ?? []) as $pid) {
			$pid = (int)$pid;
			if ($pid > 0) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon_product` SET `coupon_id` = '" . $coupon_id . "', `product_id` = '" . $pid . "'");
			}
		}

		foreach ((array)($settings['module_signupcoupons_categories'] ?? []) as $cid) {
			$cid = (int)$cid;
			if ($cid > 0) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon_category` SET `coupon_id` = '" . $coupon_id . "', `category_id` = '" . $cid . "'");
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "signupcoupons_log` SET
			`store_id` = '" . $store_id . "',
			`customer_id` = '" . $customer_id . "',
			`coupon_id` = '" . $coupon_id . "',
			`code` = '" . $this->db->escape($code) . "',
			`email` = '" . $this->db->escape((string)($customer['email'] ?? '')) . "',
			`date_added` = NOW(),
			`date_end` = '" . $this->db->escape($date_end) . "'");

		return [
			'coupon_id' => $coupon_id,
			'code'      => $code,
			'date_end'  => $date_end
		];
	}
}
