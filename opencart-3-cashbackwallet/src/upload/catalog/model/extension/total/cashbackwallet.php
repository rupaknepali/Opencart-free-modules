<?php
/**
 * CashbackWallet Order Total Model for OpenCart 3.0.x.
 */
class ModelExtensionTotalCashbackwallet extends Model {
	public function getBalance(int $customerId): float {
		if ($customerId <= 0) return 0.0;
		$row = $this->db->query("SELECT COALESCE(SUM(`amount`), 0) AS bal FROM `" . DB_PREFIX . "cashbackwallet_tx` WHERE `customer_id` = '" . $customerId . "'")->row;
		return max(0.0, round((float)($row['bal'] ?? 0), 4));
	}

	public function getTotal($total): void {
		if (!(int)$this->config->get('total_cashbackwallet_status') || !$this->customer->isLogged() || empty($this->session->data['cashbackwallet_use']) || $total['total'] <= 0) {
			unset($this->session->data['cashbackwallet_applied']);
			return;
		}
		$bal = $this->getBalance((int)$this->customer->getId());
		if ($bal <= 0) {
			unset($this->session->data['cashbackwallet_use'], $this->session->data['cashbackwallet_applied']);
			return;
		}
		$deduct = round(min($total['total'], $bal), 4);
		if ($deduct <= 0) return;

		$total['totals'][] = array('code' => 'cashbackwallet', 'title' => 'Store Cashback Wallet Credit', 'value' => -$deduct, 'sort_order' => (int)$this->config->get('total_cashbackwallet_sort_order'));
		$total['total'] = max(0.0, $total['total'] - $deduct);
		$this->session->data['cashbackwallet_applied'] = $deduct;
	}
}
