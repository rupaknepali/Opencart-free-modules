<?php
/**
 * DropshipPO Catalog Event Handler for OpenCart 3.0.x.
 */
class ControllerExtensionModuleDropshippo extends Controller {
	public function routeOrder(&$route, &$args): void {
		if (!(int)$this->config->get('module_dropshippo_status')) return;
		$orderId = (int)($args[0] ?? 0);
		$orderStatusId = (int)($args[1] ?? 0);
		if ($orderId <= 0 || $orderStatusId <= 0) return;
		$allowed = array_map('intval', (array)$this->config->get('module_dropshippo_trigger_statuses'));
		if (!in_array($orderStatusId, $allowed, true)) return;

		$products = $this->db->query("SELECT `product_id`, `name`, `quantity` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $orderId . "'")->rows;
		if (!$products) return;

		$grouped = array();
		foreach ($products as $op) {
			$pid = (int)$op['product_id'];
			$map = $this->db->query("SELECT dp.*, s.status AS sup_status FROM `" . DB_PREFIX . "dropshippo_product` dp INNER JOIN `" . DB_PREFIX . "dropshippo_supplier` s ON (s.supplier_id = dp.supplier_id AND s.status = '1') WHERE dp.product_id = '" . $pid . "' LIMIT 1")->row;
			if (!$map) continue;
			$sid = (int)$map['supplier_id'];
			$qty = max(1, (int)$op['quantity']);
			$grouped[$sid]['items'][] = array('product_id' => $pid, 'name' => (string)$op['name'], 'supplier_sku' => (string)$map['supplier_sku'], 'quantity' => $qty, 'unit_cost' => (float)$map['cost']);
			$grouped[$sid]['cost'] = ($grouped[$sid]['cost'] ?? 0.0) + round((float)$map['cost'] * $qty, 4);
		}

		$prefix = trim((string)$this->config->get('module_dropshippo_po_prefix')) ?: 'PO-';
		foreach ($grouped as $sid => $data) {
			if ($this->db->query("SELECT `po_id` FROM `" . DB_PREFIX . "dropshippo_po` WHERE `order_id` = '" . $orderId . "' AND `supplier_id` = '" . (int)$sid . "' LIMIT 1")->row) continue;
			$poNum = $prefix . $orderId . '-' . (int)$sid;
			$this->db->query("INSERT INTO `" . DB_PREFIX . "dropshippo_po` SET `po_number` = '" . $this->db->escape($poNum) . "', `order_id` = '" . $orderId . "', `supplier_id` = '" . (int)$sid . "', `items_json` = '" . $this->db->escape(json_encode($data['items'])) . "', `total_cost` = '" . (float)$data['cost'] . "', `status` = 'Pending', `date_added` = NOW()");
		}
	}
}
