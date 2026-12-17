<?php
namespace Opencart\Catalog\Model\Extension\Partialpayment\Total;

class Partialpayment extends \Opencart\System\Engine\Model {
	public function isEligible(float $current_total): bool {
		if (!$this->config->get('total_partialpayment_status') || !$this->cart->hasProducts()) {
			return false;
		}
		if ($current_total < (float)$this->config->get('total_partialpayment_min_total') || $current_total <= 0) {
			return false;
		}
		$groups = array_map('intval', (array)$this->config->get('total_partialpayment_customer_groups'));
		if ($groups && !in_array((int)$this->config->get('config_customer_group_id'), $groups, true)) {
			return false;
		}
		return true;
	}

	public function calculateSplit(float $full_total): array {
		$dtype = $this->config->get('total_partialpayment_deposit_type') === 'F' ? 'F' : 'P';
		$dval = (float)$this->config->get('total_partialpayment_deposit_value');

		$deposit = $dtype === 'P' ? round($full_total * ($dval / 100.0), 4) : min($full_total, $dval);
		if ($deposit <= 0 || $deposit >= $full_total) {
			return ['deposit' => $full_total, 'balance' => 0.0];
		}
		return [
			'deposit' => round($deposit, 4),
			'balance' => round($full_total - $deposit, 4)
		];
	}

	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (!$this->isEligible($total)) {
			return;
		}
		$mode = $this->config->get('total_partialpayment_mode') === 'mandatory' ? 'mandatory' : 'optional';
		if ($mode === 'optional' && empty($this->session->data['partialpayment_use'])) {
			return;
		}

		$split = $this->calculateSplit($total);
		if ($split['balance'] <= 0) {
			return;
		}

		$this->load->language('extension/partialpayment/total/partialpayment', 'partialpayment');
		$this->session->data['partialpayment_snapshot'] = [
			'full_total'  => round($total, 4),
			'deposit'     => $split['deposit'],
			'balance_due' => $split['balance']
		];

		$totals[] = [
			'extension'  => 'partialpayment',
			'code'       => 'partialpayment',
			'title'      => $this->language->get('partialpayment_text_balance_due'),
			'value'      => -$split['balance'],
			'sort_order' => (int)$this->config->get('total_partialpayment_sort_order')
		];

		$total = $split['deposit'];
	}
}
