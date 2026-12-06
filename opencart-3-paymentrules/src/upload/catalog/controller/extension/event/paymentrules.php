<?php
/**
 * Payment Method Rules for OpenCart 3.0.x: hides a payment method when its rule doesn't match the cart.
 */
class ControllerExtensionEventPaymentrules extends Controller {
	/**
	 * Trigger: catalog/model/extension/payment/*\/getMethod/after
	 *
	 * $route is e.g. "extension/payment/cod/getMethod". An empty $output means "not available".
	 */
	public function filter(&$route, &$args, &$output) {
		if (!$this->config->get('module_paymentrules_status') || !$output) {
			return;
		}

		if (!preg_match('#^extension/payment/([a-z0-9_]+)/getMethod$#', $route, $match)) {
			return;
		}

		$rules = $this->config->get('module_paymentrules_rule');

		if (!is_array($rules)) {
			return;
		}

		$cart = null;

		foreach ($rules as $rule) {
			if (!isset($rule['payment']) || $rule['payment'] != $match[1]) {
				continue;
			}

			if ($cart === null) {
				$cart = $this->cartFacts();
			}

			if (!$this->matches($rule, $cart)) {
				$output = array();

				return;
			}
		}
	}

	/**
	 * Every condition that is filled in must match. Empty conditions are ignored.
	 */
	private function matches($rule, $cart) {
		if (!empty($rule['customer_group']) && !in_array($cart['customer_group_id'], array_map('intval', $rule['customer_group']))) {
			return false;
		}

		if (isset($rule['total_min']) && $rule['total_min'] !== '' && $cart['subtotal'] < (float)$rule['total_min']) {
			return false;
		}

		if (isset($rule['total_max']) && $rule['total_max'] !== '' && $cart['subtotal'] > (float)$rule['total_max']) {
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

	private function cartFacts() {
		if ($this->customer->isLogged()) {
			$customer_group_id = (int)$this->customer->getGroupId();
		} elseif (isset($this->session->data['guest']['customer_group_id'])) {
			// Guest checkout keeps the group the guest picked.
			$customer_group_id = (int)$this->session->data['guest']['customer_group_id'];
		} else {
			$customer_group_id = (int)$this->config->get('config_customer_group_id');
		}

		// The chosen shipping method, e.g. "flat.flat" -> "flat".
		$shipping = '';

		if (!empty($this->session->data['shipping_method']['code'])) {
			$shipping = strstr($this->session->data['shipping_method']['code'] . '.', '.', true);
		}

		$product_ids = array();

		foreach ($this->cart->getProducts() as $product) {
			$product_ids[] = (int)$product['product_id'];
		}

		$categories = array();

		if ($product_ids) {
			$query = $this->db->query("SELECT DISTINCT `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` IN (" . implode(',', $product_ids) . ")");

			foreach ($query->rows as $row) {
				$categories[] = (int)$row['category_id'];
			}
		}

		return array(
			'customer_group_id' => $customer_group_id,
			'subtotal'          => (float)$this->cart->getSubTotal(),
			'has_shipping'      => $this->cart->hasShipping(),
			'shipping'          => $shipping,
			'categories'        => $categories
		);
	}
}
