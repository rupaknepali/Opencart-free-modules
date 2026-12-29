<?php
namespace Opencart\Catalog\Model\Extension\Abandonedrecovery\Module;

class Abandonedrecovery extends \Opencart\System\Engine\Model {
	public function upsertAbandoned(int $store_id, int $customer_id, string $email, string $firstname, array $items, float $total, string $currency_code): void {
		$existing = $this->db->query("SELECT `abandoned_id` FROM `" . DB_PREFIX . "abandoned_checkout` WHERE `store_id` = '" . $store_id . "' AND `email` = '" . $this->db->escape($email) . "' AND `status` IN ('pending', 'sent') ORDER BY `abandoned_id` DESC LIMIT 1")->row;

		$cart_json = json_encode($items);

		if ($existing) {
			$this->db->query("UPDATE `" . DB_PREFIX . "abandoned_checkout` SET
				`customer_id` = '" . $customer_id . "',
				`firstname` = '" . $this->db->escape($firstname) . "',
				`cart_json` = '" . $this->db->escape($cart_json) . "',
				`total` = '" . (float)$total . "',
				`currency_code` = '" . $this->db->escape($currency_code) . "',
				`updated_at` = NOW()
				WHERE `abandoned_id` = '" . (int)$existing['abandoned_id'] . "'");
		} else {
			$token = bin2hex(random_bytes(24));

			$this->db->query("INSERT INTO `" . DB_PREFIX . "abandoned_checkout` SET
				`token` = '" . $this->db->escape($token) . "',
				`store_id` = '" . $store_id . "',
				`customer_id` = '" . $customer_id . "',
				`email` = '" . $this->db->escape($email) . "',
				`firstname` = '" . $this->db->escape($firstname) . "',
				`cart_json` = '" . $this->db->escape($cart_json) . "',
				`total` = '" . (float)$total . "',
				`currency_code` = '" . $this->db->escape($currency_code) . "',
				`status` = 'pending',
				`reminder_count` = 0,
				`order_id` = 0,
				`created_at` = NOW(),
				`updated_at` = NOW()");
		}
	}

	public function getByToken(string $token): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "abandoned_checkout` WHERE `token` = '" . $this->db->escape($token) . "' LIMIT 1")->row ?: [];
	}

	public function markRecovered(int $order_id, int $store_id, int $customer_id, string $email): void {
		$where = [];
		if ($email !== '') {
			$where[] = "`email` = '" . $this->db->escape($email) . "'";
		}
		if ($customer_id > 0) {
			$where[] = "`customer_id` = '" . $customer_id . "'";
		}
		if (!$where) {
			return;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "abandoned_checkout` SET
			`status` = 'recovered',
			`order_id` = '" . $order_id . "',
			`updated_at` = NOW()
			WHERE `store_id` = '" . $store_id . "'
			AND `status` IN ('pending', 'sent')
			AND (" . implode(' OR ', $where) . ")");
	}

	public function getDuePending(int $delay_minutes, int $limit = 25): array {
		$delay_minutes = max(1, $delay_minutes);
		$limit = max(1, min(100, $limit));

		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "abandoned_checkout`
			WHERE `status` = 'pending'
			AND `updated_at` <= DATE_SUB(NOW(), INTERVAL " . $delay_minutes . " MINUTE)
			ORDER BY `updated_at` ASC
			LIMIT " . $limit)->rows;
	}

	public function markSent(int $abandoned_id, string $coupon_code = ''): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "abandoned_checkout` SET
			`status` = 'sent',
			`reminder_count` = `reminder_count` + 1,
			`coupon_code` = '" . $this->db->escape($coupon_code) . "',
			`updated_at` = NOW()
			WHERE `abandoned_id` = '" . $abandoned_id . "'");
	}

	public function createSingleUseCoupon(float $discount, int $days): string {
		$code = 'REC-' . strtoupper(bin2hex(random_bytes(4)));
		$days = max(1, $days);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = '" . $this->db->escape('Cart Recovery ' . $code) . "',
			`code` = '" . $this->db->escape($code) . "',
			`discount` = '" . (float)$discount . "',
			`type` = 'P',
			`total` = '0',
			`logged` = '0',
			`shipping` = '0',
			`date_start` = CURDATE(),
			`date_end` = DATE_ADD(CURDATE(), INTERVAL " . $days . " DAY),
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		return $code;
	}
}
