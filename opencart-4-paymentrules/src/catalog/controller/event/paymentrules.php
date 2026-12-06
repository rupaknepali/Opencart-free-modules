<?php
namespace Opencart\Catalog\Controller\Extension\Paymentrules\Event;
/**
 * Payment Method Rules: removes payment methods whose rules don't match the current cart.
 */
class Paymentrules extends \Opencart\System\Engine\Controller {
	/**
	 * Trigger: catalog/model/checkout/payment_method.getMethods/after
	 *
	 * $output is the list of available payment methods, keyed by extension code (cod, bank_transfer, ...).
	 */
	public function filter(string &$route, array &$args, array &$output): void {
		if (!$this->config->get('module_paymentrules_status') || !$output) {
			return;
		}

		$rules = $this->config->get('module_paymentrules_rule');

		if (!is_array($rules) || !$rules) {
			return;
		}

		$cart = $this->cartFacts();

		foreach ($rules as $rule) {
			$code = $rule['payment'] ?? '';

			if (isset($output[$code]) && !$this->matches($rule, $cart)) {
				unset($output[$code]);
			}
		}
	}

	/**
	 * Every condition that is filled in must match. Empty conditions are ignored.
	 */
	private function matches(array $rule, array $cart): bool {
		if (!empty($rule['customer_group']) && !in_array($cart['customer_group_id'], array_map('intval', $rule['customer_group']))) {
			return false;
		}

		if (($rule['total_min'] ?? '') !== '' && $cart['subtotal'] < (float)$rule['total_min']) {
			return false;
		}

		if (($rule['total_max'] ?? '') !== '' && $cart['subtotal'] > (float)$rule['total_max']) {
			return false;
		}

		// Shipping only matters when the cart needs shipping.
		if (!empty($rule['shipping']) && $cart['has_shipping'] && !in_array($cart['shipping'], $rule['shipping'])) {
			return false;
		}

		if (!empty($rule['category']) && array_intersect($cart['categories'], array_map('intval', $rule['category']))) {
			return false;
		}

		return true;
	}

	private function cartFacts(): array {
		if ($this->customer->isLogged()) {
			$customer_group_id = (int)$this->customer->getGroupId();
		} elseif (isset($this->session->data['customer']['customer_group_id'])) {
			// Guest checkout keeps the group the guest picked.
			$customer_group_id = (int)$this->session->data['customer']['customer_group_id'];
		} else {
			$customer_group_id = (int)$this->config->get('config_customer_group_id');
		}

		// The chosen shipping method, e.g. "flat.flat" -> "flat".
		$shipping = '';

		if (!empty($this->session->data['shipping_method']['code'])) {
			$shipping = strstr($this->session->data['shipping_method']['code'] . '.', '.', true);
		}

		$product_ids = array_map('intval', array_column($this->cart->getProducts(), 'product_id'));

		$categories = [];

		if ($product_ids) {
			$query = $this->db->query("SELECT DISTINCT `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` IN (" . implode(',', $product_ids) . ")");

			$categories = array_map('intval', array_column($query->rows, 'category_id'));
		}

		return [
			'customer_group_id' => $customer_group_id,
			'subtotal'          => (float)$this->cart->getSubTotal(),
			'has_shipping'      => $this->cart->hasShipping(),
			'shipping'          => $shipping,
			'categories'        => $categories
		];
	}
}
