<?php
namespace Opencart\Admin\Model\Extension\Wishlistdiscounts\Module;
/**
 * WishlistDiscounts: archive sync, customer wishlist queries, native coupon creation, and tracking.
 */
class Wishlistdiscounts extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "wishlistdiscounts_archive` (
			`archive_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`customer_id` INT(11) NOT NULL,
			`product_id` INT(11) NOT NULL,
			`product_name` VARCHAR(255) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			`archived_at` DATETIME NULL DEFAULT NULL,
			`status` ENUM('active','archived') NOT NULL DEFAULT 'active',
			PRIMARY KEY (`archive_id`),
			UNIQUE KEY `store_cust_prod` (`store_id`, `customer_id`, `product_id`),
			KEY `store_status` (`store_id`, `status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "wishlistdiscounts_log` (
			`log_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`customer_id` INT(11) NOT NULL,
			`customer_name` VARCHAR(128) NOT NULL DEFAULT '',
			`email` VARCHAR(128) NOT NULL DEFAULT '',
			`items_summary` TEXT NOT NULL,
			`coupon_id` INT(11) NOT NULL,
			`code` VARCHAR(32) NOT NULL,
			`discount_text` VARCHAR(32) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			`date_end` DATE NOT NULL,
			PRIMARY KEY (`log_id`),
			KEY `store_id` (`store_id`),
			KEY `customer_id` (`customer_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function syncStoreWishlists(int $store_id): void {
		$lang_id = (int)$this->config->get('config_language_id');

		$this->db->query("INSERT INTO `" . DB_PREFIX . "wishlistdiscounts_archive`
			(`store_id`, `customer_id`, `product_id`, `product_name`, `date_added`, `archived_at`, `status`)
			SELECT w.`store_id`, w.`customer_id`, w.`product_id`, COALESCE(pd.`name`, CONCAT('#', w.`product_id`)), w.`date_added`, NULL, 'active'
			FROM `" . DB_PREFIX . "customer_wishlist` w
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = w.`product_id` AND pd.`language_id` = '" . $lang_id . "')
			WHERE w.`store_id` = '" . $store_id . "'
			ON DUPLICATE KEY UPDATE `product_name` = VALUES(`product_name`), `date_added` = VALUES(`date_added`), `archived_at` = NULL, `status` = 'active'");

		$this->db->query("UPDATE `" . DB_PREFIX . "wishlistdiscounts_archive` a
			LEFT JOIN `" . DB_PREFIX . "customer_wishlist` w ON (w.`store_id` = a.`store_id` AND w.`customer_id` = a.`customer_id` AND w.`product_id` = a.`product_id`)
			SET a.`status` = 'archived', a.`archived_at` = COALESCE(a.`archived_at`, NOW())
			WHERE a.`store_id` = '" . $store_id . "' AND a.`status` = 'active' AND w.`product_id` IS NULL");
	}

	public function getCustomerWishlists(int $store_id, string $status, string $token): array {
		$status = $status === 'archived' ? 'archived' : 'active';

		$rows = $this->db->query("SELECT a.*, c.`firstname`, c.`lastname`, c.`email`, c.`language_id`, p.`price`
			FROM `" . DB_PREFIX . "wishlistdiscounts_archive` a
			INNER JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = a.`customer_id`)
			LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = a.`product_id`)
			WHERE a.`store_id` = '" . $store_id . "' AND a.`status` = '" . $this->db->escape($status) . "'
			ORDER BY a.`date_added` DESC, a.`archive_id` DESC")->rows;

		$grouped = [];
		$currency = (string)$this->config->get('config_currency');

		foreach ($rows as $r) {
			$cid = (int)$r['customer_id'];
			if (!isset($grouped[$cid])) {
				$grouped[$cid] = [
					'customer_id'   => $cid,
					'customer_name' => trim($r['firstname'] . ' ' . $r['lastname']),
					'firstname'     => $r['firstname'],
					'lastname'      => $r['lastname'],
					'email'         => $r['email'],
					'latest_date'   => $r['date_added'],
					'items'         => []
				];
			}

			$grouped[$cid]['items'][] = [
				'product_id'  => (int)$r['product_id'],
				'name'        => html_entity_decode((string)$r['product_name'], ENT_QUOTES, 'UTF-8'),
				'price'       => $r['price'] !== null ? $this->currency->format((float)$r['price'], $currency) : '',
				'date_added'  => $r['date_added'],
				'archived_at' => $r['archived_at']
			];
		}

		return array_values($grouped);
	}

	public function getCustomerWithWishlist(int $store_id, int $customer_id): array {
		$customer = $this->db->query("SELECT `customer_id`, `firstname`, `lastname`, `email`, `language_id` FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . $customer_id . "'")->row;
		if (!$customer) {
			return [];
		}

		$items = $this->db->query("SELECT `product_id`, `product_name`, `date_added` FROM `" . DB_PREFIX . "wishlistdiscounts_archive`
			WHERE `store_id` = '" . $store_id . "' AND `customer_id` = '" . $customer_id . "' AND `status` = 'active'
			ORDER BY `date_added` DESC")->rows;

		if (!$items) {
			$items = $this->db->query("SELECT `product_id`, `product_name`, `date_added` FROM `" . DB_PREFIX . "wishlistdiscounts_archive`
				WHERE `store_id` = '" . $store_id . "' AND `customer_id` = '" . $customer_id . "'
				ORDER BY `date_added` DESC LIMIT 20")->rows;
		}

		$names = [];
		$lines = [];
		$product_ids = [];
		foreach ($items as $it) {
			$name = html_entity_decode((string)$it['product_name'], ENT_QUOTES, 'UTF-8');
			$names[] = $name;
			$lines[] = '- ' . $name . ' (added ' . date('Y-m-d', strtotime($it['date_added'])) . ')';
			$product_ids[] = (int)$it['product_id'];
		}

		$customer['items_summary'] = implode(', ', $names);
		$customer['items_lines'] = $lines ? implode("\n", $lines) : '- Wishlist items';
		$customer['product_ids'] = array_values(array_unique(array_filter($product_ids)));

		return $customer;
	}

	public function createWishlistCoupon(int $store_id, array $customer, array $override, string $discount_text): array {
		$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$override['prefix']));
		if ($prefix === '') {
			$prefix = 'WISH';
		}

		do {
			$code = substr($prefix, 0, 10) . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		$type = $override['discount_type'] === 'F' ? 'F' : 'P';
		$discount = max(0.01, (float)$override['discount']);
		$min_total = max(0, (float)$override['min_total']);
		$days = max(1, (int)$override['valid_days']);
		$logged = !empty($override['logged_only']) ? 1 : 0;
		$date_end = date('Y-m-d', strtotime('+' . $days . ' days'));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = '" . $this->db->escape('Wishlist #' . (int)$customer['customer_id']) . "',
			`code` = '" . $this->db->escape($code) . "',
			`type` = '" . $type . "',
			`discount` = '" . $discount . "',
			`logged` = '" . $logged . "',
			`shipping` = '0',
			`total` = '" . $min_total . "',
			`date_start` = CURDATE(),
			`date_end` = '" . $this->db->escape($date_end) . "',
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		$coupon_id = (int)$this->db->getLastId();

		$this->db->query("INSERT INTO `" . DB_PREFIX . "wishlistdiscounts_log` SET
			`store_id` = '" . $store_id . "',
			`customer_id` = '" . (int)$customer['customer_id'] . "',
			`customer_name` = '" . $this->db->escape(trim($customer['firstname'] . ' ' . $customer['lastname'])) . "',
			`email` = '" . $this->db->escape((string)$customer['email']) . "',
			`items_summary` = '" . $this->db->escape((string)$customer['items_summary']) . "',
			`coupon_id` = '" . $coupon_id . "',
			`code` = '" . $this->db->escape($code) . "',
			`discount_text` = '" . $this->db->escape($discount_text) . "',
			`date_added` = NOW(),
			`date_end` = '" . $this->db->escape($date_end) . "'");

		return ['coupon_id' => $coupon_id, 'code' => $code, 'date_end' => $date_end];
	}

	public function getTrackingStats(int $store_id): array {
		$rows = $this->db->query("SELECT l.*,
			(SELECT COUNT(*) FROM `" . DB_PREFIX . "coupon_history` ch WHERE ch.`coupon_id` = l.`coupon_id`) AS `used_count`,
			(SELECT GROUP_CONCAT(ch.`order_id` ORDER BY ch.`coupon_history_id` DESC SEPARATOR ', ') FROM `" . DB_PREFIX . "coupon_history` ch WHERE ch.`coupon_id` = l.`coupon_id`) AS `used_orders`
			FROM `" . DB_PREFIX . "wishlistdiscounts_log` l
			WHERE l.`store_id` = '" . $store_id . "'
			ORDER BY l.`log_id` DESC LIMIT 200")->rows;

		$sent = count($rows);
		$used = 0;
		foreach ($rows as $r) {
			if ((int)$r['used_count'] > 0) {
				$used++;
			}
		}

		return [
			'summary' => [
				'sent' => $sent,
				'used' => $used,
				'rate' => $sent > 0 ? round(($used / $sent) * 100, 1) : 0
			],
			'rows' => $rows
		];
	}
}
