<?php
namespace Opencart\Catalog\Model\Extension\Vatvalidator\Total;
/**
 * VatValidator Order Total Model: deducts VAT / reverse-charge relief when session holds a validated EU VAT ID.
 */
class Vatvalidator extends \Opencart\System\Engine\Model {
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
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
		foreach ($taxes as $amt) {
			if ($amt > 0) {
				$taxSum += (float)$amt;
			}
		}

		$deduction = 0.0;
		if ($taxSum > 0) {
			$deduction = $taxSum;
			$taxes = [];
		} else {
			$rate = (float)$this->config->get('total_vatvalidator_exempt_rate');
			if ($rate > 0) {
				$deduction = round(min($total, $this->cart->getSubTotal() * ($rate / 100)), 4);
			}
		}

		$label = 'B2B VAT Reverse-Charge (' . $vat['vat_number'] . ')';
		if ($deduction > 0) {
			$totals[] = [
				'extension'  => 'vatvalidator',
				'code'       => 'vatvalidator',
				'title'      => $label,
				'value'      => -$deduction,
				'sort_order' => (int)$this->config->get('total_vatvalidator_sort_order')
			];
			$total = max(0.0, $total - $deduction);
			$this->session->data['vatvalidator_data']['exempted_amount'] = $deduction;
		} else {
			$totals[] = [
				'extension'  => 'vatvalidator',
				'code'       => 'vatvalidator',
				'title'      => $label . ' [Verified]',
				'value'      => 0.0,
				'sort_order' => (int)$this->config->get('total_vatvalidator_sort_order')
			];
			$this->session->data['vatvalidator_data']['exempted_amount'] = 0.0;
		}
	}
}
