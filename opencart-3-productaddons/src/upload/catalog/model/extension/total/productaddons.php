<?php
/**
 * ProductAddons Order Total Model for OpenCart 3.0.x.
 */
class ModelExtensionTotalProductaddons extends Model {
	public function getTotal($total): void {
		if (!(int)$this->config->get('total_productaddons_status')) { unset($this->session->data['productaddons_pending']); return; }
		$cartSelections = (array)($this->session->data['productaddons_cart'] ?? array());
		$cartProducts = $this->cart->getProducts();
		if (!$cartSelections || !$cartProducts) { unset($this->session->data['productaddons_pending']); return; }

		$qtyByPid = array();
		foreach ($cartProducts as $cp) $qtyByPid[(int)$cp['product_id']] = ($qtyByPid[(int)$cp['product_id']] ?? 0) + max(1, (int)$cp['quantity']);

		$addonFee = 0.0; $pendingRows = array();
		$addonDefs = $this->db->query("SELECT * FROM `" . DB_PREFIX . "productaddons_addon` WHERE `status` = '1'")->rows;
		$byId = array();
		foreach ($addonDefs as $ad) $byId[(int)$ad['addon_id']] = $ad;

		foreach ($cartSelections as $pid => $selectedMap) {
			$pid = (int)$pid;
			if (!isset($qtyByPid[$pid]) || !is_array($selectedMap)) continue;
			$qty = $qtyByPid[$pid];
			foreach ($selectedMap as $addonId => $entered) {
				$def = $byId[(int)$addonId] ?? null;
				if (!$def) continue;
				if ((int)$def['depends_on_id'] > 0 && empty($selectedMap[(int)$def['depends_on_id']])) continue;
				$val = trim((string)$entered);
				if ($val === '' || $val === '0' || ($def['type'] === 'checkbox' && strtoupper($val) !== 'YES' && $val !== '1')) continue;
				$base = (float)$def['fee_amount']; $fee = 0.0;
				if ($def['fee_mode'] === 'flat') $fee = $base;
				elseif ($def['fee_mode'] === 'per_unit') $fee = $base * $qty;
				elseif ($def['fee_mode'] === 'per_char') $fee = $base * mb_strlen(preg_replace('/\s+/', '', $val));
				$fee = round($fee, 4); $addonFee += $fee;
				$pendingRows[] = array('product_id' => $pid, 'title' => (string)$def['title'], 'entered_value' => $val, 'fee_mode' => (string)$def['fee_mode'], 'calculated_fee' => $fee);
			}
		}

		$this->session->data['productaddons_pending'] = $pendingRows;
		if ($addonFee > 0) {
			$total['totals'][] = array('code' => 'productaddons', 'title' => 'Custom Add-Ons & Setup Fees (' . count($pendingRows) . ')', 'value' => $addonFee, 'sort_order' => (int)$this->config->get('total_productaddons_sort_order'));
			$total['total'] += $addonFee;
		}
	}
}
