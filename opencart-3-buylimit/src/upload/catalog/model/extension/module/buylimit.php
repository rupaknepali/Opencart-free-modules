<?php
/**
 * Purchase Limit per Customer for OpenCart 3: how many of a product a customer may still buy in the time window.
 */
class ModelExtensionModuleBuylimit extends Model {
	public function getRule(int $product_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "buylimit_rule` WHERE `product_id` = '" . (int)$product_id . "'")->row;
	}

	/**
	 * The shopper: a logged-in customer, or the email a guest typed at checkout.
	 */
	public function getShopper(): array {
		if ($this->customer->isLogged()) {
			return ['customer_id' => (int)$this->customer->getId(), 'email' => (string)$this->customer->getEmail()];
		}

		// OpenCart 3 keeps a guest's checkout details in session guest.
		return ['customer_id' => 0, 'email' => (string)($this->session->data['guest']['email'] ?? '')];
	}

	/**
	 * Units of the product in this shopper's orders inside the window. Orders are matched by customer account
	 * and by email, so checking out as a guest with the same email doesn't reset the count.
	 */
	public function getBought(int $product_id, int $days, array $shopper, array $ignore): int {
		$match = [];

		if ($shopper['customer_id']) {
			$match[] = "`o`.`customer_id` = '" . (int)$shopper['customer_id'] . "'";
		}

		if ($shopper['email'] !== '') {
			$match[] = "LOWER(`o`.`email`) = '" . $this->db->escape(mb_strtolower($shopper['email'])) . "'";
		}

		if (!$match) {
			return 0;
		}

		$sql = "SELECT COALESCE(SUM(`op`.`quantity`), 0) AS `total` FROM `" . DB_PREFIX . "order_product` `op` LEFT JOIN `" . DB_PREFIX . "order` `o` ON (`op`.`order_id` = `o`.`order_id`) WHERE `op`.`product_id` = '" . (int)$product_id . "' AND `o`.`order_status_id` > '0' AND `o`.`date_added` > DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY) AND (" . implode(' OR ', $match) . ")";

		if ($ignore) {
			$sql .= " AND `o`.`order_status_id` NOT IN (" . implode(',', array_map('intval', $ignore)) . ")";
		}

		return (int)$this->db->query($sql)->row['total'];
	}

	/**
	 * Units of each product in the cart, all options together.
	 */
	public function getCartQuantities(): array {
		$quantities = [];

		foreach ($this->cart->getProducts() as $product) {
			$quantities[$product['product_id']] = ($quantities[$product['product_id']] ?? 0) + (int)$product['quantity'];
		}

		return $quantities;
	}

	/**
	 * Products over their limit. $quantities is product_id => units the shopper wants now (cart plus any add).
	 */
	public function check(array $quantities): array {
		$shopper = $this->getShopper();
		$ignore = (array)$this->config->get('module_buylimit_ignore');

		$problems = [];

		foreach ($quantities as $product_id => $quantity) {
			$rule = $this->getRule((int)$product_id);

			if (!$rule) {
				continue;
			}

			$bought = $this->getBought((int)$product_id, (int)$rule['days'], $shopper, $ignore);

			if ($bought + $quantity > (int)$rule['quantity']) {
				$problems[$product_id] = [
					'product_id' => (int)$product_id,
					'limit'      => (int)$rule['quantity'],
					'days'       => (int)$rule['days'],
					'bought'     => $bought,
					'wanted'     => (int)$quantity,
					'left'       => max(0, (int)$rule['quantity'] - $bought)
				];
			}
		}

		return $problems;
	}
}
