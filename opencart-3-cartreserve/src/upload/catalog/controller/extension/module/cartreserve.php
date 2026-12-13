<?php
/**
 * Cart Stock Reservation for OpenCart 3: adding a low-stock product to the cart holds those units for a few
 * minutes, so other shoppers can only add what is left. The cart shows a countdown to the real end of the hold,
 * and says so when the hold has ended.
 */
class ControllerExtensionModuleCartreserve extends Controller {
	private static $message = '';

	private function enabled(): bool {
		return (bool)$this->config->get('module_cartreserve_status');
	}

	private function minutes(): int {
		$minutes = (int)$this->config->get('module_cartreserve_minutes');

		return $minutes > 0 ? $minutes : 15;
	}

	/**
	 * Only products that subtract stock get holds, and with a threshold only while stock is at or below it.
	 */
	private function qualifies(array $stock): bool {
		$threshold = (int)$this->config->get('module_cartreserve_threshold');

		return $stock && $stock['subtract'] && ($threshold <= 0 || (int)$stock['quantity'] <= $threshold);
	}

	private function model() {
		$this->load->model('extension/module/cartreserve');

		return $this->model_extension_module_cartreserve;
	}

	/**
	 * What stops this shopper from having $quantity units, or [] if nothing does.
	 */
	private function problem(int $product_id, int $quantity, int $in_cart): array {
		$model = $this->model();

		$held = $model->getHeldByOthers($product_id, $this->session->getId());

		if (!$held) {
			return array();
		}

		$stock = $model->getStock($product_id);

		$available = max(0, (int)(isset($stock['quantity']) ? $stock['quantity'] : 0) - $held);

		if ($quantity <= $available) {
			return array();
		}

		return array('name' => html_entity_decode(isset($stock['name']) ? (string)$stock['name'] : '', ENT_QUOTES, 'UTF-8'), 'stock' => (int)$stock['quantity'], 'held' => $held, 'available' => $available, 'more' => max(0, $available - $in_cart), 'in_cart' => $in_cart);
	}

	private function describe(array $problem): string {
		$this->load->language('extension/module/cartreserve');

		if (!empty($problem['checkout'])) {
			return sprintf($this->language->get('error_checkout'), $problem['name'], $problem['available'], $problem['in_cart'], $problem['held']);
		}

		if ($problem['more'] > 0) {
			return sprintf($this->language->get('error_more'), $problem['more'], $problem['name'], $problem['held'], $problem['stock']);
		}

		if ($problem['in_cart'] > 0 && $problem['available'] > 0) {
			return sprintf($this->language->get('error_max'), $problem['available'], $problem['name'], $problem['held']);
		}

		return sprintf($this->language->get('error_none'), $problem['stock'], $problem['name'], $this->minutes());
	}

	/**
	 * Event catalog/controller/checkout/cart/add/before
	 */
	public function add(&$route, &$args) {
		if (!$this->enabled()) {
			return;
		}

		$product_id = isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0;
		$quantity = isset($this->request->post['quantity']) ? max(1, (int)$this->request->post['quantity']) : 1;

		$cart = $this->model()->getCartQuantities();

		$in_cart = isset($cart[$product_id]) ? $cart[$product_id] : 0;

		$problem = $this->problem($product_id, $in_cart + $quantity, $in_cart);

		if ($problem) {
			self::$message = $this->describe($problem);

			$route = 'extension/module/cartreserve/blocked';
		}
	}

	/**
	 * Event catalog/controller/checkout/cart/add/after: hold what is now in the cart.
	 */
	public function added(&$route, &$args, &$output) {
		if ($this->enabled()) {
			$this->hold(isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0);
		}
	}

	/**
	 * Event catalog/controller/checkout/cart/edit/before. The cart page posts every quantity at once and the
	 * core controller ends with a redirect, so raised lines are remembered and held when the cart page loads.
	 */
	public function edit(&$route, &$args) {
		if (!$this->enabled() || empty($this->request->post['quantity']) || !is_array($this->request->post['quantity'])) {
			return;
		}

		$cart = $this->model()->getCartQuantities();

		$wanted = array();
		$raised = array();

		foreach ($this->cart->getProducts() as $product) {
			$product_id = (int)$product['product_id'];

			$new = isset($this->request->post['quantity'][$product['cart_id']]) ? (int)$this->request->post['quantity'][$product['cart_id']] : (int)$product['quantity'];

			if ($new > (int)$product['quantity']) {
				$raised[$product_id] = $product_id;
			}

			$wanted[$product_id] = (isset($wanted[$product_id]) ? $wanted[$product_id] : 0) + $new;
		}

		$problems = array();

		foreach ($raised as $product_id) {
			$problem = $this->problem($product_id, $wanted[$product_id], $cart[$product_id]);

			if ($problem) {
				$problems[] = $this->describe($problem);
			}
		}

		if ($problems) {
			self::$message = implode(' ', $problems);

			$route = 'extension/module/cartreserve/blockedEdit';
		} elseif ($raised) {
			$this->session->data['cartreserve_raised'] = array_values($raised);
		}
	}

	/**
	 * Event catalog/controller/checkout/cart/remove/after (the cart page and the header cart both use it).
	 */
	public function removed(&$route, &$args, &$output) {
		if ($this->enabled()) {
			$this->sync();
		}
	}

	/**
	 * Smaller or removed cart lines shrink or drop their hold; raised lines get a fresh hold.
	 */
	private function sync(): void {
		$model = $this->model();

		$session_id = $this->session->getId();

		$cart = $model->getCartQuantities();

		foreach ($model->getHolds($session_id) as $product_id => $hold) {
			$quantity = isset($cart[$product_id]) ? $cart[$product_id] : 0;

			if (!$quantity) {
				$model->deleteHold($session_id, $product_id);
			} elseif ($quantity < (int)$hold['quantity']) {
				$model->reduceHold($session_id, $product_id, $quantity);
			}
		}

		if (!empty($this->session->data['cartreserve_raised'])) {
			foreach ((array)$this->session->data['cartreserve_raised'] as $product_id) {
				$this->hold((int)$product_id);
			}

			unset($this->session->data['cartreserve_raised']);
		}
	}

	private function hold(int $product_id): void {
		$model = $this->model();

		$session_id = $this->session->getId();

		$cart = $model->getCartQuantities();

		$quantity = isset($cart[$product_id]) ? $cart[$product_id] : 0;

		if (!$quantity || !$this->qualifies($model->getStock($product_id))) {
			return;
		}

		$holds = $model->getHolds($session_id);

		$hold = isset($holds[$product_id]) ? $holds[$product_id] : array();

		// A failed add (for example a missing option) leaves the cart and the hold as they were.
		if (!$hold || (int)$hold['seconds'] <= 0 || $quantity > (int)$hold['quantity']) {
			$model->setHold($session_id, (int)$this->customer->getId(), $product_id, $quantity, $this->minutes());
		}

		if (mt_rand(1, 20) == 1) {
			$model->deleteOld();
		}
	}

	/**
	 * Event catalog/view/checkout/cart/after: brings the holds up to date and shows the countdown above the
	 * cart form. In OpenCart 3 the cart page reloads after every change.
	 */
	public function notice(&$route, &$args, &$output) {
		if (!$this->enabled()) {
			return;
		}

		$this->sync();

		if (!$this->config->get('module_cartreserve_show_cart')) {
			return;
		}

		$model = $this->model();

		$holds = array_intersect_key($model->getHolds($this->session->getId()), $model->getCartQuantities());

		if (!$holds) {
			return;
		}

		$this->load->language('extension/module/cartreserve');

		$active = array();
		$ended = array();

		foreach ($holds as $product_id => $hold) {
			$stock = $model->getStock($product_id);

			$name = htmlspecialchars(html_entity_decode(isset($stock['name']) ? (string)$stock['name'] : '', ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

			if ((int)$hold['seconds'] > 0) {
				$active[] = array('text' => sprintf($this->language->get('text_held'), (int)$hold['quantity'], $name), 'seconds' => (int)$hold['seconds']);
			} else {
				$ended[] = sprintf($this->language->get('text_ended'), $name, date($this->language->get('time_hold'), strtotime($hold['date_expire'])));
			}
		}

		usort($active, function ($a, $b) {
			return $a['seconds'] <=> $b['seconds'];
		});

		$data['active'] = $active;
		$data['ended'] = $ended;
		$data['text_title'] = $this->language->get('text_title');
		$data['text_why'] = $this->language->get('text_why');
		$data['text_left'] = $this->language->get('text_left');
		$data['text_over'] = $this->language->get('text_over');

		$box = $this->load->view('extension/module/cartreserve', $data);

		if (preg_match('/<form[^>]+action="[^"]*route=checkout\/cart\/edit"/', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $box, $match[0][1], 0);
		}
	}

	/**
	 * Event catalog/view/checkout/confirm/before: no payment button while other shoppers hold the units.
	 */
	public function confirm(&$route, &$data, &$code) {
		if (!$this->enabled()) {
			return;
		}

		$problems = $this->problems();

		if ($problems) {
			$data['payment'] = '<div class="alert alert-warning" id="cartreserve-warning"><i class="fa fa-hourglass-half"></i> ' . implode('<br/>', array_map(function ($problem) {
				return htmlspecialchars($this->describe($problem), ENT_QUOTES, 'UTF-8');
			}, $problems)) . '</div>';
		}
	}

	/**
	 * Event: every payment extension controller (a wildcard "before" event). Only "/confirm" places the order.
	 */
	public function payment(&$route, &$args) {
		if (!$this->enabled() || substr($route, -8) != '/confirm') {
			return;
		}

		$problems = $this->problems();

		if ($problems) {
			self::$message = implode(' ', array_map(function ($problem) {
				return $this->describe($problem);
			}, $problems));

			$route = 'extension/module/cartreserve/blocked';
		}
	}

	private function problems(): array {
		$problems = array();

		foreach ($this->model()->getCartQuantities() as $product_id => $quantity) {
			$problem = $this->problem($product_id, $quantity, $quantity);

			if ($problem) {
				$problem['checkout'] = true;
				$problems[] = $problem;
			}
		}

		return $problems;
	}

	/**
	 * Event catalog/controller/checkout/success/before: the order took the stock, so the holds can go.
	 */
	public function release(&$route, &$args) {
		if ($this->enabled()) {
			$this->model()->deleteHolds($this->session->getId());
		}
	}

	/**
	 * Event catalog/view/product/product/before: "· 2 in other shoppers' carts" next to the stock status.
	 */
	public function product(&$route, &$data, &$code) {
		if (!$this->enabled() || !$this->config->get('module_cartreserve_show_product') || empty($data['product_id'])) {
			return;
		}

		$held = $this->model()->getHeldByOthers((int)$data['product_id'], $this->session->getId());

		if ($held) {
			$this->load->language('extension/module/cartreserve');

			$data['stock'] = (isset($data['stock']) ? $data['stock'] : '') . ' · ' . htmlspecialchars(sprintf($this->language->get('text_product'), $held), ENT_QUOTES, 'UTF-8');
		}
	}

	/**
	 * Event catalog/view/product/product/after. The product page script shows cart errors only next to option
	 * fields, so add an empty "option" anchor above the Add to Cart button for the message.
	 */
	public function productHtml(&$route, &$data, &$output) {
		if ($this->enabled() && !empty($data['product_id'])) {
			$output = preg_replace('/(<button[^>]*id="button-cart")/', '<span id="input-optioncartreserve"></span>$1', $output, 1);
		}
	}

	/**
	 * The answer to a blocked add to cart or payment request.
	 */
	public function blocked() {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('error' => array('warning' => self::$message, 'option' => array('cartreserve' => self::$message)))));
	}

	/**
	 * The cart page form posts and reloads, so show the message there.
	 */
	public function blockedEdit() {
		$this->session->data['error'] = self::$message;

		$this->response->redirect($this->url->link('checkout/cart'));
	}
}
