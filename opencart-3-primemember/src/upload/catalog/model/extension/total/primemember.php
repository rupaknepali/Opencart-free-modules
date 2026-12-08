<?php
require_once(DIR_SYSTEM . 'library/primemember/membership.php');
/**
 * Prime member discount line in the cart and order totals.
 */
class ModelExtensionTotalPrimemember extends Model {
	public function getTotal($total) {
		$membership = new \Primemember\Membership($this->registry);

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
			$discount = isset($discounts[$product['cart_id']]) ? $discounts[$product['cart_id']] : 0;

			if (!$discount) {
				continue;
			}

			// Take the tax on the discounted amount off too, like the core coupon does.
			if ($product['tax_class_id']) {
				foreach ($this->tax->getRates($discount, $product['tax_class_id']) as $tax_rate) {
					if ($tax_rate['type'] == 'P') {
						if (!isset($total['taxes'][$tax_rate['tax_rate_id']])) {
							$total['taxes'][$tax_rate['tax_rate_id']] = 0;
						}

						$total['taxes'][$tax_rate['tax_rate_id']] -= $tax_rate['amount'];
					}
				}
			}

			$discount_total += $discount;
		}

		$discount_total = min($discount_total, $total['total']);

		if ($discount_total > 0) {
			$this->load->language('extension/total/primemember', 'primemember');

			$title = html_entity_decode((string)$this->config->get('total_primemember_title'), ENT_QUOTES, 'UTF-8');

			$total['totals'][] = array(
				'code'       => 'primemember',
				'title'      => $title !== '' ? $title : $this->language->get('primemember')->get('heading_title'),
				'value'      => -$discount_total,
				'sort_order' => (int)$this->config->get('total_primemember_sort_order')
			);

			$total['total'] -= $discount_total;
		}
	}
}
