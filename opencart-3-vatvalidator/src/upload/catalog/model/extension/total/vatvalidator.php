<?php
/**
 * VatValidator Order Total Model for OpenCart 3.0.x.
 */
class ModelExtensionTotalVatvalidator extends Model {
	public function getTotal($total): void {
		if (!(int)$this->config->get('total_vatvalidator_status')) {
			return;
		}
		$vat = $this->session->data['vatvalidator_data'] ?? null;
		if (!is_array($vat) || empty($vat['vat_number'])) {
			return;
		}
		$home = strtoupper(trim((string)$this->config->get('total_vatvalidator_home_country')));
		if ($home !== '' && strtoupper((string)$vat['country_code']) === $home) {
			return;
		}

		$taxSum = 0.0;
		foreach ($total['taxes'] as $amt) {
			if ($amt > 0) {
				$taxSum += (float)$amt;
			}
		}

		$deduction = 0.0;
		if ($taxSum > 0) {
			$deduction = $taxSum;
			$total['taxes'] = array();
		} else {
			$rate = (float)$this->config->get('total_vatvalidator_exempt_rate');
			if ($rate > 0) {
				$deduction = round(min($total['total'], $this->cart->getSubTotal() * ($rate / 100)), 4);
			}
		}

		$label = 'B2B VAT Reverse-Charge (' . $vat['vat_number'] . ')';
		if ($deduction > 0) {
			$total['totals'][] = array(
				'code'       => 'vatvalidator',
				'title'      => $label,
				'value'      => -$deduction,
				'sort_order' => (int)$this->config->get('total_vatvalidator_sort_order')
			);
			$total['total'] = max(0.0, $total['total'] - $deduction);
			$this->session->data['vatvalidator_data']['exempted_amount'] = $deduction;
		} else {
			$total['totals'][] = array(
				'code'       => 'vatvalidator',
				'title'      => $label . ' [Verified]',
				'value'      => 0.0,
				'sort_order' => (int)$this->config->get('total_vatvalidator_sort_order')
			);
			$this->session->data['vatvalidator_data']['exempted_amount'] = 0.0;
		}
	}
}
