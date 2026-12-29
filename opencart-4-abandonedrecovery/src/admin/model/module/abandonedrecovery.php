<?php
namespace Opencart\Admin\Model\Extension\Abandonedrecovery\Module;

class Abandonedrecovery extends \Opencart\System\Engine\Model {
	public function install(): void {
		$this->ensureTable();
	}

	public function ensureTable(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "abandoned_checkout` (
			`abandoned_id` INT(11) NOT NULL AUTO_INCREMENT,
			`token` VARCHAR(64) NOT NULL,
			`store_id` INT(11) NOT NULL DEFAULT 0,
			`customer_id` INT(11) NOT NULL DEFAULT 0,
			`email` VARCHAR(96) NOT NULL,
			`firstname` VARCHAR(32) NOT NULL DEFAULT '',
			`cart_json` MEDIUMTEXT NOT NULL,
			`total` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`currency_code` VARCHAR(3) NOT NULL DEFAULT 'USD',
			`coupon_code` VARCHAR(20) NOT NULL DEFAULT '',
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`reminder_count` INT(11) NOT NULL DEFAULT 0,
			`order_id` INT(11) NOT NULL DEFAULT 0,
			`created_at` DATETIME NOT NULL,
			`updated_at` DATETIME NOT NULL,
			PRIMARY KEY (`abandoned_id`),
			UNIQUE KEY `token` (`token`),
			KEY `email_status` (`email`, `status`),
			KEY `status_updated` (`status`, `updated_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function getStats(): array {
		$query = $this->db->query("SELECT
			SUM(CASE WHEN `status` = 'pending' THEN 1 ELSE 0 END) AS `pending`,
			SUM(CASE WHEN `status` = 'sent' THEN 1 ELSE 0 END) AS `sent`,
			SUM(CASE WHEN `status` = 'recovered' THEN 1 ELSE 0 END) AS `recovered`,
			COALESCE(SUM(CASE WHEN `status` = 'recovered' THEN `total` ELSE 0 END), 0) AS `recovered_revenue`
			FROM `" . DB_PREFIX . "abandoned_checkout`");

		return $query->row ?: [
			'pending'           => 0,
			'sent'              => 0,
			'recovered'         => 0,
			'recovered_revenue' => 0
		];
	}

	public function getAbandonedCarts(int $limit = 50): array {
		$limit = max(1, min(200, $limit));

		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "abandoned_checkout` ORDER BY `updated_at` DESC LIMIT " . $limit)->rows;
	}

	public function getAbandonedCart(int $abandoned_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "abandoned_checkout` WHERE `abandoned_id` = '" . $abandoned_id . "' LIMIT 1")->row ?: [];
	}

	public function markSent(int $abandoned_id, string $coupon_code = ''): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "abandoned_checkout` SET `status` = 'sent', `reminder_count` = `reminder_count` + 1, `coupon_code` = '" . $this->db->escape($coupon_code) . "', `updated_at` = NOW() WHERE `abandoned_id` = '" . $abandoned_id . "'");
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
