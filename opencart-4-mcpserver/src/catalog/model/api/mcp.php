<?php
namespace Opencart\Catalog\Model\Extension\Mcpserver\Api;

/**
 * Catalog model for MCP Server: rate limiting, audit logging, and commerce tool queries.
 */
class Mcp extends \Opencart\System\Engine\Model {
	/**
	 * Increment and check per-minute rate limit for an IP address.
	 */
	public function checkRateLimit(string $ip, int $limit): bool {
		$ip_hash = hash('sha256', $ip);
		$window_start = (int)(floor(time() / 60) * 60);

		// Clean up windows older than 5 minutes to keep table small
		$cutoff = $window_start - 300;
		$this->db->query("DELETE FROM `" . DB_PREFIX . "mcp_rate_limit` WHERE `window_start` < '" . (int)$cutoff . "'");

		$this->db->query("INSERT INTO `" . DB_PREFIX . "mcp_rate_limit` SET `ip_hash` = '" . $this->db->escape($ip_hash) . "', `window_start` = '" . $window_start . "', `hits` = 1 ON DUPLICATE KEY UPDATE `hits` = `hits` + 1");

		$query = $this->db->query("SELECT `hits` FROM `" . DB_PREFIX . "mcp_rate_limit` WHERE `ip_hash` = '" . $this->db->escape($ip_hash) . "' AND `window_start` = '" . $window_start . "'");

		$hits = $query->num_rows ? (int)$query->row['hits'] : 1;

		return $hits <= $limit;
	}

	/**
	 * Record an MCP request/tool call in the audit log.
	 */
	public function logRequest(string $tool_name, string $ip, int $status_code, string $summary): void {
		$tool_name = substr($tool_name, 0, 64);
		$ip = substr($ip, 0, 45);
		$summary = substr($summary, 0, 255);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "mcp_audit_log` SET `tool_name` = '" . $this->db->escape($tool_name) . "', `ip` = '" . $this->db->escape($ip) . "', `status_code` = '" . (int)$status_code . "', `request_summary` = '" . $this->db->escape($summary) . "', `created_at` = NOW()");
	}

	/**
	 * Search active products by name, model, or SKU.
	 */
	public function searchProducts(string $query_text, int $limit = 20): array {
		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');
		$limit = max(1, min(100, $limit));

		$sql = "SELECT p.`product_id`, p.`model` AS `sku`, p.`model`, pd.`name`, p.`price`, p.`quantity`, ss.`name` AS `stock_status`
			FROM `" . DB_PREFIX . "product` p
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . $language_id . "')
			INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p.`product_id` = p2s.`product_id` AND p2s.`store_id` = '" . $store_id . "')
			LEFT JOIN `" . DB_PREFIX . "stock_status` ss ON (p.`stock_status_id` = ss.`stock_status_id` AND ss.`language_id` = '" . $language_id . "')
			WHERE p.`status` = '1'";

		$query_text = trim($query_text);
		if ($query_text !== '') {
			$like = '%' . $this->db->escape(strtolower($query_text)) . '%';
			$sql .= " AND (LOWER(pd.`name`) LIKE '" . $like . "' OR LOWER(p.`model`) LIKE '" . $like . "')";
		}

		$sql .= " ORDER BY pd.`name` ASC LIMIT " . $limit;

		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * Get full product details, options, and attributes by product_id or sku.
	 */
	public function getProduct(int $product_id, string $sku = ''): array {
		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');

		$sql = "SELECT p.`product_id`, p.`model` AS `sku`, p.`model`, pd.`name`, pd.`description`, p.`price`, p.`quantity`, p.`image`, m.`name` AS `manufacturer`, ss.`name` AS `stock_status`
			FROM `" . DB_PREFIX . "product` p
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . $language_id . "')
			INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p.`product_id` = p2s.`product_id` AND p2s.`store_id` = '" . $store_id . "')
			LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (p.`manufacturer_id` = m.`manufacturer_id`)
			LEFT JOIN `" . DB_PREFIX . "stock_status` ss ON (p.`stock_status_id` = ss.`stock_status_id` AND ss.`language_id` = '" . $language_id . "')
			WHERE p.`status` = '1'";

		if ($product_id > 0) {
			$sql .= " AND p.`product_id` = '" . $product_id . "'";
		} elseif ($sku !== '') {
			$sql .= " AND p.`model` = '" . $this->db->escape($sku) . "'";
		} else {
			return [];
		}

		$sql .= " LIMIT 1";

		$query = $this->db->query($sql);

		if (!$query->num_rows) {
			return [];
		}

		$product = $query->row;
		$pid = (int)$product['product_id'];

		// Options
		$opt_query = $this->db->query("SELECT po.`product_option_id`, po.`required`, od.`name` AS `option_name`, ovd.`name` AS `value_name`, pov.`quantity`, pov.`price`, pov.`price_prefix`
			FROM `" . DB_PREFIX . "product_option` po
			INNER JOIN `" . DB_PREFIX . "option_description` od ON (po.`option_id` = od.`option_id` AND od.`language_id` = '" . $language_id . "')
			LEFT JOIN `" . DB_PREFIX . "product_option_value` pov ON (po.`product_option_id` = pov.`product_option_id`)
			LEFT JOIN `" . DB_PREFIX . "option_value_description` ovd ON (pov.`option_value_id` = ovd.`option_value_id` AND ovd.`language_id` = '" . $language_id . "')
			WHERE po.`product_id` = '" . $pid . "'
			ORDER BY po.`product_option_id` ASC, pov.`product_option_value_id` ASC");

		$options = [];
		foreach ($opt_query->rows as $row) {
			$po_id = (int)$row['product_option_id'];
			if (!isset($options[$po_id])) {
				$options[$po_id] = [
					'name'     => $row['option_name'],
					'required' => (bool)$row['required'],
					'values'   => []
				];
			}
			if ($row['value_name'] !== null) {
				$options[$po_id]['values'][] = [
					'name'         => $row['value_name'],
					'quantity'     => (int)$row['quantity'],
					'price_prefix' => $row['price_prefix'],
					'price'        => (float)$row['price']
				];
			}
		}
		$product['options'] = array_values($options);

		// Attributes
		$attr_query = $this->db->query("SELECT ad.`name`, pa.`text`
			FROM `" . DB_PREFIX . "product_attribute` pa
			INNER JOIN `" . DB_PREFIX . "attribute_description` ad ON (pa.`attribute_id` = ad.`attribute_id` AND ad.`language_id` = '" . $language_id . "')
			WHERE pa.`product_id` = '" . $pid . "' AND pa.`language_id` = '" . $language_id . "'");

		$product['attributes'] = $attr_query->rows;

		return $product;
	}

	/**
	 * Check live stock for an array of product IDs.
	 */
	public function checkStock(array $product_ids): array {
		$ids = array_values(array_unique(array_filter(array_map('intval', $product_ids), fn($id) => $id > 0)));
		if (!$ids) {
			return [];
		}

		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');

		$query = $this->db->query("SELECT p.`product_id`, p.`sku`, pd.`name`, p.`quantity`, p.`status`, ss.`name` AS `stock_status`
			FROM `" . DB_PREFIX . "product` p
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . $language_id . "')
			INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p.`product_id` = p2s.`product_id` AND p2s.`store_id` = '" . $store_id . "')
			LEFT JOIN `" . DB_PREFIX . "stock_status` ss ON (p.`stock_status_id` = ss.`stock_status_id` AND ss.`language_id` = '" . $language_id . "')
			WHERE p.`product_id` IN (" . implode(',', $ids) . ")");

		return $query->rows;
	}

	/**
	 * Look up order status requiring both order_id and matching customer email.
	 */
	public function getOrderStatus(int $order_id, string $email): array {
		$language_id = (int)$this->config->get('config_language_id');
		$email = strtolower(trim($email));

		if ($order_id <= 0 || $email === '') {
			return [];
		}

		$query = $this->db->query("SELECT o.`order_id`, o.`email`, o.`total`, o.`currency_code`, o.`currency_value`, o.`tracking`, o.`date_added`, o.`date_modified`, os.`name` AS `order_status`
			FROM `" . DB_PREFIX . "order` o
			LEFT JOIN `" . DB_PREFIX . "order_status` os ON (o.`order_status_id` = os.`order_status_id` AND os.`language_id` = '" . $language_id . "')
			WHERE o.`order_id` = '" . $order_id . "' AND o.`order_status_id` > 0
			LIMIT 1");

		if (!$query->num_rows) {
			return [];
		}

		$order = $query->row;
		$stored_email = strtolower(trim((string)$order['email']));

		if ($stored_email === '' || !hash_equals($stored_email, $email)) {
			return [];
		}

		return [
			'order_id'      => (int)$order['order_id'],
			'order_status'  => (string)($order['order_status'] ?? 'Unknown'),
			'tracking'      => (string)($order['tracking'] ?? ''),
			'total'         => (float)$order['total'],
			'currency_code' => (string)$order['currency_code'],
			'date_added'    => (string)$order['date_added'],
			'date_modified' => (string)$order['date_modified']
		];
	}

	/**
	 * Fetch active product data for building a verified cart link summary.
	 */
	public function getProductsByIds(array $product_ids): array {
		$ids = array_values(array_unique(array_filter(array_map('intval', $product_ids), fn($id) => $id > 0)));
		if (!$ids) {
			return [];
		}

		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');

		$query = $this->db->query("SELECT p.`product_id`, p.`sku`, pd.`name`, p.`price`, p.`quantity`
			FROM `" . DB_PREFIX . "product` p
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . $language_id . "')
			INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p.`product_id` = p2s.`product_id` AND p2s.`store_id` = '" . $store_id . "')
			WHERE p.`status` = '1' AND p.`product_id` IN (" . implode(',', $ids) . ")");

		$indexed = [];
		foreach ($query->rows as $row) {
			$indexed[(int)$row['product_id']] = $row;
		}

		return $indexed;
	}
}
