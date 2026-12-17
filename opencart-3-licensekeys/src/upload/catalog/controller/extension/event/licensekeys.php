<?php
/**
 * LicenseKeys Catalog Events for OpenCart 3.0.x.
 */
class ControllerExtensionEventLicensekeys extends Controller {
	public function assign(&$route, &$args, &$output = null): void {
		if (!(int)$this->config->get('module_licensekeys_status')) {
			return;
		}
		$orderId = (int)($args[0] ?? 0);
		$orderStatusId = (int)($args[1] ?? 0);
		if ($orderId <= 0 || $orderStatusId <= 0) {
			return;
		}

		$allowed = array_map('intval', (array)$this->config->get('module_licensekeys_order_statuses'));
		if (!in_array($orderStatusId, $allowed, true)) {
			return;
		}

		$this->load->model('checkout/order');
		$orderInfo = $this->model_checkout_order->getOrder($orderId);
		if (!$orderInfo) {
			return;
		}

		$products = $this->db->query("SELECT `product_id`, `quantity` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $orderId . "'")->rows;
		foreach ($products as $op) {
			$productId = (int)$op['product_id'];
			$needed = max(0, (int)$op['quantity']);
			if ($productId <= 0 || $needed <= 0) {
				continue;
			}
			$existingQ = $this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "licensekeys_key` WHERE `order_id` = '" . $orderId . "' AND `product_id` = '" . $productId . "' AND `status` = '1'");
			$already = (int)($existingQ->row['cnt'] ?? 0);
			$toAssign = $needed - $already;
			if ($toAssign <= 0) {
				continue;
			}
			$avail = $this->db->query("SELECT `key_id` FROM `" . DB_PREFIX . "licensekeys_key` WHERE `product_id` = '" . $productId . "' AND `status` = '0' ORDER BY `key_id` ASC LIMIT " . $toAssign);
			foreach ($avail->rows as $row) {
				$this->db->query("UPDATE `" . DB_PREFIX . "licensekeys_key` SET
					`order_id` = '" . $orderId . "',
					`customer_id` = '" . (int)$orderInfo['customer_id'] . "',
					`email` = '" . $this->db->escape((string)$orderInfo['email']) . "',
					`status` = '1',
					`date_assigned` = NOW()
					WHERE `key_id` = '" . (int)$row['key_id'] . "' AND `status` = '0'");
			}
		}
	}

	private function getAssignedKeys(int $orderId): array {
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT lk.license_key, pd.name AS product_name
			FROM `" . DB_PREFIX . "licensekeys_key` lk
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = lk.product_id AND pd.language_id = '" . $langId . "')
			WHERE lk.order_id = '" . $orderId . "' AND lk.status = '1'
			ORDER BY lk.key_id ASC")->rows;
	}

	public function orderMail(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('module_licensekeys_status') || !(int)$this->config->get('module_licensekeys_show_email')) {
			return;
		}
		$orderId = (int)($data['order_id'] ?? 0);
		if ($orderId <= 0) {
			return;
		}
		$keys = $this->getAssignedKeys($orderId);
		if (!$keys) {
			return;
		}
		$block = '<div style="margin:18px 0;padding:14px;border:1px solid #d0d7de;background:#f6f8fa;"><h3 style="margin:0 0 8px 0;">Your Digital License Keys</h3><ul style="margin:0;">';
		foreach ($keys as $k) {
			$block .= '<li><strong>' . htmlspecialchars((string)$k['product_name'], ENT_QUOTES, 'UTF-8') . ':</strong> <code>' . htmlspecialchars((string)$k['license_key'], ENT_QUOTES, 'UTF-8') . '</code></li>';
		}
		$block .= '</ul></div>';
		$output .= $block;
	}

	public function accountOrder(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('module_licensekeys_status') || !(int)$this->config->get('module_licensekeys_show_account')) {
			return;
		}
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$keys = $this->getAssignedKeys($orderId);
		if (!$keys) {
			return;
		}
		$card = '<div id="licensekeys-order-card" class="panel panel-success">'
			. '<div class="panel-heading"><h3 class="panel-title"><i class="fa fa-key"></i> Your Digital License &amp; Serial Keys</h3></div>'
			. '<table class="table table-bordered"><thead><tr><th>Product</th><th>License Key</th></tr></thead><tbody>';
		foreach ($keys as $k) {
			$card .= '<tr><td>' . htmlspecialchars((string)$k['product_name'], ENT_QUOTES, 'UTF-8') . '</td><td><code>' . htmlspecialchars((string)$k['license_key'], ENT_QUOTES, 'UTF-8') . '</code></td></tr>';
		}
		$card .= '</tbody></table></div>';
		$output = preg_replace('/(<div class="table-responsive">)/i', $card . '$1', $output, 1);
		if (strpos($output, 'licensekeys-order-card') === false) {
			$output .= $card;
		}
	}
}
