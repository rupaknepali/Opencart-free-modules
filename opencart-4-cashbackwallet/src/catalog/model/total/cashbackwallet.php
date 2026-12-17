<?php
namespace Opencart\Catalog\Model\Extension\Cashbackwallet\Total;
/**
 * CashbackWallet Order Total Model (OC4): applies logged-in wallet balance when enabled.
 */
class Cashbackwallet extends \Opencart\System\Engine\Model {
	public function getBalance(int $customerId): float {
		if ($customerId <= 0) {
			return 0.0;
		}
		$row = $this->db->query("SELECT COALESCE(SUM(`amount`), 0) AS bal FROM `" . DB_PREFIX . "cashbackwallet_tx` WHERE `customer_id` = '" . $customerId . "'")->row;
		return max(0.0, round((float)($row['bal'] ?? 0), 4));
	}

	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (!(int)$this->config->get('total_cashbackwallet_status') || !$this->customer->isLogged() || empty($this->session->data['cashbackwallet_use']) || $total <= 0) {
			unset($this->session->data['cashbackwallet_applied']);
			return;
		}
		$bal = $this->getBalance((int)$this->customer->getId());
		if ($bal <= 0) {
			unset($this->session->data['cashbackwallet_use'], $this->session->data['cashbackwallet_applied']);
			return;
		}
		$deduct = round(min($total, $bal), 4);
		if ($deduct <= 0) {
			return;
		}
		$totals[] = [
			'extension'  => 'cashbackwallet',
			'code'       => 'cashbackwallet',
			'title'      => 'Store Cashback Wallet Credit',
			'value'      => -$deduct,
			'sort_order' => (int)$this->config->get('total_cashbackwallet_sort_order')
		];
		$total = max(0.0, $total - $deduct);
		$this->session->data['cashbackwallet_applied'] = $deduct;
	}
}
