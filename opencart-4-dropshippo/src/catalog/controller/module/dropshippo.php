<?php
namespace Opencart\Catalog\Controller\Extension\Dropshippo\Module;
/**
 * DropshipPO Catalog Event Handler: generates per-supplier POs idempotently on qualifying orders.
 */
class Dropshippo extends \Opencart\System\Engine\Controller {
	public function routeOrder(string &$route, array &$args): void {
		if (!(int)$this->config->get('module_dropshippo_status')) {
			return;
		}
		$orderId = (int)($args[0] ?? 0);
		$orderStatusId = (int)($args[1] ?? 0);
		if ($orderId <= 0 || $orderStatusId <= 0) {
			return;
		}
		$allowed = array_map('intval', (array)$this->config->get('module_dropshippo_trigger_statuses'));
		if (!in_array($orderStatusId, $allowed, true)) {
			return;
		}

		$this->load->model('checkout/order');
		$products = $this->model_checkout_order->getProducts($orderId);
		if (!$products) {
			return;
		}

		$grouped = [];
		foreach ($products as $op) {
			$pid = (int)$op['product_id'];
			$map = $this->db->query("SELECT dp.*, s.status AS sup_status FROM `" . DB_PREFIX . "dropshippo_product` dp INNER JOIN `" . DB_PREFIX . "dropshippo_supplier` s ON (s.supplier_id = dp.supplier_id AND s.status = '1') WHERE dp.product_id = '" . $pid . "' LIMIT 1")->row;
			if (!$map) {
				continue;
			}
			$sid = (int)$map['supplier_id'];
			$qty = max(1, (int)$op['quantity']);
			$lineCost = round((float)$map['cost'] * $qty, 4);
			$grouped[$sid]['items'][] = [
				'product_id'   => $pid,
				'name'         => (string)$op['name'],
				'supplier_sku' => (string)$map['supplier_sku'],
				'quantity'     => $qty,
				'unit_cost'    => (float)$map['cost']
			];
			$grouped[$sid]['cost'] = ($grouped[$sid]['cost'] ?? 0.0) + $lineCost;
		}

		$prefix = trim((string)$this->config->get('module_dropshippo_po_prefix')) ?: 'PO-';
		foreach ($grouped as $sid => $data) {
			$dup = $this->db->query("SELECT `po_id` FROM `" . DB_PREFIX . "dropshippo_po` WHERE `order_id` = '" . $orderId . "' AND `supplier_id` = '" . (int)$sid . "' LIMIT 1")->row;
			if ($dup) {
				continue;
			}
			$poNum = $prefix . $orderId . '-' . (int)$sid;
			$this->db->query("INSERT INTO `" . DB_PREFIX . "dropshippo_po` SET
				`po_number` = '" . $this->db->escape($poNum) . "',
				`order_id` = '" . $orderId . "',
				`supplier_id` = '" . (int)$sid . "',
				`items_json` = '" . $this->db->escape(json_encode($data['items'])) . "',
				`total_cost` = '" . (float)$data['cost'] . "',
				`status` = 'Pending',
				`date_added` = NOW()");
		}
	}
}
