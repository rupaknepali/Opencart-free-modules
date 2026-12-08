<?php
namespace Opencart\Catalog\Model\Extension\Primemember\Total;
use Opencart\System\Library\Extension\Primemember\Membership;
/**
 * Prime member discount line in the cart and order totals.
 */
class Primemember extends \Opencart\System\Engine\Model {
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		$membership = new Membership($this->registry);

		if (!$membership->isActive((int)$this->customer->getId())) {
			return;
		}

		$products = $this->cart->getProducts();
		$discounts = $membership->discounts($products);

		if (!$discounts) {
			return;
		}

		$discount_total = 0.0;

		foreach ($products as $product) {
			$discount = $discounts[$product['cart_id']] ?? 0;

			if (!$discount) {
				continue;
			}

			// Take the tax on the discounted amount off too, like the core coupon does.
			if ($product['tax_class_id']) {
				foreach ($this->tax->getRates($discount, $product['tax_class_id']) as $tax_rate) {
					if ($tax_rate['type'] == 'P') {
						$tax_rate_id = (int)$tax_rate['tax_rate_id'];

						if (!isset($taxes[$tax_rate_id])) {
							$taxes[$tax_rate_id] = 0.0;
						}

						$taxes[$tax_rate_id] -= (float)$tax_rate['amount'];
					}
				}
			}

			$discount_total += $discount;
		}

		$discount_total = min($discount_total, $total);

		if ($discount_total > 0) {
			$this->load->language('extension/primemember/total/primemember', 'primemember');

			$totals[] = [
				'extension'  => 'primemember',
				'code'       => 'primemember',
				'title'      => html_entity_decode((string)$this->config->get('total_primemember_title'), ENT_QUOTES, 'UTF-8') ?: $this->language->get('primemember_heading_title'),
				'value'      => -$discount_total,
				'sort_order' => (int)$this->config->get('total_primemember_sort_order')
			];

			$total -= $discount_total;
		}
	}
}
